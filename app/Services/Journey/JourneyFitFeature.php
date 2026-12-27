<?php

namespace App\Services\Journey;

use App\Services\Platforms\InfoDotFeature;

/**
 * Guided onboarding G1: whether the journey follows the kind of business, the `journey_fit` feature of InfoDot. It works only where the
 * journey desk is open too. A missing row is NOT treated as available: it opens only when an administrator says so.
 */
class JourneyFitFeature extends InfoDotFeature
{
    public const KEY = 'journey_fit';

    public function available(): bool
    {
        return parent::available() && app(JourneyDeskFeature::class)->available();
    }
}
