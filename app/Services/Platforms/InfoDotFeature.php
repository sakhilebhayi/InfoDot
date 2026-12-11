<?php

namespace App\Services\Platforms;

use App\Models\PlatformFeature;

/**
 * One of InfoDot's own features in the central feature-control system (R-61), read once per request. A missing row is NOT treated as
 * available (unlike a platform's own unlisted features): the feature opens only when an administrator moves its row to available.
 * Each feature is a subclass that names its `KEY`.
 */
abstract class InfoDotFeature
{
    public const PLATFORM = 'infodot';

    public const KEY = '';

    private ?PlatformFeature $row = null;

    private bool $loaded = false;

    public function row(): ?PlatformFeature
    {
        if (! $this->loaded) {
            $this->row = PlatformFeature::query()->where('platform_key', static::PLATFORM)->where('key', static::KEY)->first();
            $this->loaded = true;
        }

        return $this->row;
    }

    public function available(): bool
    {
        return $this->row()?->isAvailable() === true;
    }
}
