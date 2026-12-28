<?php

namespace App\Services\Week;

use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Models\WeekReview;
use App\Services\Departments\DepartmentAccess;
use App\Services\Journey\WorkList;
use App\Services\Processes\ProcessAccess;
use App\Services\Workspace\PlatformActivityFeed;
use App\Support\Processes\Rhythm;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Guided onboarding G4: the short review on a person's first visit of a new week, until they close it: what was finished last week, what is
 * still open, late or blocked, what is coming up and at most two things worth starting. Only what this person may see, worked out when the
 * page opens. After a month away it is still one review, of last week.
 */
class WeeklyReview
{
    public const LIMIT = 5;

    public const SUGGESTIONS = 2;

    /** The figures that say work was finished, by platform, and what the finished work is called. Others say what is open or waiting. */
    private const FINISHED_ON = ['tasks' => ['Done this week', 'task'], 'projects' => ['Done this week', 'project task']];

    public function __construct(private ProcessAccess $access, private DepartmentAccess $departments, private PlatformActivityFeed $platforms) {}

    /**
     * @param  Collection<int, covariant array<string, mixed>>  $lines  the person's list of work, so nothing it already shows first is suggested again
     * @return array{from: CarbonImmutable, to: CarbonImmutable, finished: list<array{title: string, url: string}>, finished_total: int, steps: int, elsewhere: list<string>, open: list<array{title: string, url: string, note: string, late: bool}>, open_total: int, coming: list<array{title: string, url: string, note: string}>, suggested: list<array{title: string, url: string}>}|null
     */
    public function for(Team $team, User $user, Collection $lines): ?array
    {
        $monday = Rhythm::monday();

        if (self::startOf($monday)->lte($team->created_at) || WeekReview::where('team_id', $team->id)->where('user_id', $user->id)->whereDate('week_of', '>=', $monday->toDateString())->exists()) {
            return null;
        }

        $last = [self::startOf($monday->subWeek()), self::startOf($monday)->subSecond()];
        $done = $this->mine($this->departments->runs(ProcessRun::where('team_id', $team->id)->where('status', ProcessRun::DONE)->whereBetween('completed_at', $last), $user, $team), $user, $team)
            ->with('process')->latest('completed_at')->get()
            // A list of the usual week is finished most days: one line, with how often.
            ->groupBy(fn (ProcessRun $r): string => $r->process->usual === null ? 'run:'.$r->id : 'list:'.$r->process_id);
        $steps = ProcessRunStep::where('done_by', $user->id)->whereBetween('done_at', $last)->whereHas('run', fn ($q) => $q->where('team_id', $team->id))->count();
        $open = $this->open($team, $user, self::startOf($monday));
        $coming = $this->coming($team, $user, $monday);

        $elsewhere = $this->elsewhere($team, $user);

        if ($done->isEmpty() && $steps === 0 && $elsewhere === [] && $open->isEmpty() && $coming->isEmpty()) {
            return null;
        }

        return [
            'from' => $monday->subWeek(), 'to' => $monday->subDay(),
            'finished' => $done->take(self::LIMIT)->map(fn (Collection $runs): array => ['title' => self::name($runs->first()).($runs->count() > 1 ? ', '.$runs->count().' times' : ''), 'url' => route('business.processes.run', [$team, $runs->first()])])->values()->all(),
            'finished_total' => $done->count(),
            'steps' => $steps,
            'elsewhere' => $elsewhere,
            'open' => $open->take(self::LIMIT)->values()->all(),
            'open_total' => $open->count(),
            'coming' => $coming->take(self::LIMIT)->values()->all(),
            'suggested' => $lines->skip(WorkList::SHOWN)->whereIn('kind', ['follows', 'journey'])->take(self::SUGGESTIONS)->map(fn (array $l): array => ['title' => $l['template']->title, 'url' => $l['url']])->values()->all(),
        ];
    }

    /**
     * Guided onboarding G8: what the business finished on its Dot platforms last week, from the totals they report. Only for a platform this
     * person may use, and only a total: a platform never says who finished what.
     *
     * @return list<string>
     */
    private function elsewhere(Team $team, User $user): array
    {
        $lines = [];

        foreach ($this->platforms->figuresFor($team, $user, $this->access->approves($user, $team)) as $key => $feed) {
            [$label, $noun] = self::FINISHED_ON[$key] ?? [null, null];
            $count = $label === null ? 0 : (int) (collect($feed['figures'])->firstWhere('label', $label)['last_week'] ?? 0);

            if ($count > 0) {
                $lines[] = $count.' '.Str::plural((string) $noun, $count).' in '.$feed['name'];
            }
        }

        return $lines;
    }

    public function close(Team $team, User $user): void
    {
        WeekReview::updateOrCreate(['team_id' => $team->id, 'user_id' => $user->id], ['week_of' => Rhythm::monday()]);
    }

    /**
     * Runs begun before this week and not finished: the late and held up ones first, each run once.
     *
     * @return Collection<int, array{title: string, url: string, note: string, late: bool}>
     */
    private function open(Team $team, User $user, CarbonImmutable $before): Collection
    {
        return $this->mine($this->departments->runs(ProcessRun::where('team_id', $team->id)->where('status', ProcessRun::OPEN)->where('created_at', '<', $before)
            // The next list takes its place, so an old one is not left over work.
            ->whereHas('process', fn ($q) => $q->whereNull('usual')), $user, $team), $user, $team)
            ->with(['process', 'steps'])->latest('id')->get()->toBase()->map(function (ProcessRun $run) use ($team): array {
                $late = $run->steps->filter(fn (ProcessRunStep $s) => $s->isOverdue())->count();
                $held = $run->steps->filter(fn (ProcessRunStep $s) => $s->isHeld())->groupBy('hold')->map->count();

                return ['title' => self::name($run), 'url' => route('business.processes.run', [$team, $run]),
                    'note' => implode(', ', array_filter([
                        $run->steps->whereNotNull('done_at')->count().' of '.$run->steps->count().' '.Str::plural('step', $run->steps->count()).' done',
                        $late > 0 ? $late.' late' : null,
                        $held->has(ProcessRunStep::BLOCKED) ? $held[ProcessRunStep::BLOCKED].' blocked' : null,
                        $held->has(ProcessRunStep::WAITING) ? $held[ProcessRunStep::WAITING].' waiting' : null,
                    ])), 'late' => $late > 0 || $held->isNotEmpty()];
            })->sortByDesc('late')->values();
    }

    /**
     * Steps due from today to Sunday that are this person's, or nobody's yet for those who hand them out, and processes that come round.
     *
     * @return Collection<int, array{title: string, url: string, note: string}>
     */
    private function coming(Team $team, User $user, CarbonImmutable $monday): Collection
    {
        $days = [Rhythm::today()->toDateString(), $monday->addDays(6)->toDateString()];
        $manages = $this->access->drafts($user, $team);

        $steps = $this->departments->steps(ProcessRunStep::whereNull('done_at'), $user, $team)->whereDate('due_on', '>=', $days[0])->whereDate('due_on', '<=', $days[1])
            ->where(fn ($q) => $q->where('assignee_id', $user->id)->when($manages, fn ($q) => $q->orWhereNull('assignee_id')))
            ->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))->with('run.process')->orderBy('due_on')->limit(self::LIMIT)->get()->toBase()
            ->map(fn (ProcessRunStep $s): array => ['on' => $s->due_on->toDateString(), 'title' => $s->title, 'url' => route('business.processes.run', [$team, $s->run]).'#step-'.$s->position, 'note' => 'Due '.$s->due_on->format('l j M')]);

        $repeats = $this->departments->processes(BusinessProcess::where('team_id', $team->id)->where('status', BusinessProcess::APPROVED)->whereNotNull('repeats')
            ->where(fn ($q) => $q->whereNull('usual')->orWhereNotIn('repeats', Rhythm::DAYS)), $user, $team)
            ->whereDate('repeats_next_on', '>=', $days[0])->whereDate('repeats_next_on', '<=', $days[1])->orderBy('repeats_next_on')->limit(self::LIMIT)->get()->toBase()
            ->filter(fn (BusinessProcess $p) => $this->access->canStartRun($user, $p->setRelation('team', $team)))
            ->map(fn (BusinessProcess $p): array => ['on' => $p->repeats_next_on->toDateString(), 'title' => $p->name, 'url' => route('business.processes.show', [$team, $p]), 'note' => 'Comes round '.$p->repeats_next_on->format('l j M')]);

        return $steps->concat($repeats)->sortBy('on')->map(fn (array $c): array => ['title' => $c['title'], 'url' => $c['url'], 'note' => $c['note']])->values();
    }

    /**
     * A person who runs processes reviews the business's; anyone else only the runs they started or have a step in.
     *
     * @param  Builder<ProcessRun>  $query
     * @return Builder<ProcessRun>
     */
    private function mine(Builder $query, User $user, Team $team): Builder
    {
        return $this->access->drafts($user, $team) ? $query
            : $query->where(fn ($q) => $q->where('started_by', $user->id)->orWhereHas('steps', fn ($s) => $s->where('assignee_id', $user->id)->orWhere('done_by', $user->id)));
    }

    private static function name(ProcessRun $run): string
    {
        return $run->process->name.($run->label !== null ? ': '.$run->label : '');
    }

    /** The moment a day starts in South Africa. */
    private static function startOf(CarbonImmutable $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day->toDateString(), (string) config('app.display_timezone', 'Africa/Johannesburg'))->utc();
    }
}
