<?php

namespace App\Services\Journey;

use App\Models\PlatformFeature;

/**
 * Whether the business journey on the desk (Phase C) is open: the `journey_desk` feature of InfoDot in the central feature-control system,
 * as BookingFeature does for bookings. A missing row is NOT treated as available: the journey desk opens only when an administrator says so.
 */
class JourneyDeskFeature
{
    public const PLATFORM = 'infodot';

    public const KEY = 'journey_desk';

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
