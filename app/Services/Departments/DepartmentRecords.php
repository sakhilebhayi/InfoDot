<?php

namespace App\Services\Departments;

use App\Models\BusinessDepartment;
use App\Models\Team;
use Illuminate\Support\Collection;

/** A business's departments with their people, read once per request and read again after any change. */
class DepartmentRecords
{
    /** @var array<int, Collection<string, BusinessDepartment>> */
    private array $held = [];

    /** @return Collection<string, BusinessDepartment> by key */
    public function of(Team $team): Collection
    {
        return $this->held[$team->id] ??= BusinessDepartment::where('team_id', $team->id)->with('people')->get()->keyBy('key')->toBase();
    }

    public function forget(): void
    {
        $this->held = [];
    }
}
