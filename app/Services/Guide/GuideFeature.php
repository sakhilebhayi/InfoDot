<?php

namespace App\Services\Guide;

use App\Services\Platforms\InfoDotFeature;

/**
 * Whether the Business Guide button shows on signed-in pages: the `business_guide` feature of InfoDot in the central feature-control
 * system. Registered in development, so nothing shows until an administrator makes it available.
 */
class GuideFeature extends InfoDotFeature
{
    public const KEY = 'business_guide';
}
