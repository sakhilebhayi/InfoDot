<?php

namespace App\Services\Journey;

use App\Models\PlatformFeature;

/**
 * Business journey, Phase F: whether process insights are open, the `journey_insights` feature of InfoDot. They show only where the journey
 * desk is open too. A missing row is NOT treated as available: they open only when an administrator says so.
 */
class InsightsFeature
{
    public const PLATFORM = 'infodot';

    public const KEY = 'journey_insights';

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
        return $this->row()?->isAvailable() === true && app(JourneyDeskFeature::class)->available();
    }
}
