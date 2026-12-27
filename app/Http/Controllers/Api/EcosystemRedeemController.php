<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Platforms\PlatformAccess;
use App\Support\EcosystemHandoff;
use App\Support\PlatformSecret;
use App\Support\TeamRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Lets a Dot platform that has its own database prove a handoff token.
 *
 * The browser arrives at the satellite with ?token=...; the satellite cannot find
 * that token in its own database, so it calls this endpoint with its per-platform
 * secret. The token is single use, bound to the platform it was minted for, and
 * the person must have a verified email, and (R-50) at least one of the person's
 * companies must be entitled to the platform; the answer marks each company with
 * `entitled`. Every refusal looks the same to the caller; the reason goes to the
 * log (never the token).
 */
class EcosystemRedeemController extends Controller
{
    public function __invoke(Request $request, PlatformAccess $access): JsonResponse
    {
        $input = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'string', 'max:40'],
        ]);

        $platform = $input['platform'];

        if (! PlatformSecret::proves($request, $platform)) {
            // Which of the two it is tells an operator where to look: nothing configured on this side, or a value that differs.
            $configured = (string) config('ecosystem.service_secrets.'.$platform, '') !== '';

            return $this->refuse($platform, $configured ? 'service secret wrong or missing in the call' : 'service secret not configured on InfoDot (ECOSYSTEM_SECRET_'.strtoupper($platform).' empty)', 401);
        }

        if (! PlatformSecret::live($platform)) {
            return $this->refuse($platform, 'platform not registered or not live');
        }

        $accessToken = PersonalAccessToken::findToken($input['token']);

        if (
            ! $accessToken
            || $accessToken->name !== EcosystemHandoff::tokenName($platform)
            || ! $accessToken->can('ecosystem:read')
            || ($accessToken->expires_at && $accessToken->expires_at->isPast())
        ) {
            return $this->refuse($platform, 'token unknown, wrong audience, wrong ability or expired');
        }

        $user = $accessToken->tokenable;

        // R-54 F7: a person whose email is not verified yet must not lose their one try. This check comes before the
        // token is spent, so the same 60-second token works once they have verified. Everything after it is a decision
        // about the person (suspended, not entitled) and the code is spent for it.
        if (! $user instanceof User || $user->email_verified_at === null) {
            return $this->refuse($platform, 'user missing or email not verified (token kept)');
        }

        // Single use: gone whatever happens next. R-72 (S-08): the delete is the gate. Two redeems of the same code at the same moment
        // can both reach this line, but only one of them removes the row; the other is refused.
        if (PersonalAccessToken::whereKey($accessToken->getKey())->delete() !== 1) {
            return $this->refuse($platform, 'token already used');
        }

        if ($user->isSuspended()) {
            return $this->refuse($platform, 'account suspended');
        }

        // R-50: which of the person's companies may use this platform. The code is spent either way; a person with no
        // entitled company is refused like any other bad code, and the reason is in the log.
        $teams = $user->allTeams()->values();

        // R-51: a launch token minted for a chosen company names it. The answer then reports that company as the current
        // one (the person's InfoDot current company is not touched). If the company is no longer one of theirs, or is no
        // longer entitled, the code is refused like any other bad code rather than opening under a different company.
        $chosen = null;
        $chosenUuid = collect($accessToken->abilities ?? [])->first(fn ($a) => is_string($a) && str_starts_with($a, EcosystemHandoff::COMPANY_ABILITY_PREFIX));

        if ($chosenUuid !== null) {
            $chosen = $teams->first(fn ($team) => (string) $team->uuid === substr($chosenUuid, strlen(EcosystemHandoff::COMPANY_ABILITY_PREFIX)));

            if ($chosen === null || ! $access->decideFor($user, $chosen, $platform)->allowed) {
                return $this->refuse($platform, 'chosen company missing or not entitled');
            }
        }
        $decisions = $teams->map(fn ($team) => $access->decideFor($user, $team, $platform));

        if (! $decisions->contains->allowed) {
            return $this->refuse($platform, 'no entitled company for this platform ('.($decisions->map->reason->unique()->implode(', ') ?: 'no company').')');
        }

        return response()->json([
            // The platform the code was redeemed for, in the registry's spelling.
            'platform' => $platform,
            'user' => [
                'id' => $user->id,
                // The stable identifier a platform should key its local account on. An email address can change or be
                // reused; matching on it alone lets one person's platform account capture another's sign-in (R-48 S-18).
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified' => true,
            ],
            'teams' => $teams->map(fn ($team, $i) => [
                'id' => $team->id,
                'uuid' => $team->uuid,
                'name' => $team->name,
                'personal' => (bool) $team->personal_team,
                ...TeamRoles::payload($user->ownsTeam($team) ? 'owner' : ($user->teamRole($team)?->key)),
                // Whether this company may use the platform for this person, and the reason when it may not. A platform
                // syncs only the entitled ones.
                'entitled' => $decisions[$i]->allowed,
                'access' => $decisions[$i]->allowed ? null : $decisions[$i]->reason,
            ])->values(),
            'current_team_id' => $chosen !== null ? $chosen->id : $user->current_team_id,
            'current_team_uuid' => $chosen !== null ? $chosen->uuid : $user->currentTeam?->uuid,
            // Only when the launch chose a company: current_team_uuid alone may just be the person's current company here, and a platform
            // that opens a company's own books (Dot.Finance) should do so only for a launch made for that company.
            ...($chosen !== null ? ['chosen_team_uuid' => $chosen->uuid] : []),
        ]);
    }

    private function refuse(string $platform, string $reason, int $status = 403): JsonResponse
    {
        Log::warning('Ecosystem redeem refused.', ['platform' => $platform, 'reason' => $reason]);

        return response()->json(['error' => 'invalid_request'], $status);
    }
}
