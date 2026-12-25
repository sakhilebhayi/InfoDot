<?php

namespace App\Services\Departments;

use App\Models\BusinessDepartment;
use App\Models\BusinessGoal;
use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\Team;
use App\Models\User;
use App\Services\Brains\BrainsKnowledge;
use App\Support\Departments;
use App\Support\DepartmentSizes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Changes to a business's departments. Permission checks are the caller's: only the owner and administrators change departments.
 */
class DepartmentService
{
    public function __construct(private DepartmentRecords $records, private BrainsKnowledge $brains) {}

    /**
     * Switches a department on or off, names it, runs it inside another and makes it private or open. Only what is given changes. A new
     * department is on and open unless said otherwise.
     *
     * @param  array{enabled?: bool, name?: ?string, joined_to?: ?string, private?: bool}  $changes
     */
    public function save(Team $team, string $key, array $changes = []): BusinessDepartment
    {
        abort_unless(Departments::has($key), 404);

        $department = DB::transaction(function () use ($team, $key, $changes) {
            // One change to a business's departments at a time, so two cannot join each other.
            Team::whereKey($team->id)->lockForUpdate()->first();
            $all = BusinessDepartment::where('team_id', $team->id)->get()->keyBy('key');
            $department = $all->get($key) ?? new BusinessDepartment(['team_id' => $team->id, 'key' => $key, 'enabled' => true, 'private' => false]);

            if (array_key_exists('name', $changes)) {
                $name = Str::limit(trim((string) $changes['name']), 60, '');
                $department->name = $name === '' || $name === Departments::all()[$key]['name'] ? null : $name;
            }

            if (array_key_exists('private', $changes)) {
                $department->private = (bool) $changes['private'];
            }

            if (array_key_exists('enabled', $changes)) {
                $department->enabled = (bool) $changes['enabled'];
            }

            if (array_key_exists('joined_to', $changes)) {
                $department->joined_to = filled($changes['joined_to']) ? (string) $changes['joined_to'] : null;
            }

            $holds = $all->first(fn (BusinessDepartment $d) => $d->joined_to === $key && $d->enabled);

            if ($holds !== null && (! $department->enabled || $department->joined_to !== null)) {
                throw ValidationException::withMessages(['department' => $holds->label().' is run inside '.$department->label().'. Move it out first.']);
            }

            if ($department->joined_to !== null) {
                $target = $all->get($department->joined_to);

                if ($department->joined_to === $key || $target === null || ! $target->enabled || $target->joined_to !== null) {
                    throw ValidationException::withMessages(['joined_to' => 'Choose a department that is switched on and stands on its own.']);
                }
            }

            $department->save();

            return $department;
        });

        $this->tellBrains($team, $key);

        return $department;
    }

    /** Switches on what is suggested for a business of this size. Only for a business that has set up no department yet, so nothing is overwritten. */
    public function start(Team $team, int $employees): bool
    {
        return DB::transaction(function () use ($team, $employees): bool {
            Team::whereKey($team->id)->lockForUpdate()->first();

            if (BusinessDepartment::where('team_id', $team->id)->exists()) {
                return false;
            }

            foreach (DepartmentSizes::suggest($employees) as $key => $as) {
                $this->save($team, $key, ['joined_to' => $as['joined_to'], 'name' => $as['plain'] ? Departments::all()[$key]['plain_name'] : null]);
            }

            return true;
        });
    }

    /** Puts someone of the business in the department, or changes whether they head it. A new head takes over from the one before. */
    public function addPerson(BusinessDepartment $department, User $person, bool $head = false): void
    {
        if (! $person->belongsToTeam($department->team)) {
            throw ValidationException::withMessages(['user_id' => 'Choose someone in this business.']);
        }

        DB::transaction(function () use ($department, $person, $head) {
            BusinessDepartment::whereKey($department->id)->lockForUpdate()->first();

            if ($head) {
                $department->people()->where('user_id', '!=', $person->id)->where('is_head', true)->update(['is_head' => false]);
            }

            $department->people()->updateOrCreate(['user_id' => $person->id], ['is_head' => $head]);
        });

        $this->records->forget();
    }

    public function removePerson(BusinessDepartment $department, int $userId): void
    {
        $department->people()->where('user_id', $userId)->delete();
        $this->records->forget();
    }

    /** Someone left the business: they are in none of its departments, and are not put back if they return. */
    public function personLeft(int $teamId, int $userId): void
    {
        DB::table('business_department_people')->where('user_id', $userId)
            ->whereIn('department_id', DB::table('business_departments')->where('team_id', $teamId)->select('id'))->delete();
        $this->records->forget();
    }

    /** Places a process in a department, or takes it out of every one (null). */
    public function placeProcess(BusinessProcess $process, User $by, ?string $key): void
    {
        abort_unless($key === null || Departments::has($key), 404);

        if ($process->department === $key) {
            return;
        }

        DB::transaction(function () use ($process, $by, $key) {
            $from = $process->department;
            $process->update(['department' => $key]);
            BusinessProcessEvent::record($process, $by, 'department_changed', ['from' => $from, 'to' => $key]);
        });
    }

    public function placeGoal(BusinessGoal $goal, ?string $key): void
    {
        abort_unless($key === null || Departments::has($key), 404);
        $goal->update(['department' => $key]);
    }

    /** What Dot.Brains holds is read by the whole business, so a procedure leaves it when its department becomes private and returns when it opens. */
    private function tellBrains(Team $team, string $key): void
    {
        BusinessProcess::where('team_id', $team->id)->where('department', $key)
            ->orWhere(fn ($q) => $q->where('team_id', $team->id)->whereIn('department', BusinessDepartment::where('team_id', $team->id)->where('joined_to', $key)->select('key')))
            ->get()->each(fn (BusinessProcess $p) => $this->brains->process($p));
    }
}
