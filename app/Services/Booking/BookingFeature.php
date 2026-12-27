<?php

namespace App\Services\Booking;

use App\Services\Platforms\InfoDotFeature;

/**
 * Whether appointment booking is open at all: the `bookings` feature of InfoDot in the central feature-control system (R-61). An administrator
 * moves it between available, disabled, development and retired in the platform catalogue. A missing row is NOT treated as available (unlike a
 * platform's own unlisted features): booking opens only when the row says so.
 */
class BookingFeature extends InfoDotFeature
{
    public const KEY = 'bookings';

    /** What to tell a person when it is not available, or null when it is. */
    public function message(): ?string
    {
        return $this->available() ? null : ($this->row()?->unavailableMessage() ?? 'Appointment booking is not open yet.');
    }
}
