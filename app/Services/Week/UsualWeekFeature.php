<?php

namespace App\Services\Week;

use App\Services\Platforms\InfoDotFeature;

/** Guided onboarding G7: the lists that usually come round in each kind of business. They come round through the week switch. */
class UsualWeekFeature extends InfoDotFeature
{
    public const KEY = 'usual_week';

    public function available(): bool
    {
        return parent::available() && app(WeekFeature::class)->available();
    }
}
