<?php

namespace App\Services\Journey;

use App\Services\Platforms\InfoDotFeature;

/**
 * Business journey, Phase F: whether process insights are open, the `journey_insights` feature of InfoDot. They show only where the journey
 * desk is open too. A missing row is NOT treated as available: they open only when an administrator says so.
 */
class InsightsFeature extends InfoDotFeature
{
    public const KEY = 'journey_insights';

    public function available(): bool
    {
        return parent::available() && app(JourneyDeskFeature::class)->available();
    }
}
