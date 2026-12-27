<?php

namespace App\Services\Brains;

use App\Models\Team;
use App\Models\User;
use App\Services\Connect\Connections;
use App\Services\Connect\TokenIssuer;

/**
 * Dot.Brains, the business intelligence service (its own repository and server). InfoDot treats it as a companion: a
 * Connect caller and receiver with no sign-in of its own and no place in the platform catalogue. Two switches, both off
 * by default (config/connect.php `companions.brain`):
 *  - enabled, with a URL: Brains may hold Connect tokens at all;
 *  - the pilot list: the only companies it may act for. Empty means none.
 *
 * It never acts on its own: every token it gets for a person needs a token InfoDot gave it for that person minutes
 * earlier (see TokenController), so there is no background access in anyone's name.
 */
final class Brains
{
    public const KEY = 'brain';

    public function __construct(private TokenIssuer $issuer, private Connections $connections) {}

    public static function enabled(): bool
    {
        return (bool) config('connect.companions.brain.enabled', false) && self::url() !== '';
    }

    public static function url(): string
    {
        return rtrim((string) config('connect.companions.brain.url', ''), '/');
    }

    /** Whether Brains may work for this company: switched on, and the company is in the pilot. */
    public static function servesCompany(Team $company): bool
    {
        if (! self::enabled() || $company->personal_team) {
            return false;
        }

        $pilot = array_map('strtolower', (array) config('connect.companions.brain.pilot_companies', []));

        return in_array(strtolower((string) $company->uuid), $pilot, true);
    }

    /**
     * A token for the browser of this person to ask Brains about this company, or null when Brains does not serve it.
     * Brains checks it offline with InfoDot's public keys.
     */
    public function askToken(User $person, Team $company): ?string
    {
        if (! self::servesCompany($company) || ! $person->belongsToTeam($company)) {
            return null;
        }

        $scopes = $this->connections->scopes('infodot', self::KEY);

        if (! in_array('brain.ask', $scopes, true)) {
            return null;
        }

        return $this->issuer->onBehalf('infodot', self::KEY, array_values(array_intersect($scopes, ['brain.ask', 'brain.actions'])), $person, $company);
    }
}
