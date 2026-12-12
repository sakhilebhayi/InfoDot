<?php

namespace App\Services\Workspace;

use App\Services\Platforms\InfoDotFeature;

/**
 * Whether the business workspace (W1) is the signed-in home: the `workspace` feature of InfoDot in the central feature-control system,
 * as BookingFeature does for bookings. A missing row is NOT treated as available: the workspace opens only when an administrator says so.
 */
class WorkspaceFeature extends InfoDotFeature
{
    public const KEY = 'workspace';
}
