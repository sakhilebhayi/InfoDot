<?php

namespace App\Services\Departments;

use App\Models\BusinessDepartment;
use App\Models\BusinessDepartmentPerson;
use App\Models\BusinessGoal;
use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\GoalsFeature;
use App\Services\Platforms\CompanyCatalogue;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Support\Departments;
use App\Support\IndustryPacks;
use App\Support\Processes\Rhythm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Business Operating System R2: what one department's page shows a reader who may open it, from InfoDot's own records: what needs attention,
 * the work under way, its processes, goals, people and platforms. A department also shows the work of the ones run inside it.
 *
 * Every list goes through DepartmentAccess, so work of a private department run inside this one is left out for those outside it, and
 * through ProcessAccess, so a draft is seen only by its writer and the people who approve.
 */
class DepartmentPage
{
    public const LIMIT = 8;

    public function __construct(
        private DepartmentsFeature $feature,
        private DepartmentRecords $records,
        private DepartmentAccess $privacy,
        private ProcessAccess $access,
        private ProcessService $service,
        private GoalsFeature $goals,
        private DepartmentMeasures $measures,
    ) {}

    /** Whether the way to departments is shown: to those who set them up, and to everyone else once one is switched on. */
    public function listed(User $user, Team $team): bool
    {
        return $this->feature->available() && ($this->access->approves($user, $team)
            || ($this->access->isMember($user, $team) && $this->records->of($team)->contains('enabled', true)));
    }

    /** @return array<string, mixed> */
    public function for(Team $team, User $user, BusinessDepartment $department): array
    {
        $all = $this->records->of($team);
        $holds = $all->filter(fn (BusinessDepartment $d) => $d->enabled && $d->joined_to === $department->key);
        $keys = [$department->key, ...$holds->keys()->all()];
        $members = $this->service->members($team)->keyBy('id');
        $processes = $this->processes($team, $user, $keys);
        $goals = $this->goals->available()
            ? $this->privacy->goals(BusinessGoal::where('team_id', $team->id)->where('status', BusinessGoal::OPEN), $user, $team)
                ->whereIn('department', $keys)->with(['owner:id,name', 'entries'])->orderBy('due_on')->get()
            : null;
        $openRuns = $this->openRuns($team, $user, $keys);
        $steps = $this->pressing($team, $user, $keys);
        $approves = $this->access->approves($user, $team);

        return [
            'manages' => $approves,
            'inside' => $department->joined_to !== null ? $all->get($department->joined_to) : null,
            'holds' => $holds,
            'hidden' => $this->privacy->hidden($user, $team),
            'me' => $user,
            'members' => $members,
            'people' => $department->people->filter(fn (BusinessDepartmentPerson $p) => $members->has($p->user_id))
                ->sortBy(fn (BusinessDepartmentPerson $p) => ($p->is_head ? '0' : '1').mb_strtolower((string) $members[$p->user_id]->name))->values(),
            'steps' => (clone $steps)->with(['assignee:id,name', 'run.process'])->orderByRaw('case when due_on is null then 1 else 0 end')->orderBy('due_on')->orderBy('id')->limit(self::LIMIT)->get(),
            'stepsTotal' => $steps->count(),
            'waiting' => $approves ? $processes->filter(fn (BusinessProcess $p) => $p->draft?->submitted_at !== null)->values() : collect(),
            'reviews' => $processes->filter(fn (BusinessProcess $p) => $p->reviewIsDue())->values(),
            'runs' => (clone $openRuns)->with('process')->withCount(['steps', 'steps as done_count' => fn (Builder $q) => $q->whereNotNull('done_at')])->latest()->latest('id')->limit(self::LIMIT)->get(),
            'runsTotal' => $openRuns->count(),
            'processes' => $processes->where('status', BusinessProcess::APPROVED)->values(),
            'drafts' => $processes->where('status', BusinessProcess::DRAFT)->values(),
            'goals' => $goals,
            'ready' => $this->access->drafts($user, $team) ? $this->ready($team, $keys, $processes) : collect(),
            'platforms' => $this->platforms($team, $user, $keys),
            'measures' => $this->measures->for($team, $user, $keys, $processes, $goals, $approves),
            'worthMeasuring' => $approves && $goals !== null ? $this->measures->suggested($keys) : [],
        ];
    }

    /**
     * The department's processes in use or being written, as far as this person may see them.
     *
     * @param  list<string>  $keys
     * @return Collection<int, BusinessProcess>
     */
    private function processes(Team $team, User $user, array $keys): Collection
    {
        return $this->privacy->processes(BusinessProcess::where('team_id', $team->id), $user, $team)
            ->whereIn('department', $keys)->where('status', '!=', BusinessProcess::RETIRED)
            ->with(['owner:id,name', 'currentVersion:id,number,steps,level', 'draft:id,process_id,number,submitted_at,drafted_by'])
            ->orderBy('name')->get()
            ->filter(fn (BusinessProcess $p) => $this->access->canView($user, $p->setRelation('team', $team)))->values()->toBase();
    }

    /**
     * @param  list<string>  $keys
     * @return Builder<ProcessRun>
     */
    private function openRuns(Team $team, User $user, array $keys): Builder
    {
        return $this->privacy->runs(ProcessRun::query()->where('team_id', $team->id)->where('status', ProcessRun::OPEN), $user, $team)
            ->whereHas('process', fn (Builder $q) => $q->whereIn('department', $keys));
    }

    /**
     * Unfinished steps that need someone now: due today or late, held up, or waiting for a sign-off.
     *
     * @param  list<string>  $keys
     * @return Builder<ProcessRunStep>
     */
    private function pressing(Team $team, User $user, array $keys): Builder
    {
        return $this->privacy->steps(ProcessRunStep::query()->whereNull('done_at'), $user, $team)
            ->whereHas('run', fn (Builder $q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN)->whereHas('process', fn (Builder $p) => $p->whereIn('department', $keys)))
            ->where(fn (Builder $q) => $q->where('due_on', '<', Rhythm::today()->addDay())->orWhereIn('hold', array_keys(ProcessRunStep::HOLDS))->orWhereNotNull('sign_off_asked_at'));
    }

    /**
     * Published library processes that belong here and this person sees no copy of yet: those of this kind of business first, then the general
     * ones, each in the order of its list.
     *
     * @param  list<string>  $keys
     * @param  Collection<int, BusinessProcess>  $has
     * @return Collection<int, ProcessTemplate>
     */
    private function ready(Team $team, array $keys, Collection $has): Collection
    {
        $slugs = collect($keys)->flatMap(fn (string $key) => IndustryPacks::processesFor($team->industry, $key))
            ->concat(collect($keys)->flatMap(fn (string $key) => Departments::all()[$key]['processes'] ?? []));

        return ProcessTemplate::published()->whereIn('slug', $slugs)->whereNotIn('id', $has->pluck('source_template_id')->filter())
            ->get(['id', 'slug', 'title', 'summary'])->sortBy(fn (ProcessTemplate $t) => $slugs->search($t->slug))->values()->toBase();
    }

    /**
     * The Dot platforms this department's work is done on, that the business has and this person can open.
     *
     * @param  list<string>  $keys
     * @return Collection<string, array<string, mixed>>
     */
    private function platforms(Team $team, User $user, array $keys): Collection
    {
        $openable = CompanyCatalogue::shared()->openable($user, $team);

        $order = collect($keys)->flatMap(fn (string $key) => Departments::all()[$key]['platforms'] ?? [])->unique()->values()->all();

        return $openable->only($order)->sortBy(fn (array $row) => array_search($row['key'], $order, true));
    }
}
