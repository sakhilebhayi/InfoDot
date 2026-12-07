<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\DotPlatform;
use App\Models\SsoPlatformSession;
use App\Models\Team;
use App\Models\User;
use App\Support\Input;
use App\Support\PlatformSecret;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * PUT /api/connect/v1/people/{uuid}/active-company (R-81 Phase 3): a platform tells InfoDot that a person chose a
 * business in that platform's own switcher, so the choice follows them to every other platform (owner decision 3).
 *
 * The platform proves itself with its secret. InfoDot then checks what it would check for the person themselves: they
 * are active, they belong to that company, and they have signed in to the calling platform recently (the same rule as
 * a token for a person: a "sign out everywhere" ends it). The change is announced to the other platforms through the
 * outbox by the listener that already watches the person's active business.
 */
class ActiveCompanyController extends Controller
{
    public function __invoke(Request $request, string $uuid): JsonResponse
    {
        abort_unless((bool) config('connect.enabled'), 404);

        $caller = Input::text($request->header('X-Dot-Platform'));

        if ($caller === '' || strlen($caller) > 40 || ! PlatformSecret::proves($request, $caller)) {
            return $this->refuse($caller, 'service secret missing or wrong', 'invalid_client', 401);
        }

        if (! PlatformSecret::live($caller)) {
            return $this->refuse($caller, 'platform not registered or not live', 'forbidden', 403);
        }

        $companyUuid = $request->input('company');
        $person = Str::isUuid($uuid) ? User::where('uuid', $uuid)->first() : null;

        if ($person === null || ! is_string($companyUuid) || ! Str::isUuid($companyUuid)) {
            return response()->json(['error' => $person === null ? 'not_found' : 'invalid_company'], $person === null ? 404 : 422);
        }

        if ($person->isSuspended() || $person->email_verified_at === null) {
            return $this->refuse($caller, 'person suspended or unverified', 'forbidden', 403);
        }

        $company = $person->allTeams()->first(fn (Team $team) => (string) $team->uuid === $companyUuid);

        if ($company === null) {
            return $this->refuse($caller, 'person is not in that company', 'forbidden', 403);
        }

        if ((bool) config('connect.on_behalf_requires_sign_in', true) && ! $this->signedInTo($person, $caller)) {
            return $this->refuse($caller, 'person has not signed in to the caller', 'forbidden', 403);
        }

        $changed = (int) $person->current_team_id !== (int) $company->id;

        if ($changed) {
            $person->switchTeam($company);
        }

        return response()->json(['active_company_uuid' => (string) $company->uuid, 'changed' => $changed], 200, ['Cache-Control' => 'no-store']);
    }

    private function signedInTo(User $person, string $caller): bool
    {
        $platform = DotPlatform::where('slug', $caller)->where('status', 'active')->first();

        return $platform !== null && SsoPlatformSession::where('user_id', $person->id)
            ->where('dot_platform_id', $platform->id)
            ->where('last_issued_at', '>=', now()->subDays(max(1, (int) config('connect.on_behalf_sign_in_days', 30))))
            ->exists();
    }

    private function refuse(string $caller, string $reason, string $error, int $status): JsonResponse
    {
        Log::warning('Connect active company refused.', ['platform' => mb_substr($caller, 0, 40), 'reason' => $reason]);

        return response()->json(['error' => $error], $status);
    }
}
