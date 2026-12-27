<?php

namespace App\Services\Journey;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\JourneyAnswer;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Support\BusinessKinds;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Business journey, Phase C2: the journey on the business desk. For each library process of a level it says where the company stands,
 * from its setup answers and from its own processes and runs (one process system: the journey keeps no checklist of its own).
 *
 * An item's state is one of:
 * - not_for_us: the company said it does not apply, or its kind of business does not need it (then there is no answer); left out of progress.
 * - in_place: the company said it already has it (or does it informally); it counts as done.
 * - todo: nothing yet; it can be started from the desk.
 * - draft: the company's own copy is being written or waits for approval.
 * - ready: the company's process is approved but has not been run.
 * - running: a run is open; progress is its steps done (or not needed) out of all.
 * - done: a run of the company's process has finished.
 *
 * Where the journey follows the kind of business, `fit` says whether it must, should or may be done and why (JourneyFit); otherwise null.
 */
class JourneyDesk
{
    public const COUNTED_DONE = ['in_place', 'done'];

    public function __construct(private JourneySetup $setup, private ProcessAccess $access, private ProcessService $processes, private DepartmentAccess $departments, private JourneyFit $fit) {}

    /**
     * Everything the desk shows for one company and person.
     *
     * @return array{current: int, levels: array<int, array{name: string, about: string, stage: string, done: int, counted: int}>, items: list<array<string, mixed>>, next: ?ProcessRunStep, done: int, published: int, counted: int, can_start: bool, fits: bool, kinds: list<string>, earlier: int}
     */
    public function for(Team $team, User $user): array
    {
        $current = $this->setup->currentLevel($team);
        $levels = [];
        $done = 0;
        $counted = 0;
        $published = 0;
        $items = [];
        foreach ($this->levelItems($team, $user) as $n => ['level' => $level, 'items' => $levelItems]) {
            $published += $levelItems->count();
            // Something optional only counts once the business has taken it up.
            $counts = $levelItems->reject(fn (array $i): bool => $i['state'] === 'not_for_us' || self::isOffer($i));
            $levelCounted = $counts->count();
            $levelDone = $counts->whereIn('state', self::COUNTED_DONE)->count();
            $levels[$n] = [...$level, 'done' => $levelDone, 'counted' => $levelCounted];
            $done += $levelDone;
            $counted += $levelCounted;

            if ($n === $current) {
                $items = $levelItems->all();
            }
        }

        return [
            'current' => $current,
            'levels' => $levels,
            'items' => $items,
            'next' => $this->nextStep($items, $user),
            'done' => $done,
            'published' => $published,
            'counted' => $counted,
            'can_start' => $this->access->drafts($user, $team),
            'fits' => $this->fit->on(),
            'kinds' => $this->fit->on() ? array_column(BusinessKinds::of($team), 'name') : [],
            'earlier' => $this->setup->earlier($team)->count(),
        ];
    }

    /**
     * Every level shown to this company with where it stands on each published process of the level (W2's progress page reads all of them;
     * the desk shows the current one). For a reader, a process of theirs to see only: one kept in a private department is left out.
     *
     * @return array<int, array{level: array{name: string, about: string, stage: string}, items: Collection<int, array<string, mixed>>}>
     */
    public function levelItems(Team $team, ?User $reader = null): array
    {
        $processes = $this->processes($team);
        $answers = $this->setup->answers($team);
        $out = [];

        $all = $this->setup->byLevel($team);
        $fits = $this->fit->on() ? $this->fit->labels($team, collect($all)->flatten(1)) : [];
        $order = array_flip(array_keys(JourneyFit::LABELS));

        foreach ($this->setup->levels($team) as $n => $level) {
            $out[$n] = ['level' => $level, 'items' => $all[$n]
                ->reject(fn (ProcessTemplate $t) => $reader !== null && ($p = $processes->get($t->id)) !== null && ! $this->departments->seesAll($reader, $p->setRelation('team', $team)))->values()
                ->map(fn (ProcessTemplate $t) => $this->item($t, $answers->get($t->id), $processes->get($t->id), $fits[$t->id] ?? null))
                ->sortBy(fn (array $i): int => $i['fit'] === null ? 0 : $order[$i['fit']['label']])->values()];
        }

        return $out;
    }

    /**
     * Starts a library process from the desk. An owner or administrator's copy is approved at once as version 1 and a run starts; a
     * manager's copy is sent to the owner for approval. A company that already has a process from this template is sent to it instead.
     *
     * @return array{process: BusinessProcess, run: ?ProcessRun, status: string}
     */
    public function start(Team $team, User $user, ProcessTemplate $template, ?string $level): array
    {
        $existing = $this->processes($team)->get($template->id);

        if ($existing !== null) {
            if (! $this->access->canView($user, $existing->setRelation('team', $team))) {
                throw ValidationException::withMessages(['process' => 'Your business already has this process and keeps it to one department. Ask the owner or an administrator.']);
            }

            return ['process' => $existing, 'run' => null, 'status' => 'You already have this process.'];
        }

        $process = $this->processes->createFromTemplate($team, $user, $template, $level);
        $draft = BusinessProcessVersion::draftOf($process) ?? throw new \LogicException('A new process always has a first draft.');

        if (! $this->access->approves($user, $team)) {
            $this->processes->submit($draft, $user);

            return ['process' => $process, 'run' => null, 'status' => 'Your copy is saved and sent to the owner for approval. You can change it until it is approved.'];
        }

        $process = $this->processes->approve($draft, $user);

        try {
            $run = $this->processes->startRun($process, $user, null, []);
        } catch (ValidationException) {
            // A step that must be given to one person (onboarding, for example): the run is started from the process page.
            return ['process' => $process, 'run' => null, 'status' => 'The process is approved. Start it from here and choose who does each step.'];
        }

        return ['process' => $process, 'run' => $run, 'status' => 'Started. Work through the steps here or on the desk.'];
    }

    /**
     * Of these templates, the ones with nothing yet: no process of the company's own, no answer that it is in place or not for them, and not
     * a level the company does not see or a process for another kind of business. The order is kept.
     *
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return Collection<int, ProcessTemplate>
     */
    public function stillToDo(Team $team, Collection $templates): Collection
    {
        $processes = $this->processes($team);
        $answers = $this->setup->answers($team);
        $levels = $this->setup->levels($team);

        $templates = $this->setup->suited($team, $templates);
        $fits = $this->fit->on() ? $this->fit->labels($team, $templates) : [];

        return $templates->filter(fn (ProcessTemplate $t): bool => ($t->journey_level === null || isset($levels[$t->journey_level]))
            && $this->item($t, $answers->get($t->id), $processes->get($t->id), $fits[$t->id] ?? null)['state'] === 'todo')->values();
    }

    /** @return Collection<int, BusinessProcess> the company's processes copied from library templates, by template id (not retired) */
    private function processes(Team $team): Collection
    {
        return BusinessProcess::where('team_id', $team->id)->whereNotNull('source_template_id')->where('status', '!=', BusinessProcess::RETIRED)
            ->with(['draft:id,process_id,submitted_at', 'runs' => fn ($q) => $q->where('status', '!=', ProcessRun::CANCELLED)->latest('id')->with('steps')])
            ->oldest('id')->get()->unique('source_template_id')->keyBy('source_template_id');
    }

    /**
     * An optional process nobody has taken up: it is offered, and never counts as something still to do.
     *
     * @param  array<string, mixed>  $item
     */
    public static function isOffer(array $item): bool
    {
        return $item['state'] === 'todo' && ($item['fit']['label'] ?? null) === JourneyFit::OPTIONAL;
    }

    /**
     * The next process to start: the first one still to do that is not merely on offer.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return array<string, mixed>|null
     */
    public static function nextToStart(Collection $items): ?array
    {
        return $items->first(fn (array $item): bool => $item['state'] === 'todo' && ! self::isOffer($item));
    }

    /**
     * @param  array{label: string, reason: string, source: ?string, before: ?string}|null  $fit
     * @return array<string, mixed>
     */
    private function item(ProcessTemplate $template, ?JourneyAnswer $answer, ?BusinessProcess $process, ?array $fit = null): array
    {
        $fit = $fit === null ? null : JourneyFit::unless($process !== null || $answer !== null, $fit);

        $item = ['fit' => $fit, 'template' => $template, 'answer' => $answer, 'process' => $process, 'run' => null, 'steps_done' => 0, 'steps_total' => 0];
        $runs = $process === null ? collect() : $process->runs;
        $open = $runs->firstWhere('status', ProcessRun::OPEN);

        $item['state'] = match (true) {
            $runs->contains('status', ProcessRun::DONE) => 'done',
            $open !== null => 'running',
            $process !== null && $process->isApproved() => 'ready',
            $process !== null => 'draft',
            $answer?->answer === JourneyAnswer::NOT_FOR_US, ($fit['label'] ?? null) === JourneyFit::LEFT_OUT => 'not_for_us',
            in_array($answer?->answer, [JourneyAnswer::IN_PLACE, JourneyAnswer::INFORMAL], true) => 'in_place',
            default => 'todo',
        };

        if ($open !== null) {
            $item['run'] = $open;
            $item['steps_total'] = $open->steps->count();
            $item['steps_done'] = $open->steps->whereNotNull('done_at')->count();
        }

        return $item;
    }

    /**
     * The one step the desk puts first: in the current level's open runs, the first step not done, preferring one given to this person and
     * then one nobody holds.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function nextStep(array $items, User $user): ?ProcessRunStep
    {
        $open = collect($items)->where('state', 'running')->flatMap(function (array $item) {
            return $item['run']->steps->whereNull('done_at')->sortBy('position')->map(fn (ProcessRunStep $s) => $s->setRelation('run', $item['run']->setRelation('process', $item['process'])));
        });

        return $open->firstWhere('assignee_id', $user->id) ?? $open->firstWhere('assignee_id', null) ?? $open->first();
    }
}
