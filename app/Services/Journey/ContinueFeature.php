<?php

namespace App\Services\Journey;

use App\Services\Platforms\InfoDotFeature;

/** Guided onboarding G3: the desk opens on where the person stopped, and the email and the progress page follow the one list of work. */
class ContinueFeature extends InfoDotFeature
{
    public const KEY = 'continue';

    public function available(): bool
    {
        return parent::available() && app(WorkListFeature::class)->available() && app(JourneyDeskFeature::class)->available();
    }
}
