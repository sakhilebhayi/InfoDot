<?php

namespace App\Services\Journey;

use App\Services\Platforms\InfoDotFeature;

/**
 * Business journey, Phase D: whether process recommendations are open, the `journey_recommendations` feature of InfoDot. They show only
 * where the journey desk is open too. A missing row is NOT treated as available: they open only when an administrator says so.
 */
class RecommendationsFeature extends InfoDotFeature
{
    public const KEY = 'journey_recommendations';

    public function available(): bool
    {
        return parent::available() && app(JourneyDeskFeature::class)->available();
    }
}
