<?php

namespace App\Services\Gigs;

use App\Services\Platforms\InfoDotFeature;

/**
 * Whether the gig board is open: the `gigs` feature of InfoDot in the central feature-control system (R-61). A missing row is NOT available: the
 * board opens only when an administrator moves the row to available, exactly like `bookings` (R-63).
 */
class GigFeature extends InfoDotFeature
{
    public const KEY = 'gigs';
}
