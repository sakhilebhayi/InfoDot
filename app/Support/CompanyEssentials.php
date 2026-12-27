<?php

namespace App\Support;

use App\Models\Team;
use App\Models\TeamProfile;

/**
 * What a company page needs before people can find and trust it: a description, an industry, a way to contact it and a logo. Read from the
 * company's own records each time; nothing is stored. Used by the home page and the progress page (W2).
 */
class CompanyEssentials
{
    /** @return array<string, bool> each essential => whether it is still missing */
    public static function check(Team $team, ?TeamProfile $profile = null): array
    {
        $profile ??= $team->profile()->first();

        return [
            'a description' => blank($profile?->description),
            'an industry' => blank($team->industry) || $team->industry === 'general',
            'a way to contact it' => blank($profile?->website) && blank($profile?->contact_email) && blank($profile?->contact_phone),
            'a logo' => ! $team->logo()->exists(),
        ];
    }

    /** @return list<string> */
    public static function missing(Team $team): array
    {
        return array_keys(array_filter(self::check($team)));
    }
}
