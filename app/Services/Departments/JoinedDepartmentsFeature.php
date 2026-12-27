<?php

namespace App\Services\Departments;

use App\Services\Platforms\InfoDotFeature;

/** Whether work passes from one department to the next, the `joined_departments` feature of InfoDot. Off, everything is as it was before. */
class JoinedDepartmentsFeature extends InfoDotFeature
{
    public const KEY = 'joined_departments';
}
