<?php

namespace App\Services\Workspace;

use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\WorkListFeature;
use App\Services\Platforms\InfoDotFeature;

/** Guided onboarding G6: the signed-in home follows where the business is. It rests on the workspace, the journey desk and the one list of work. */
class HomeStagesFeature extends InfoDotFeature
{
    public const KEY = 'home_stages';

    public function available(): bool
    {
        return parent::available() && app(WorkspaceFeature::class)->available() && app(JourneyDeskFeature::class)->available() && app(WorkListFeature::class)->available();
    }
}
