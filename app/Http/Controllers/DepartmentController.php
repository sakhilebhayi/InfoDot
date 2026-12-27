<?php

namespace App\Http\Controllers;

use App\Models\BusinessDepartment;
use App\Models\BusinessDepartmentPerson;
use App\Models\BusinessGoal;
use App\Models\BusinessProcess;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Departments\DepartmentPage;
use App\Services\Departments\DepartmentRecords;
use App\Services\Departments\DepartmentService;
use App\Services\Departments\DepartmentsFeature;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Support\Departments;
use App\Support\DepartmentSizes;
use App\Support\IndustryPacks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Business Operating System R1 and R2: the departments a business has, who is in each and what belongs there, behind the departments switch.
 * Everyone in the business reads the list and each department's page, except a private department they are not in (404). Only the owner and
 * administrators set departments up; every other address here answers anyone else with a 404.
 */
class DepartmentController extends Controller
{
    public function __construct(
        private DepartmentsFeature $feature,
        private DepartmentService $departments,
        private DepartmentRecords $records,
        private ProcessAccess $access,
        private ProcessService $processes,
        private DepartmentAccess $privacy,
        private DepartmentPage $page,
    ) {}

    /** The list. The people who manage departments set them up here; everyone else is shown which there are and which they can open. */
    public function index(Request $request, Team $team): View
    {
        $user = $this->reader($request, $team);

        if (! $this->access->approves($user, $team)) {
            $on = $this->inOrder($team)->filter(fn (BusinessDepartment $d) => $d->enabled);

            return view('business.departments.list', [
                'team' => $team,
                'on' => $on,
                'hidden' => $this->privacy->hidden($user, $team),
                'people' => $this->processes->members($team)->keyBy('id'),
                'me' => $user,
            ]);
        }

        $has = $this->inOrder($team);
        $on = $has->filter(fn (BusinessDepartment $d) => $d->enabled);
        // The number typed in the question on this page, or the one on the business profile.
        $asked = filter_var($request->query('employees'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
        $employees = $has->isNotEmpty() ? null : ($asked !== false ? $asked : $team->profile?->employee_count);
        $count = fn (string $model) => $model::where('team_id', $team->id)->whereNotNull('department')->selectRaw('department, count(*) as n')->groupBy('department')->pluck('n', 'department');

        return view('business.departments.index', [
            'team' => $team,
            'on' => $on,
            'employees' => $employees,
            'suggested' => $employees === null ? [] : DepartmentSizes::suggest($employees),
            'off' => collect(Departments::all())->except($on->keys()->all()),
            'has' => $has,
            'people' => $this->processes->members($team)->keyBy('id'),
            'processCounts' => $count(BusinessProcess::class),
            'goalCounts' => $count(BusinessGoal::class),
            'processes' => BusinessProcess::where('team_id', $team->id)->whereNull('department')->orderBy('name')->get(),
            'goals' => BusinessGoal::where('team_id', $team->id)->whereNull('department')->orderBy('title')->get(),
        ]);
    }

    /** R2: the department at work, for everyone who may see it. */
    public function show(Request $request, Team $team, string $key): View
    {
        $user = $this->reader($request, $team);
        $department = $this->department($team, $key);
        abort_if(in_array($key, $this->privacy->hidden($user, $team), true), 404);

        return view('business.departments.show', ['team' => $team, 'department' => $department, 'listed' => Departments::all()[$key]] + $this->page->for($team, $user, $department));
    }

    /** Who works in it, what it is called, where it is run and whether its work is private. */
    public function settings(Request $request, Team $team, string $key): View
    {
        $this->manager($request, $team);
        $department = $this->department($team, $key);
        $has = $this->inOrder($team)->filter(fn (BusinessDepartment $d) => $d->enabled);
        $members = $this->processes->members($team)->sortBy('name');
        $in = $department->people->pluck('user_id');

        return view('business.departments.settings', [
            'team' => $team,
            'department' => $department,
            'listed' => Departments::all()[$key],
            'usual' => IndustryPacks::nameFor($team->industry, $key),
            'on' => $has,
            'holds' => $has->filter(fn (BusinessDepartment $d) => $d->joined_to === $key),
            'joinable' => $has->filter(fn (BusinessDepartment $d) => $d->key !== $key && $d->joined_to === null),
            'people' => $department->people->filter(fn (BusinessDepartmentPerson $p) => $members->contains('id', $p->user_id))
                ->sortBy(fn (BusinessDepartmentPerson $p) => ($p->is_head ? '0' : '1').mb_strtolower((string) $members->firstWhere('id', $p->user_id)?->name))->values(),
            'members' => $members->keyBy('id'),
            'others' => $members->reject(fn (User $u) => $in->contains($u->id)),
            'processes' => BusinessProcess::where('team_id', $team->id)->where('department', $key)->orderBy('name')->get(),
            'goals' => BusinessGoal::where('team_id', $team->id)->where('department', $key)->orderBy('title')->get(),
        ]);
    }

    public function start(Request $request, Team $team): RedirectResponse
    {
        $this->manager($request, $team);
        $data = $request->validate(['employees' => ['required', 'integer', 'min:0', 'max:1000000']]);
        $started = $this->departments->start($team, (int) $data['employees']);

        return redirect()->route('business.departments', $team)
            ->with('status', $started ? 'Your departments are on. Open each one to say who works in it.' : 'This business already has departments, so nothing was changed.');
    }

    public function enable(Request $request, Team $team, string $key): RedirectResponse
    {
        $this->manager($request, $team);
        $department = $this->departments->save($team, $key, ['enabled' => true]);

        return redirect()->route('business.departments.settings', [$team, $key])->with('status', $department->label().' is on. Say who works in it.');
    }

    public function disable(Request $request, Team $team, string $key): RedirectResponse
    {
        $this->manager($request, $team);
        $department = $this->department($team, $key);
        $this->departments->save($team, $key, ['enabled' => false, 'joined_to' => null]);

        return redirect()->route('business.departments', $team)->with('status', $department->label().' is off. Its people and work are kept.');
    }

    public function update(Request $request, Team $team, string $key): RedirectResponse
    {
        $this->manager($request, $team);
        $this->department($team, $key);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'joined_to' => ['nullable', 'string', Rule::in(array_keys(Departments::all()))],
            'private' => ['nullable', 'boolean'],
        ], ['name.max' => 'Keep the name to 60 characters.', 'joined_to.in' => 'Choose a department from the list.']);
        $this->departments->save($team, $key, ['name' => $data['name'] ?? null, 'joined_to' => $data['joined_to'] ?? null, 'private' => $request->boolean('private')]);

        return redirect()->route('business.departments.settings', [$team, $key])->with('status', 'Saved.');
    }

    /** Puts someone in the department, or makes someone already in it the head (or no longer the head). */
    public function person(Request $request, Team $team, string $key): RedirectResponse
    {
        $this->manager($request, $team);
        $department = $this->department($team, $key);
        $data = $request->validate(['user_id' => ['required', 'integer'], 'head' => ['nullable', 'boolean']], ['user_id.required' => 'Choose a person.']);
        $person = $this->processes->members($team)->firstWhere('id', (int) $data['user_id']);
        abort_if($person === null, 404);
        $this->departments->addPerson($department, $person, $request->boolean('head'));

        return redirect()->route('business.departments.settings', [$team, $key])
            ->with('status', $request->boolean('head') ? $person->name.' now heads '.$department->label().'.' : 'Saved.');
    }

    public function removePerson(Request $request, Team $team, string $key, int $person): RedirectResponse
    {
        $this->manager($request, $team);
        $this->departments->removePerson($this->department($team, $key), $person);

        return redirect()->route('business.departments.settings', [$team, $key])->with('status', 'Taken out of the department.');
    }

    /** Places processes and goals: each one's department, or empty for none. Only what changed is written. */
    public function place(Request $request, Team $team): RedirectResponse
    {
        $user = $this->manager($request, $team);
        $on = $this->inOrder($team)->filter(fn (BusinessDepartment $d) => $d->enabled)->keys()->all();
        $data = $request->validate([
            'process' => ['nullable', 'array', 'max:500'], 'process.*' => ['nullable', 'string', Rule::in($on)],
            'goal' => ['nullable', 'array', 'max:500'], 'goal.*' => ['nullable', 'string', Rule::in($on)],
        ], ['process.*.in' => 'Choose a department that is switched on.', 'goal.*.in' => 'Choose a department that is switched on.']);
        $moved = 0;

        foreach (BusinessProcess::where('team_id', $team->id)->whereIn('id', array_keys($data['process'] ?? []))->get() as $process) {
            $to = $data['process'][$process->id] ?? null;
            $moved += (int) ($process->department !== $to);
            $this->departments->placeProcess($process, $user, $to);
        }

        foreach (BusinessGoal::where('team_id', $team->id)->whereIn('id', array_keys($data['goal'] ?? []))->get() as $goal) {
            $to = $data['goal'][$goal->id] ?? null;
            $moved += (int) ($goal->department !== $to);
            $this->departments->placeGoal($goal, $to);
        }

        return back()->with('status', $moved === 0 ? 'Nothing was changed.' : ($moved === 1 ? '1 item moved.' : $moved.' items moved.'));
    }

    /** The person, once it is certain they are in this business and departments are open. */
    private function reader(Request $request, Team $team): User
    {
        $user = $request->user();
        abort_unless(! $team->personal_team && $this->feature->available() && $this->access->isMember($user, $team), 404);

        return $user;
    }

    /** The person, once it is certain they may manage this business's departments. */
    private function manager(Request $request, Team $team): User
    {
        $user = $this->reader($request, $team);
        abort_unless($this->access->approves($user, $team), 404);

        return $user;
    }

    private function department(Team $team, string $key): BusinessDepartment
    {
        $department = $this->records->of($team)->get($key);
        abort_unless($department !== null && $department->enabled && Departments::has($key), 404);

        return $department;
    }

    /** @return Collection<string, BusinessDepartment> the business's departments in the order of the list */
    private function inOrder(Team $team): Collection
    {
        $has = $this->records->of($team);

        return collect(Departments::all())->intersectByKeys($has)->map(fn (array $listed, string $key): BusinessDepartment => $has[$key]);
    }
}
