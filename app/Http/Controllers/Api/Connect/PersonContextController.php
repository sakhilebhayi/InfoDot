<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneySetup;
use App\Services\Platforms\PlatformAccess;
use App\Support\Input;
use App\Support\Platforms;
use App\Support\PlatformSecret;
use App\Support\Processes\ProcessShape;
use App\Support\TeamRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * GET /api/connect/v1/people/{uuid}/context (R-81): the business context of one person, for the platform that asks.
 * The central sign-in tells a platform who the person is and nothing about their companies; this is the other half.
 * A platform calls it at sign-in and again on a short cache, so its own copy of "which companies, which role, which
 * one is active" follows InfoDot instead of being typed in again.
 *
 * Server to server, proved by the calling platform's own secret (named in X-Dot-Platform). Least privilege, as on the
 * platforms read: every company of the person is named with whether it may use the calling platform, but the business
 * profile and the list of the company's other platforms are given only for a company that may use the caller. So a
 * platform's secret never maps what a company holds elsewhere.
 */
class PersonContextController extends Controller
{
    public function __construct(private JourneySetup $journey) {}

    public function __invoke(Request $request, string $uuid, PlatformAccess $access): JsonResponse
    {
        abort_unless((bool) config('connect.enabled'), 404);

        $caller = Input::text($request->header('X-Dot-Platform'));

        if ($caller === '' || strlen($caller) > 40 || ! PlatformSecret::proves($request, $caller)) {
            return $this->refuse($caller, 'service secret missing or wrong', 401);
        }

        if (! PlatformSecret::live($caller)) {
            return $this->refuse($caller, 'platform not registered or not live', 403);
        }

        $person = Str::isUuid($uuid) ? User::where('uuid', $uuid)->first() : null;

        if ($person === null) {
            return response()->json(['error' => 'not_found'], 404);
        }

        // A suspended person keeps their record and loses their way in: the platform is told so it can end its own session, and nothing more.
        if ($person->isSuspended() || $person->email_verified_at === null) {
            return response()->json([
                'contract' => (int) config('connect.version', 1),
                'platform' => $caller,
                'person' => ['uuid' => $person->uuid, 'status' => $person->isSuspended() ? 'suspended' : 'unverified'],
                'active_company_uuid' => null,
                'companies' => [],
            ]);
        }

        $openable = array_values(array_filter(array_keys(Platforms::visible()), fn (string $key) => $key !== 'infodot'));

        $companies = $person->allTeams()->values()->map(fn (Team $team) => $this->company($person, $team, $caller, $access, $openable));

        $active = $person->currentTeam;

        return response()->json([
            'contract' => (int) config('connect.version', 1),
            'platform' => $caller,
            'person' => [
                'uuid' => $person->uuid,
                'status' => 'active',
                'name' => $person->name,
                'email' => $person->email,
                'email_verified' => true,
                // Whether the person signs in with a second step. A platform that guards a sensitive action can ask for it.
                'two_factor' => $person->two_factor_confirmed_at !== null,
            ],
            // The business the person is working in right now. It follows the person: a platform opens in this one.
            'active_company_uuid' => $active instanceof Team ? $active->uuid : null,
            'companies' => $companies,
        ]);
    }

    /**
     * One of the person's companies as the calling platform sees it: who they are there, whether they may use the
     * calling platform for it, and only when they may, its profile and the platforms they may open for it.
     *
     * @param  list<string>  $openable
     * @return array<string, mixed>
     */
    private function company(User $person, Team $team, string $caller, PlatformAccess $access, array $openable): array
    {
        $decision = $access->decideFor($person, $team, $caller);

        return [
            'uuid' => $team->uuid,
            'name' => $team->name,
            'personal' => (bool) $team->personal_team,
            ...TeamRoles::payload($person->ownsTeam($team) ? TeamRoles::OWNER : ($person->teamRole($team)?->key)),
            // Whether this person may use the calling platform for this company, and the reason when not.
            'access' => ['allowed' => $decision->allowed, 'reason' => $decision->allowed ? null : $decision->reason],
            ...($decision->allowed ? [
                'profile' => $this->profile($team),
                // The company's platforms this person may open, for the switcher and "open in" menus.
                'platforms' => array_values(array_filter($openable, fn (string $key) => $key === $caller || $access->decideFor($person, $team, $key)->allowed)),
            ] : []),
        ];
    }

    /**
     * The business profile a company fills in once, so no platform asks for it again. Identity and contact details
     * only: nothing commercial, no members, no discovery answers. `description` and `logo` (actionable workflows W3) let a
     * platform fill the company's brand kit and templates; the logo itself is read from CompanyLogoController.
     *
     * @return array<string, mixed>
     */
    private function profile(Team $team): array
    {
        $profile = $team->profile;
        $logo = $team->logo;
        $description = trim((string) $profile?->description);

        return [
            'description' => $description === '' ? null : mb_substr($description, 0, 1000),
            'logo' => $logo instanceof Attachment && in_array($logo->mime, CompanyLogoController::MIMES, true)
                ? ['updated_at' => $logo->updated_at?->toIso8601String()]
                : null,
            'trading_name' => $profile?->trading_name,
            'business_type' => $profile?->business_type,
            'industry' => $profile?->industry,
            'registration_number' => $profile?->registration_number,
            'registration_country' => $profile?->registration_country,
            'vat_number' => $profile?->vat_number,
            'billing_country' => $profile?->billing_country,
            'location' => $profile?->location,
            'website' => $profile?->website,
            'contact_email' => $profile?->contact_email,
            'contact_phone' => $profile?->contact_phone,
            'journey' => $this->journey($team),
        ];
    }

    /**
     * Where the company is on its business journey (connected template library, owner decision 13 December 2026), so a platform
     * can put the templates for that stage first, with a one-line reason. The level is the one the business desk shows: the owner's
     * chosen level, or the one the company's answers point to. The stage is the level's, one of Start, Manage and Grow.
     *
     * @return array{stage: string, stage_name: string, level: int, level_name: string}
     */
    private function journey(Team $team): array
    {
        $level = $this->journey->currentLevel($team);
        $stage = ProcessShape::JOURNEY_LEVELS[$level]['stage'];

        return [
            'stage' => $stage,
            'stage_name' => ProcessShape::STAGES[$stage]['name'],
            'level' => $level,
            'level_name' => ProcessShape::JOURNEY_LEVELS[$level]['name'],
        ];
    }

    private function refuse(string $platform, string $reason, int $status): JsonResponse
    {
        Log::warning('Connect context read refused.', ['platform' => mb_substr($platform, 0, 40), 'reason' => $reason]);

        return response()->json(['error' => 'invalid_request'], $status);
    }
}
