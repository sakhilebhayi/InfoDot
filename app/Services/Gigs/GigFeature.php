<?php

namespace App\Services\Gigs;

use App\Models\PlatformFeature;

/**
 * Whether the gig board is open: the `gigs` feature of InfoDot in the central feature-control system (R-61). A missing row is NOT available: the
 * board opens only when an administrator moves the row to available, exactly like `bookings` (R-63).
 */
class GigFeature
{
    public const PLATFORM = 'infodot';

    public const KEY = 'gigs';

    private ?PlatformFeature $row = null;

    private bool $loaded = false;

    public function row(): ?PlatformFeature
    {
        if (! $this->loaded) {
            $this->row = PlatformFeature::query()->where('platform_key', self::PLATFORM)->where('key', self::KEY)->first();
            $this->loaded = true;
        }

        return $this->row;
    }

    public function available(): bool
    {
        return $this->row()?->isAvailable() === true;
    }
}
