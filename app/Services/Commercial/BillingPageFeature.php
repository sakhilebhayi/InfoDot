<?php

namespace App\Services\Commercial;

use App\Services\Platforms\InfoDotFeature;

/**
 * Commercial readiness C4: whether the business billing page is open, the `billing_page` feature of InfoDot. A missing row is NOT treated
 * as available: the page opens only when an administrator says so. It is read-only either way; it never takes a payment.
 */
class BillingPageFeature extends InfoDotFeature
{
    public const KEY = 'billing_page';
}
