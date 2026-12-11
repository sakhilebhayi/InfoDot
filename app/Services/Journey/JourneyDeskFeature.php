<?php

namespace App\Services\Journey;

use App\Services\Platforms\InfoDotFeature;

/**
 * Whether the business journey on the desk (Phase C) is open: the `journey_desk` feature of InfoDot in the central feature-control system,
 * as BookingFeature does for bookings. A missing row is NOT treated as available: the journey desk opens only when an administrator says so.
 */
class JourneyDeskFeature extends InfoDotFeature
{
    public const KEY = 'journey_desk';
}
