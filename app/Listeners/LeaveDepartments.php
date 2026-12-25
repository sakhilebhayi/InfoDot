<?php

namespace App\Listeners;

use App\Services\Departments\DepartmentService;
use Laravel\Jetstream\Events\TeamMemberRemoved;

/** A person who leaves or is removed from a business leaves its departments too, so coming back later does not reopen a private one to them. */
class LeaveDepartments
{
    public function __construct(private DepartmentService $departments) {}

    public function handle(TeamMemberRemoved $event): void
    {
        $this->departments->personLeft((int) $event->team->getKey(), (int) $event->user->getKey());
    }
}
