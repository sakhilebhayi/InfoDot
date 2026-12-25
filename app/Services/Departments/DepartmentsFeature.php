<?php

namespace App\Services\Departments;

use App\Services\Platforms\InfoDotFeature;

/**
 * Whether departments are open, the `departments` feature of InfoDot. The switch decides what is shown and what can be changed. It does not
 * decide privacy: a department made private stays private when the switch is turned off (see DepartmentAccess).
 */
class DepartmentsFeature extends InfoDotFeature
{
    public const KEY = 'departments';
}
