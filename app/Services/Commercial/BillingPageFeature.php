<?php

namespace App\Services\Commercial;

use App\Models\PlatformFeature;

/**
 * Commercial readiness C4: whether the business billing page is open, the `billing_page` feature of InfoDot. A missing row is NOT treated
 * as available: the page opens only when an administrator says so. It is read-only either way; it never takes a payment.
 */
class BillingPageFeature
{
    public const PLATFORM = 'infodot';

    public const KEY = 'billing_page';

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
