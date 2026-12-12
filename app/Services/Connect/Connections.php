<?php

namespace App\Services\Connect;

use App\Support\PlatformSecret;

/**
 * Who may call whom, and for what (R-81). The one place that decision lives: config/connect.php `connections`, read
 * by the token endpoint and published in the registry. A pair that is not listed gets no token, so access between
 * two platforms can be withdrawn here without touching either of them.
 */
final class Connections
{
    /**
     * The scopes the caller may ask for at the receiver; empty when the pair is not connected.
     *
     * @return list<string>
     */
    public function scopes(string $caller, string $receiver): array
    {
        if ($caller === $receiver || ! self::party($caller) || ! self::party($receiver)) {
            return [];
        }

        return array_values(array_unique(array_filter((array) config('connect.connections.'.$caller.'.'.$receiver, []), 'is_string')));
    }

    /** A live platform, or a switched-on companion (Dot.Brains): the only place a companion counts as a party. */
    private static function party(string $key): bool
    {
        return PlatformSecret::live($key) || PlatformSecret::companionLive($key);
    }

    /**
     * Every receiver the caller may reach, with its scopes.
     *
     * @return array<string, list<string>>
     */
    public function from(string $caller): array
    {
        $out = [];

        foreach (array_keys((array) config('connect.connections.'.$caller, [])) as $receiver) {
            $scopes = $this->scopes($caller, (string) $receiver);

            if ($scopes !== []) {
                $out[(string) $receiver] = $scopes;
            }
        }

        return $out;
    }
}
