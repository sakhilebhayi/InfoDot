<?php

namespace App\Services\Brains;

use App\Services\Platforms\InfoDotFeature;

/**
 * Whether the "Ask about your business" page is open: the `brains_ask` feature of InfoDot in the central feature-control system.
 * Registered in development, so nothing shows until an administrator makes it available, and even then only for the companies
 * on Dot.Brains' pilot list (see Brains::servesCompany).
 */
class AskFeature extends InfoDotFeature
{
    public const KEY = 'brains_ask';
}
