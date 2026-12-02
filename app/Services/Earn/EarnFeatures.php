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

    public function abortUnless(string $key): void
    {
        abort_unless($this->available($key), 404);
    }
}
