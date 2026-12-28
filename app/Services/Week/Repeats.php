<?php

namespace App\Services\Week;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Journey\NextSteps;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Services\Processes\StepWork;
use App\Support\Processes\Rhythm;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guided onboarding G4: processes that come round again. The library suggests how often, the business confirms it with a date. When the date
 * comes the next run is offered, once however many dates went by; the owner may let a process start by itself instead. Everything is worked
 * out when a page opens: there is no scheduled job.
 */
class Repeats
{
    /** The most repeating processes one person is offered at a time. */
    private const LIMIT = 20;

    /** @var array<string, array{0: string, 1: string}>|null */
    private static ?array $suggestions = null;

    public function __construct(private ProcessAccess $access, private DepartmentAccess $departments, private ProcessService $processes, private StepWork $work) {}

    /**
     * How often the library says this process usually comes round.
     *
     * @return array{rhythm: string, note: string}|null
     */
    public static function suggestion(BusinessProcess $process): ?array
    {
        return self::usually($process->sourceTemplate->slug ?? '');
    }

    /** @return array{rhythm: string, note: string}|null how often a library process usually comes round */
    public static function usually(string $slug): ?array
    {
        self::$suggestions ??= (array) require database_path('journey/rhythms.php');
        $found = self::$suggestions[$slug] ?? null;

        return $found === null ? null : ['rhythm' => $found[0], 'note' => $found[1]];
    }

    /** Sets how often a process comes round and when it does next, or stops it with no rhythm. */
    public function set(BusinessProcess $process, User $user, ?string $rhythm, ?CarbonInterface $from, bool $starts): void
    {
        DB::transaction(function () use ($process, $user, $rhythm, $from, $starts) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            if ($rhythm === null || $from === null) {
                $process->update(['repeats' => null, 'repeats_from' => null, 'repeats_next_on' => null, 'repeats_start' => false, 'repeats_by' => null]);
                BusinessProcessEvent::record($process, $user, 'repeat_stopped');

                return;
            }

            $first = Rhythm::first($rhythm, $from);
            $process->update(['repeats' => $rhythm, 'repeats_from' => $first, 'repeats_next_on' => $first, 'repeats_start' => $starts, 'repeats_by' => $starts ? $user->id : null]);
            BusinessProcessEvent::record($process, $user, 'repeat_set', ['repeats' => $rhythm, 'next_on' => $first->toDateString(), 'starts' => $starts]);
        });
    }

    /**
     * Starts the run that is due, giving each step to whoever had it last time. Null when somebody else has just started or skipped it.
     *
     * @throws ValidationException when a step must be given to someone first
     */
    public function start(BusinessProcess $process, User $user): ?ProcessRun
    {
        $run = DB::transaction(function () use ($process, $user): ?ProcessRun {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            // A list of the usual week is for whoever is on duty: given to a person, it would tell them again every day.
            // Starting any run moves the date on (ProcessRuns::startRun), so a second press finds nothing due.
            return $process->isDueAgain() ? $this->processes->startRun($process, $user, null, $process->usual === null ? $this->sameAsLast($process) : []) : null;
        });

        if ($run !== null) {
            $this->work->sendSoon($run);
        }

        return $run;
    }

    /** Leaves this one out: the process comes round again on its next date. */
    public function skip(BusinessProcess $process, User $user): ?string
    {
        return DB::transaction(function () use ($process, $user): ?string {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            if (! $process->isDueAgain()) {
                return null;
            }

            $skipped = $process->repeats_next_on;
            $process->moveOn();
            BusinessProcessEvent::record($process, $user, 'repeat_skipped', ['due' => $skipped->toDateString()]);

            return $process->repeats_next_on->format('j F Y');
        });
    }

    /**
     * Starts what the business said may start by itself, in the name of the person who said so. One whose last run is still open, or that
     * needs a person chosen first, is left to be offered instead. A list of the usual week (G7) is about its own day, so a new one takes the
     * place of one that was not finished.
     */
    public function startDue(Team $team): int
    {
        $started = 0;

        foreach ($this->due($team)->where('repeats_start', true)->whereNotNull('repeats_by')->with('team')->limit(self::LIMIT)->get() as $process) {
            $by = User::find($process->repeats_by);

            if ($by === null || ! $this->access->canStartRun($by, $process) || ($process->usual === null && $process->runs()->where('status', ProcessRun::OPEN)->exists())) {
                continue;
            }

            try {
                $before = $process->usual === null ? collect() : $process->runs()->where('status', ProcessRun::OPEN)->get();
                $run = $this->start($process, $by);

                // Only once the new one is there, so a page opened twice at the same time never closes it.
                if ($run !== null) {
                    $before->each(fn (ProcessRun $old) => $this->processes->cancelRun($old, $by));
                    $started++;
                }
            } catch (ValidationException) {
                continue;
            }
        }

        return $started;
    }

    /**
     * What is due again and this person may start, then the next open step of each repeating process already started, for whoever may do it.
     *
     * @return Collection<int, array{kind: string, title: string, why: string, url: string, key: string, facts: array<string, scalar|null>, group: int, repeat?: BusinessProcess}>
     */
    public function lines(Team $team, User $user): Collection
    {
        $due = $this->departments->processes($this->due($team), $user, $team)->with(['runs' => fn ($q) => $q->where('status', '!=', ProcessRun::CANCELLED)->latest('id')])
            ->orderBy('repeats_next_on')->orderBy('id')->limit(self::LIMIT)->get()
            ->filter(fn (BusinessProcess $p) => $this->access->canStartRun($user, $p->setRelation('team', $team)))->toBase()
            ->map(function (BusinessProcess $p) use ($team): array {
                $open = $p->runs->firstWhere('status', ProcessRun::OPEN);
                $last = $p->runs->firstWhere('status', ProcessRun::DONE);
                $on = $p->repeats_next_on;

                return [
                    'kind' => 'repeat', 'title' => $p->name,
                    'why' => 'Comes round '.Rhythm::LABELS[$p->repeats].'. '.($on->isSameDay(Rhythm::today()) ? 'Due today.' : 'Due since '.$on->format('j M').'.')
                        .($open !== null ? ' The one started on '.$open->created_at->format('j M').' is still open.' : ($last?->completed_at !== null ? ' Last finished on '.$last->completed_at->format('j M').'.' : '')),
                    'url' => self::listUrl($team, $p) ?? route('business.processes.show', [$team, $p]),
                    // The date is part of the key, so a choice about one month never hides the next.
                    'key' => 'repeat:'.$p->id.':'.$on->toDateString(), 'facts' => [], 'group' => 3, 'repeat' => $p,
                ];
            });

        $steps = $this->departments->runs(ProcessRun::where('team_id', $team->id)->where('status', ProcessRun::OPEN), $user, $team)
            ->whereHas('process', fn ($q) => $q->whereNotNull('repeats'))->with(['process.team', 'steps'])->oldest('id')->limit(self::LIMIT)->get()->toBase()
            ->map(fn (ProcessRun $run): ?array => $this->nextStep($team, $user, $run))->filter()->values();

        /** @var Collection<int, array{kind: string, title: string, why: string, url: string, key: string, facts: array<string, scalar|null>, group: int, repeat?: BusinessProcess}> $lines */
        $lines = $due->concat($steps);

        return $lines;
    }

    /** @return array{kind: string, title: string, why: string, url: string, key: string, facts: array<string, scalar|null>, group: int}|null */
    private function nextStep(Team $team, User $user, ProcessRun $run): ?array
    {
        $step = $run->steps->whereNull('done_at')->sortBy('position')->first();

        // Somebody else's step is on their own list.
        if ($step === null || ($step->assignee_id !== null && (int) $step->assignee_id !== (int) $user->id) || ! $this->access->canTick($user, $step->setRelation('run', $run))) {
            return null;
        }

        return ['kind' => 'step', 'title' => $step->title, 'why' => 'Next in '.$run->process->name.', which comes round '.Rhythm::LABELS[$run->process->repeats].'.',
            'url' => self::listUrl($team, $run->process) ?? route('business.processes.run', [$team, $run]).'#step-'.$step->position, 'key' => 'step:'.$step->id, 'facts' => NextSteps::facts($step), 'group' => 3];
    }

    /** Where a list of the usual week is ticked off, or null for any other process. */
    public static function listUrl(Team $team, BusinessProcess $process): ?string
    {
        return $process->usual !== null && app(UsualWeekFeature::class)->available() ? route('business.usual', $team).'#list-'.$process->uuid : null;
    }

    /** @return Builder<BusinessProcess> */
    private function due(Team $team): Builder
    {
        return BusinessProcess::query()->where('team_id', $team->id)->where('status', BusinessProcess::APPROVED)->whereNotNull('current_version_id')
            ->whereNotNull('repeats')->whereDate('repeats_next_on', '<=', Rhythm::today()->toDateString());
    }

    /**
     * Who had each step last time, matched by the step's words so a changed version gives nobody the wrong one.
     *
     * @return array<int, int|null>
     */
    private function sameAsLast(BusinessProcess $process): array
    {
        $last = $process->runs()->where('status', '!=', ProcessRun::CANCELLED)->latest('id')->with('steps')->first();

        if ($last === null || $process->currentVersion === null) {
            return [];
        }

        $had = $last->steps->mapWithKeys(fn (ProcessRunStep $s): array => [$s->title => $s->assignee_id]);

        return array_map(fn (array $s): ?int => $had->get($s['title']), $process->currentVersion->stepsForLevel());
    }
}
