<?php

namespace App\Support;

use App\Services\Brains\Brains;
use Illuminate\Http\Request;

/**
 * Proves that a server to server call really comes from the platform it names: the bearer token must equal that
 * platform's own secret (ECOSYSTEM_SECRET_<KEY>, or ECOSYSTEM_SECRET_<KEY>_NEXT during a rotation), compared in constant time. One check for every endpoint a platform
 * calls with its secret (code redemption, the platforms read), so they cannot drift apart.
 */
final class PlatformSecret
{
    public static function proves(Request $request, string $platform): bool
    {
        $bearer = (string) $request->bearerToken();

        if ($bearer === '') {
            return false;
        }

        // The current secret, and the replacement while a rotation is under way (two values, so changing a secret never means downtime).
        foreach ([(string) config('ecosystem.service_secrets.'.$platform, ''), (string) config('ecosystem.service_secrets_next.'.$platform, '')] as $secret) {
            if ($secret !== '' && hash_equals($secret, $bearer)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Registered in the registry and switched on. A companion service (Dot.Brains) is never live here, so its secret opens no
     * platform endpoint (code redemption, the registry, work updates, ...); only the Connect token exchange accepts it, through
     * Connections, while it is switched on (companionLive()).
     */
    public static function live(string $platform): bool
    {
        $entry = config('ecosystem.platforms.'.$platform);

        return is_array($entry) && ($entry['active'] ?? true) !== false;
    }

    /** A companion service (today only Dot.Brains) that is switched on: a party to Connect tokens, nothing more. */
    public static function companionLive(string $key): bool
    {
        return is_array(config('connect.companions.'.$key)) && $key === Brains::KEY && Brains::enabled();
    }
}
