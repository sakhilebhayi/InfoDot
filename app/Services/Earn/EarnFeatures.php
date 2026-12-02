<?php

namespace App\Services\Earn;

use App\Models\PlatformFeature;

/**
 * Which parts of "Earn without an idea" (R-76) are open. Each part is its own InfoDot feature row (R-61); a missing row is not available, so a
 * part opens only when an administrator opens it, exactly like `bookings` and `gigs`.
 */
class EarnFeatures
{
    public const IDEA_FINDER = 'idea_finder';

    public const PACKS = 'business_packs';

    public const GIGS = 'gigs';

    public function available(string $key): bool
    {
        return PlatformFeature::query()->where('platform_key', 'infodot')->where('key', $key)->first()?->isAvailable() === true;
    }

    /** Whether any part of Earn is open: the Earn page and its menu entry exist only then. */
    public function anyOpen(): bool
    {
        return PlatformFeature::query()->where('platform_key', 'infodot')
            ->whereIn('key', [self::IDEA_FINDER, self::PACKS, self::GIGS, 'sell_what_you_know', 'partners', 'copy_a_business', 'first_income_challenge'])
            ->where('state', PlatformFeature::AVAILABLE)->exists();
    }

    public function abortUnless(string $key): void
    {
        abort_unless($this->available($key), 404);
    }
}
