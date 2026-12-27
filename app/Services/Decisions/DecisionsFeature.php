<?php

namespace App\Services\Decisions;

use App\Services\Platforms\InfoDotFeature;

/** Whether the one list of decisions is open, the `decisions` feature of InfoDot. Off, the page answers 404 and nothing links to it. */
class DecisionsFeature extends InfoDotFeature
{
    public const KEY = 'decisions';
}
