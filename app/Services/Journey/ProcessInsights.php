<?php

namespace App\Services\Journey;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Support\SentenceStart;
use Illuminate\Support\Collection;

/**
 * Business journey, Phase F: how a business's processes actually run, worked out only from the runs, steps and holds it has recorded.
 * Nothing is estimated: a process with fewer than MIN_RUNS finished runs says so and shows nothing else, every figure is counted from the
 * most recent finished runs (at most WINDOW of them), and every suggestion names the runs behind it.
 *
 * A step is late when it was done after the end of its due day; a run is on time when every dated step in it was done by its due day; a
 * step is held up when someone said it was waiting for information or blocked (the event log, since finishing a step clears its hold).
 */
class ProcessInsights
{
    public function __construct(private DepartmentAccess $departments) {}

    /** Below this many finished runs a process shows no figures. */
    public const MIN_RUNS = 3;

    /** The most recent finished runs counted. */
    public const WINDOW = 20;

    /** A pattern must show in at least this many runs before it becomes a suggestion. */
    private const MIN_TIMES = 2;

    /**
     * @return list<array{process: BusinessProcess, finished: int, enough: bool, counted: int, median_days: ?float, planned_days: ?float, on_time: int, cancelled: int, open: int, late_now: int, steps: list<array{position: int, title: string, late: int, held: int, set_aside: int, reasons: list<string>}>, suggestions: list<array{text: string, runs: list<ProcessRun>}>}>
     */
    public function for(Team $team, User $user): array
    {
        $processes = $this->departments->processes(BusinessProcess::where('team_id', $team->id), $user, $team)->whereNotNull('current_version_id')
            ->where('status', '!=', BusinessProcess::RETIRED)
            // A list of the usual week is replaced by the next one, finished or not: counted here it would read as work given up.
            ->whereNull('usual')->orderBy('name')->get();

        return $processes->map(fn (BusinessProcess $p) => $this->process($p))
            ->sortByDesc(fn (array $i) => [$i['enough'] ? 1 : 0, count($i['suggestions']), $i['finished']])
            ->values()->all();
    }

    /**
     * @return array{process: BusinessProcess, finished: int, enough: bool, counted: int, median_days: ?float, planned_days: ?float, on_time: int, cancelled: int, open: int, late_now: int, steps: list<array{position: int, title: string, late: int, held: int, set_aside: int, reasons: list<string>}>, suggestions: list<array{text: string, runs: list<ProcessRun>}>}
     */
    public function process(BusinessProcess $process): array
    {
        $finishedCount = ProcessRun::where('process_id', $process->id)->where('status', ProcessRun::DONE)->whereNotNull('completed_at')->count();
        $open = ProcessRun::where('process_id', $process->id)->where('status', ProcessRun::OPEN)->with('steps')->get();
        $base = [
            'process' => $process, 'finished' => $finishedCount, 'enough' => $finishedCount >= self::MIN_RUNS, 'counted' => 0,
            'median_days' => null, 'planned_days' => null, 'on_time' => 0, 'cancelled' => 0, 'open' => $open->count(),
            'late_now' => $open->flatMap(fn (ProcessRun $r) => $r->steps)->filter(fn (ProcessRunStep $s) => $s->isOverdue())->count(),
            'steps' => [], 'suggestions' => [],
        ];

        if (! $base['enough']) {
            return $base;
        }

        /** @var Collection<int, ProcessRun> $runs */
        $runs = ProcessRun::where('process_id', $process->id)->where('status', ProcessRun::DONE)->whereNotNull('completed_at')
            ->latest('completed_at')->latest('id')->limit(self::WINDOW)->with('steps')->get();
        $since = $runs->min('created_at');
        $holds = BusinessProcessEvent::whereIn('run_id', $runs->pluck('id'))->whereIn('action', ['step_waiting', 'step_blocked'])->latest('id')->get();

        $durations = $runs->map(fn (ProcessRun $r) => $this->days($r->created_at, $r->completed_at))->all();
        $planned = $this->plannedDays($runs);

        $steps = $this->tally($runs, $holds);

        $counted = $runs->count();
        $median = $this->median($durations);
        $plannedMedian = $this->median($planned);
        $suggestions = $this->stepSuggestions($steps, $counted);

        if ($median !== null && $plannedMedian !== null && $median >= $plannedMedian * 1.5 && $median - $plannedMedian >= 2) {
            $suggestions[] = ['text' => 'A run usually takes '.$this->dayWords($median).' against '.$this->dayWords($plannedMedian).' planned in its step dates. Either the dates are too tight or the work waits between steps.', 'runs' => $runs->take(5)->values()->all()];
        }

        return array_merge($base, [
            'counted' => $counted,
            'median_days' => $median,
            'planned_days' => $plannedMedian,
            'on_time' => $runs->filter(fn (ProcessRun $r) => $r->steps->every(fn (ProcessRunStep $s) => $s->isNotApplicable() || ! $this->late($s)))->count(),
            'cancelled' => ProcessRun::where('process_id', $process->id)->where('status', ProcessRun::CANCELLED)->where('created_at', '>=', $since)->count(),
            'steps' => array_values(array_map(fn (array $s) => array_intersect_key($s, array_flip(['position', 'title', 'late', 'held', 'set_aside', 'reasons'])), $steps)),
            'suggestions' => array_map(fn (array $s) => ['text' => $s['text'], 'runs' => array_slice($s['runs'], 0, 5)], $suggestions),
        ]);
    }

    /**
     * Each run's planned length, from its start to the end of its last step's due day; runs with no due dates are left out.
     *
     * @param  Collection<int, ProcessRun>  $runs
     * @return list<float>
     */
    private function plannedDays(Collection $runs): array
    {
        return $runs->map(function (ProcessRun $r) {
            $last = $r->steps->max('due_on');

            return $last === null ? null : $this->days($r->created_at->copy()->startOfDay(), $last->copy()->endOfDay());
        })->filter(fn ($d) => $d !== null)->values()->all();
    }

    /**
     * Per step position, across the counted runs: how often it was late, set aside or held up, the runs each time, and up to
     * two reasons given for holding it, newest first. Sorted by position.
     *
     * @param  Collection<int, ProcessRun>  $runs
     * @param  Collection<int, BusinessProcessEvent>  $holds
     * @return array<int, array<string, mixed>>
     */
    private function tally(Collection $runs, Collection $holds): array
    {
        $steps = [];
        foreach ($runs as $run) {
            foreach ($run->steps as $s) {
                $steps[$s->position] ??= ['position' => $s->position, 'title' => $s->title, 'late' => 0, 'held' => 0, 'set_aside' => 0, 'reasons' => [], 'late_runs' => [], 'held_runs' => [], 'aside_runs' => []];
                if ($s->isNotApplicable()) {
                    $steps[$s->position]['set_aside']++;
                    $steps[$s->position]['aside_runs'][$run->id] = $run;
                } elseif ($this->late($s)) {
                    $steps[$s->position]['late']++;
                    $steps[$s->position]['late_runs'][$run->id] = $run;
                }
            }
        }
        foreach ($holds as $event) {
            $position = (int) ($event->detail['step'] ?? 0);
            if (! isset($steps[$position])) {
                continue;
            }
            $run = $runs->firstWhere('id', $event->run_id);
            $steps[$position]['held_runs'][$event->run_id] = $run;
            $steps[$position]['held'] = count($steps[$position]['held_runs']);
            $reason = trim((string) ($event->detail['reason'] ?? ''));
            if ($reason !== '' && count($steps[$position]['reasons']) < 2 && ! in_array($reason, $steps[$position]['reasons'], true)) {
                $steps[$position]['reasons'][] = $reason;
            }
        }
        ksort($steps);

        return $steps;
    }

    /**
     * The suggestions for single steps, in step order: late, then held up, then set aside.
     *
     * @param  array<int, array<string, mixed>>  $steps
     * @return list<array{text: string, runs: list<mixed>}>
     */
    private function stepSuggestions(array $steps, int $counted): array
    {
        $suggestions = [];

        foreach ($steps as $s) {
            $name = 'Step '.$s['position'].', '.SentenceStart::lower($s['title']);
            if ($s['late'] >= self::MIN_TIMES && $counted <= $s['late'] * 2) {
                $suggestions[] = ['text' => "{$name}, was late in {$s['late']} of the last {$counted} runs. Check who it is given to, or give it more days.", 'runs' => array_values($s['late_runs'])];
            }
            if ($s['held'] >= self::MIN_TIMES) {
                $why = $s['reasons'] === [] ? '' : ' Reasons given: '.implode('; ', array_map(fn ($r) => '“'.$r.'”', $s['reasons'])).'.';
                $suggestions[] = ['text' => "{$name}, was held up as waiting or blocked in {$s['held']} of the last {$counted} runs.{$why} Check what it needs before it starts.", 'runs' => array_values(array_filter($s['held_runs']))];
            }
            if ($s['set_aside'] >= self::MIN_TIMES && $counted <= $s['set_aside'] * 2) {
                $suggestions[] = ['text' => "{$name}, was set aside as not needed in {$s['set_aside']} of the last {$counted} runs. If it is rarely needed, a new version could leave it out or make it optional.", 'runs' => array_values($s['aside_runs'])];
            }
        }

        return $suggestions;
    }

    /** Done after the end of its due day. A step with no due day is never late. */
    private function late(ProcessRunStep $step): bool
    {
        return $step->due_on !== null && $step->done_at !== null && $step->done_at->gt($step->due_on->copy()->endOfDay());
    }

    private function days(\DateTimeInterface $from, \DateTimeInterface $to): float
    {
        return max(0, ($to->getTimestamp() - $from->getTimestamp()) / 86400);
    }

    /** @param  list<float>  $values */
    private function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return round($n % 2 === 1 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2, 1);
    }

    /** Days for a sentence: under a day says so, whole days otherwise. */
    public function dayWords(?float $days): string
    {
        if ($days === null) {
            return 'no dates';
        }
        if ($days < 1) {
            return 'less than a day';
        }
        $n = (int) round($days);

        return $n.' '.($n === 1 ? 'day' : 'days');
    }
}
