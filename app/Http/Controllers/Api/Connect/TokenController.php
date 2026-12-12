<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\ConnectCallStat;
use App\Models\ConnectCompanyLink;
use App\Models\DotPlatform;
use App\Models\SsoPlatformSession;
use App\Models\Team;
use App\Models\User;
use App\Services\Brains\Brains;
use App\Services\Connect\Connections;
use App\Services\Connect\TokenIssuer;
use App\Services\Connect\TokenVerifier;
use App\Services\Platforms\PlatformAccess;
use App\Support\Input;
use App\Support\PlatformSecret;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * POST /api/connect/v1/token (R-81): a platform asks InfoDot for a short-lived signed token to show another platform.
 * It replaces the secret each pair of platforms used to share: a platform proves itself to InfoDot once, with the
 * secret it already has, and InfoDot decides (config/connect.php `connections`) whether that pair is connected and for
 * what. The receiver checks the token offline with InfoDot's public keys.
 *
 * Two requests, in the standard OAuth 2.0 shapes:
 *  - grant_type=client_credentials, audience=<receiver>, scope=...            the platform acting as itself
 *  - grant_type=urn:ietf:params:oauth:grant-type:token-exchange, audience, scope, subject=<person uuid>,
 *    company=<company uuid>                                                   the platform acting for a person
 *
 * For a person, InfoDot checks that they are active, are in that company, may use BOTH platforms for it, and have
 * signed in to the calling platform (a "sign out everywhere" clears that, so nothing can be done in their name
 * afterwards). The token then carries their role, and the receiver applies their own permissions.
 *
 * A companion service (Dot.Brains, config/connect.php `companions`) has no sign-in and acts only while the person is
 * using it: it may only exchange, must show the token InfoDot gave it for that same person and company as
 * `subject_token` (still unexpired), and only for a company in its pilot. It never gets a token as itself.
 *
 * Refusals use the OAuth error names; the reason goes to the log and the Connections counts, never to the caller.
 */
class TokenController extends Controller
{
    private const SERVICE = 'client_credentials';

    private const EXCHANGE = 'urn:ietf:params:oauth:grant-type:token-exchange';

    public function __invoke(Request $request, Connections $connections, TokenIssuer $issuer, PlatformAccess $access): JsonResponse
    {
        abort_unless((bool) config('connect.enabled'), 404);

        $caller = Input::text($request->header('X-Dot-Platform'));

        if ($caller === '' || strlen($caller) > 40 || ! PlatformSecret::proves($request, $caller)) {
            Log::warning('Connect token refused.', ['platform' => mb_substr($caller, 0, 40), 'reason' => 'service secret missing or wrong']);

            return response()->json(['error' => 'invalid_client'], 401);
        }

        $grant = $request->input('grant_type');
        $receiver = Input::text($request->input('audience'));
        $kind = $grant === self::EXCHANGE ? ConnectCallStat::ON_BEHALF : ConnectCallStat::SERVICE;

        if (! in_array($grant, [self::SERVICE, self::EXCHANGE], true)) {
            return response()->json(['error' => 'unsupported_grant_type'], 400);
        }

        if ($receiver === '' || strlen($receiver) > 40 || ! preg_match('/^[a-z0-9-]+$/', $receiver)) {
            return response()->json(['error' => 'invalid_target'], 400);
        }

        $permitted = $connections->scopes($caller, $receiver);

        if ($permitted === []) {
            return $this->refuse($caller, $receiver, $kind, 'invalid_target', 'pair not connected');
        }

        $asked = array_values(array_unique(array_filter(explode(' ', Input::text($request->input('scope'))))));
        $scopes = $asked === [] ? $permitted : $asked;

        if (array_diff($scopes, $permitted) !== []) {
            return $this->refuse($caller, $receiver, $kind, 'invalid_scope', 'scope not permitted for pair');
        }

        if ($grant === self::SERVICE && is_array(config('connect.companions.'.$caller))) {
            return $this->refuse($caller, $receiver, $kind, 'unauthorized_client', 'a companion acts only for a person');
        }

        if ($grant === self::SERVICE) {
            // A platform acting as itself says which company the call is about, when it is about one. The token stays
            // the same; naming the company lets InfoDot honour that company's choice to stop this pair, and records use.
            [$company, $why] = $this->companyNamed($request, $caller, $receiver);

            if ($why !== null) {
                return $this->refuse($caller, $receiver, $kind, 'invalid_grant', $why);
            }

            $token = $issuer->service($caller, $receiver, $scopes);
        } else {
            [$person, $company, $why] = $this->actingFor($request, $caller, $receiver, $access);

            if ($person === null || $company === null) {
                return $this->refuse($caller, $receiver, $kind, 'invalid_grant', (string) $why);
            }

            $token = $issuer->onBehalf($caller, $receiver, $scopes, $person, $company);
        }

        if ($company instanceof Team) {
            ConnectCompanyLink::used($company, $caller, $receiver);
        }

        ConnectCallStat::issued($caller, $receiver, $kind);

        return response()->json([
            'access_token' => $token,
            'issued_token_type' => 'urn:ietf:params:oauth:token-type:jwt',
            'token_type' => 'Bearer',
            'expires_in' => $issuer->ttl(),
            'scope' => implode(' ', $scopes),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * The person and company a platform says it is acting for, once InfoDot agrees; or the reason it does not.
     *
     * @return array{0: ?User, 1: ?Team, 2: ?string}
     */
    private function actingFor(Request $request, string $caller, string $receiver, PlatformAccess $access): array
    {
        $personUuid = $request->input('subject');
        $companyUuid = $request->input('company');

        if (! is_string($personUuid) || ! Str::isUuid($personUuid) || ! is_string($companyUuid) || ! Str::isUuid($companyUuid)) {
            return [null, null, 'subject or company missing'];
        }

        $person = User::where('uuid', $personUuid)->first();

        if ($person === null || $person->isSuspended() || $person->email_verified_at === null) {
            return [null, null, 'person unknown, suspended or unverified'];
        }

        $company = $person->allTeams()->first(fn (Team $team) => (string) $team->uuid === $companyUuid);

        if ($company === null) {
            return [null, null, 'person is not in that company'];
        }

        foreach ([$caller, $receiver] as $platform) {
            $decision = $access->decideFor($person, $company, $platform);

            if (! $decision->allowed) {
                return [null, null, 'person may not use '.$platform.' ('.$decision->reason.')'];
            }
        }

        if (ConnectCompanyLink::isStopped($company, $caller, $receiver)) {
            return [null, null, 'company stopped this pair'];
        }

        if (is_array(config('connect.companions.'.$caller))) {
            // No sign-in to check: the proof is the token InfoDot gave the companion for this person and company, minutes ago.
            $proof = app(TokenVerifier::class)->onBehalf(Input::text($request->input('subject_token')), $caller, 'infodot');

            if ($proof === null || $proof['sub'] !== $personUuid || $proof['company'] !== $companyUuid) {
                return [null, null, 'companion did not show a current token for this person and company'];
            }

            if ($caller !== Brains::KEY || ! Brains::servesCompany($company)) {
                return [null, null, 'company is not in the companion pilot'];
            }

            return [$person, $company, null];
        }

        if ((bool) config('connect.on_behalf_requires_sign_in', true) && ! $this->signedInTo($person, $caller)) {
            return [null, null, 'person has not signed in to the caller'];
        }

        return [$person, $company, null];
    }

    /**
     * The company a platform says its own call is about, if it named one; or the reason InfoDot will not issue for it.
     *
     * @return array{0: ?Team, 1: ?string}
     */
    private function companyNamed(Request $request, string $caller, string $receiver): array
    {
        $uuid = $request->input('company');

        if ($uuid === null || $uuid === '') {
            return [null, null];
        }

        $company = is_string($uuid) && Str::isUuid($uuid) ? Team::where('uuid', $uuid)->first() : null;

        if ($company === null) {
            return [null, 'company unknown'];
        }

        return ConnectCompanyLink::isStopped($company, $caller, $receiver) ? [null, 'company stopped this pair'] : [$company, null];
    }

    /** The person has a sign-in on record for the calling platform, newer than the allowed age. Sign-out everywhere removes it. */
    private function signedInTo(User $person, string $caller): bool
    {
        $platform = DotPlatform::where('slug', $caller)->where('status', 'active')->first();

        if ($platform === null) {
            return false;
        }

        return SsoPlatformSession::where('user_id', $person->id)
            ->where('dot_platform_id', $platform->id)
            ->where('last_issued_at', '>=', now()->subDays(max(1, (int) config('connect.on_behalf_sign_in_days', 30))))
            ->exists();
    }

    private function refuse(string $caller, string $receiver, string $kind, string $error, string $reason): JsonResponse
    {
        Log::warning('Connect token refused.', ['platform' => $caller, 'receiver' => $receiver, 'kind' => $kind, 'reason' => $reason]);
        ConnectCallStat::refused($caller, $receiver, $kind, $reason);

        return response()->json(['error' => $error], 400);
    }
}
