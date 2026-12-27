<?php

namespace App\Services\Onboarding;

use App\Services\Journey\JourneyFitFeature;
use App\Services\Platforms\InfoDotFeature;

/** Guided onboarding G2: joining in five short screens, the `joining` feature of InfoDot. It ends on the journey, so it needs the journey that fits. */
class JoiningFeature extends InfoDotFeature
{
    public const KEY = 'joining';

    public function available(): bool
    {
        return parent::available() && app(JourneyFitFeature::class)->available();
    }
}
