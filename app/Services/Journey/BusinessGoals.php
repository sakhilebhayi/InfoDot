<?php

namespace App\Services\Journey;

use App\Models\BusinessGoal;
use App\Models\BusinessGoalEntry;
use App\Models\BusinessProcess;
use App\Models\JourneyAnswer;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Services\Results\Milestones;
use App\Support\Processes\Rhythm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Business journey, Phase E: business goals. Owners and administrators set a goal (from a starter or in their own words), link the library
 * processes that support it, change who owns it and when it is due, and close it. Owners, administrators and managers enter its progress
 * as a figure; every figure is kept. Everyone in the company can read it.
 *
 * Next to the figures the business entered, InfoDot shows only what it knows itself about the linked processes: whether the business has
 * adopted each one, the runs finished since the goal was set (and how many with every step done by its date), and steps late now. It never
 * works out a figure for the goal and never says the processes caused a change.
 */
class BusinessGoals
{
    public function __construct(private ProcessAccess $access, private ProcessService $processes, private DepartmentAccess $departments) {}

    public function canSet(User $user, Team $team): bool
    {
        return $this->access->approves($user, $team);
    }

    public function canRecord(User $user, Team $team): bool
    {
        return $this->access->drafts($user, $team);
    }

    public function canRead(User $user, Team $team): bool
    {
        return $this->access->isMember($user, $team);
    }

    /**
     * The starter goals, each with its processes as published templates (in the starter's order) and its platforms by name.
     *
     * @return array<string, array{title: string, unit: string, direction: string, from: ?int, to: ?int, templates: Collection<int, ProcessTemplate>, platforms: list<string>}>
     */
    public function starters(): array
    {
        $starters = (array) config('goals.starters', []);
        $slugs = collect($starters)->pluck('processes')->flatten()->unique()->all();
        $templates = ProcessTemplate::published()->whereIn('slug', $slugs)->get()->keyBy('slug');
        $out = [];

        foreach ($starters as $key => $s) {
            $out[(string) $key] = [
                'title' => (string) $s['title'],
                'unit' => (string) $s['unit'],
                'direction' => (string) $s['direction'],
                'from' => $s['from'] ?? null,
                'to' => $s['to'] ?? null,
                'templates' => collect((array) $s['processes'])->map(fn ($slug) => $templates->get($slug))->filter()->values(),
                'platforms' => collect((array) ($s['platforms'] ?? []))->map(fn ($k) => config("ecosystem.platforms.{$k}.name"))->filter()->values()->all(),
            ];
        }

        return $out;
    }

    /** @return array<string, string> the starter goals a library process helps with, by key */
    public static function helpedBy(string $slug): array
    {
        return array_map(fn (array $s): string => (string) $s['title'], array_filter((array) config('goals.starters', []), fn (array $s): bool => in_array($slug, $s['processes'], true)));
    }

    /**
     * @param  array{title: string, starter: ?string, unit: string, start_value: float|string, target_value: float|string, due_on: string, owner_id?: ?int, department?: ?string, templates?: list<int|string|null>}  $data
     */
    public function create(Team $team, User $by, array $data): BusinessGoal
    {
        $this->mustDiffer($data['start_value'], $data['target_value']);
        $owner = $this->member($team, $data['owner_id'] ?? null);

        return DB::transaction(function () use ($team, $by, $data, $owner) {
            $goal = BusinessGoal::create([
                'team_id' => $team->id,
                'title' => Str::limit(trim($data['title']), 160, ''),
                'starter' => isset(config('goals.starters')[$data['starter'] ?? '']) ? $data['starter'] : null,
                'unit' => Str::limit(trim($data['unit']), 40, ''),
                'start_value' => $data['start_value'],
                'target_value' => $data['target_value'],
                'due_on' => $data['due_on'],
                'owner_id' => $owner?->id,
                'department' => $data['department'] ?? null,
                'status' => BusinessGoal::OPEN,
                'created_by' => $by->id,
            ]);
            $this->link($goal, $by, $data['templates'] ?? []);

            return $goal;
        });
    }

    /**
     * Who owns the goal, its title and its date. The starting figure, the target and the unit are not changed once set: a new target is a
     * new goal, so the figures already entered keep their meaning.
     *
     * @param  array{title: string, due_on: string, owner_id: ?int}  $data
     */
    public function update(BusinessGoal $goal, array $data): void
    {
        $owner = $this->member($goal->team, $data['owner_id'] ?? null);
        $goal->update(['title' => Str::limit(trim($data['title']), 160, ''), 'due_on' => $data['due_on'], 'owner_id' => $owner?->id]);
    }

    /**
     * The library processes linked to the goal become exactly these (published ones only).
     *
     * @param  list<int|string|null>  $templateIds
     */
    public function link(BusinessGoal $goal, User $by, array $templateIds): void
    {
        $ids = ProcessTemplate::published()->whereIn('id', array_map('intval', array_filter($templateIds)))->pluck('id')->all();
        $goal->templates()->sync(collect($ids)->mapWithKeys(fn ($id) => [$id => ['linked_by' => $by->id, 'created_at' => now()]])->all());
    }

    /** A figure for the goal on a day, with an optional note. Only an open goal takes figures. */
    public function record(BusinessGoal $goal, User $by, float|string $value, string $recordedOn, ?string $note): BusinessGoalEntry
    {
        if (! $goal->isOpen()) {
            throw ValidationException::withMessages(['value' => 'This goal is closed. Reopen it to add a figure.']);
        }

        return BusinessGoalEntry::create([
            'goal_id' => $goal->id,
            'value' => $value,
            'recorded_on' => $recordedOn,
            'note' => $note !== null && trim($note) !== '' ? Str::limit(trim($note), 500, '') : null,
            'entered_by' => $by->id,
        ]);
    }

    /** Closes the goal: achieved, or closed without reaching it, as whoever closes it says. The figures stay. */
    public function close(BusinessGoal $goal, User $by, bool $achieved, ?string $note): void
    {
        if (! $goal->isOpen()) {
            return;
        }

        $goal->update([
            'status' => $achieved ? BusinessGoal::ACHIEVED : BusinessGoal::CLOSED,
            'closed_at' => now(),
            'closed_by' => $by->id,
            'closed_note' => $note !== null && trim($note) !== '' ? Str::limit(trim($note), 500, '') : null,
        ]);
        app(Milestones::class)->goalClosed($goal, $by);
    }

    public function reopen(BusinessGoal $goal): void
    {
        if ($goal->isOpen()) {
            return;
        }

        $goal->update(['status' => BusinessGoal::OPEN, 'closed_at' => null, 'closed_by' => null, 'closed_note' => null]);
        app(Milestones::class)->goalReopened($goal);
    }

    /**
     * What InfoDot knows itself about each linked process, for this business (a process the reader may not see is left out): its own copy (if adopted, and whether approved), runs
     * finished since the goal was set and how many of them with every dated step done by its date, and steps late now.
     *
     * @return list<array{template: ProcessTemplate, process: ?BusinessProcess, in_place: bool, gap: ?string, adopted: bool, finished: int, on_time: int, late_steps: int}>
     */
    public function facts(BusinessGoal $goal, User $reader): array
    {
        $templates = $goal->templates;

        if ($templates->isEmpty()) {
            return [];
        }

        $since = $goal->created_at;
        $answers = JourneyAnswer::where('team_id', $goal->team_id)->whereIn('process_template_id', $templates->pluck('id'))->get()->keyBy('process_template_id');
        $processes = BusinessProcess::where('team_id', $goal->team_id)->whereIn('source_template_id', $templates->pluck('id'))
            ->where('status', '!=', BusinessProcess::RETIRED)
            ->with(['runs' => fn ($q) => $q->where('status', '!=', ProcessRun::CANCELLED)->with('steps')])
            ->oldest('id')->get()->unique('source_template_id')->keyBy('source_template_id');

        return $templates->reject(fn (ProcessTemplate $t) => ($p = $processes->get($t->id)) !== null && ! $this->departments->seesAll($reader, $p))->map(function (ProcessTemplate $t) use ($processes, $since, $answers) {
            /** @var BusinessProcess|null $process */
            $process = $processes->get($t->id);
            $answer = $answers->get($t->id);
            $inPlace = $answer?->answer === JourneyAnswer::IN_PLACE;
            $runs = $process === null ? collect() : $process->runs;
            $finished = $runs->filter(fn (ProcessRun $r) => $r->status === ProcessRun::DONE && $r->completed_at !== null && $r->completed_at->gte($since));

            return [
                'template' => $t,
                'process' => $process,
                'in_place' => $inPlace,
                'gap' => $process !== null || $inPlace ? null : JourneyDesk::gap(['state' => 'todo', 'template' => $t, 'answer' => $answer]),
                'adopted' => $process !== null && $process->isApproved(),
                'finished' => $finished->count(),
                'on_time' => $finished->filter(fn (ProcessRun $r) => $r->steps->every(fn (ProcessRunStep $s) => $s->due_on === null || ($s->done_at !== null && $s->done_at->lte($s->due_on->copy()->endOfDay()))))->count(),
                'late_steps' => $runs->where('status', ProcessRun::OPEN)->flatMap(fn (ProcessRun $r) => $r->steps)->filter(fn (ProcessRunStep $s) => $s->isOverdue())->count(),
            ];
        })->values()->all();
    }

    private function mustDiffer(float|string $start, float|string $target): void
    {
        if ((float) $start === (float) $target) {
            throw ValidationException::withMessages(['target_value' => 'The target must differ from the starting figure.']);
        }
    }

    private function member(Team $team, ?int $userId): ?User
    {
        if ($userId === null) {
            return null;
        }

        $member = $this->processes->members($team)->firstWhere('id', $userId);

        if (! $member instanceof User) {
            throw ValidationException::withMessages(['owner_id' => 'Choose someone in the company.']);
        }

        return $member;
    }

    /** @return Collection<int, User> */
    public function members(Team $team): Collection
    {
        return $this->processes->members($team);
    }

    /** Today, for the date a figure is for by default. */
    public static function today(): Carbon
    {
        return Carbon::instance(Rhythm::today());
    }
}
