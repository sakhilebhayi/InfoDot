<?php

namespace App\Services\Journey;

use App\Services\Platforms\InfoDotFeature;

/**
 * Business journey, Phase E: whether business goals are open, the `journey_goals` feature of InfoDot. They show only
 * where the journey desk is open too. A missing row is NOT treated as available: they open only when an administrator says so.
 */
class GoalsFeature extends InfoDotFeature
{
    public const KEY = 'journey_goals';

    public function available(): bool
    {
        return parent::available() && app(JourneyDeskFeature::class)->available();
    }
}
