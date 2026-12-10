<?php

namespace App\Services\Workspace;

use App\Models\PlatformFeature;

/**
 * Whether the business workspace (W1) is the signed-in home: the `workspace` feature of InfoDot in the central feature-control system,
 * as BookingFeature does for bookings. A missing row is NOT treated as available: the workspace opens only when an administrator says so.
 */
class WorkspaceFeature
{
    public const PLATFORM = 'infodot';

    public const KEY = 'workspace';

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
