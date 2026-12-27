<?php

namespace App\Services\Week;

use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\WorkListFeature;
use App\Services\Platforms\InfoDotFeature;

/** Guided onboarding G4: work that comes round again, and the short review on the first visit of a new week. */
class WeekFeature extends InfoDotFeature
{
    public const KEY = 'the_week';

    public function available(): bool
    {
        return parent::available() && app(WorkListFeature::class)->available() && app(JourneyDeskFeature::class)->available();
    }
}
