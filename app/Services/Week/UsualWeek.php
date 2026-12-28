<?php

namespace App\Services\Week;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\JourneySetting;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneyFacts;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Support\BusinessKinds;
use App\Support\Processes\Rhythm;
use App\Support\TeamRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Guided onboarding G7: the work that usually comes round in this kind of business (database/journey/usual_week.php). A business takes up the
 * lists it wants; each becomes a process of its own, already in use, that comes round and starts by itself on its day. Nothing is taken up
 * for a business, and a list is changed or stopped like any other process.
 *
 * @phpstan-type UsualList array{name: string, rhythm: string, when: string, why: string, lines: list<string>}
 */
class UsualWeek
{
    /** The days a daily list can come round on. */
    public const DAILY = ['daily' => 'Every day', 'six_days' => 'Monday to Saturday', 'weekdays' => 'Monday to Friday'];

    /** @var array<int, string> by ISO weekday */
    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function __construct(private ProcessAccess $access, private ProcessService $processes, private Repeats $repeats, private JourneyFacts $facts, private JourneyDesk $desk) {}

    /** @return array{lists: array<string, UsualList>, groups: array<string, array{works: string, lists: list<string>, kinds: list<string>}>, works: array<string, list<string>>, always: list<string>, library: array<string, array<string, mixed>>} */
    public static function all(): array
    {
        static $all = null;

        return $all ??= require database_path('journey/usual_week.php');
    }

    /**
     * How a business of this kind usually works, a key of HomeStage::WAYS. Null while it has not said what kind it is. Its main kind decides.
     */
    public static function usualWay(Team $team): ?string
    {
        $kind = array_key_first(BusinessKinds::of($team));

        return $kind === null ? null : (array_find(self::all()['groups'], fn (array $g): bool => in_array($kind, $g['kinds'], true))['works'] ?? null);
    }

    /**
     * The lists that fit: by what kind of business it is, else by how it works, and the ones for every business last.
     *
     * @return array{kinds: list<string>, works: ?string, lists: array<string, UsualList>}
     */
    public function fits(Team $team): array
    {
        $all = self::all();
        $kinds = BusinessKinds::of($team);
        $works = JourneySetting::where('team_id', $team->id)->value('works');

        $keys = $kinds !== []
            ? collect(array_keys($kinds))->flatMap(fn (string $kind): array => collect($all['groups'])->first(fn (array $g): bool => in_array($kind, $g['kinds'], true))['lists'] ?? [])
            : collect($all['works'][$works] ?? []);

        return [
            'kinds' => array_column($kinds, 'name'),
            'works' => isset($all['works'][$works]) ? $works : null,
            'lists' => $keys->concat($all['always'])->unique()->mapWithKeys(fn (string $key): array => [$key => $all['lists'][$key]])->all(),
        ];
    }

    /**
     * What the page shows a person: the lists of today, then what else fits, taken up or not.
     *
     * @return array{kinds: list<string>, works: ?string, today: list<array{process: BusinessProcess, run: ProcessRun, done: int, may: array<int, bool>}>, daily: array<string, array{list: UsualList, process: ?BusinessProcess}>, weekly: array<string, array{list: UsualList, process: ?BusinessProcess}>, library: list<array{title: string, rhythm: string, note: string, url: string, process: ?BusinessProcess}>}
     */
    public function for(Team $team, User $user): array
    {
        $taken = $this->taken($team, $user);
        $fits = $this->fits($team);
        $all = self::all()['lists'];
        // A list the business took up before it said something else about itself stays its own.
        $lists = $fits['lists'] + $taken->mapWithKeys(fn (BusinessProcess $p): array => isset($all[$p->usual]) ? [$p->usual => $all[$p->usual]] : [])->all();
        $rows = array_map(fn (array $list, string $key): array => ['list' => $list, 'process' => $taken->get($key)], $lists, array_keys($lists));
        $rows = collect(array_combine(array_keys($lists), $rows));

        return [
            'kinds' => $fits['kinds'], 'works' => $fits['works'],
            'today' => $this->today($taken, $user),
            'daily' => $rows->where('list.rhythm', 'daily')->all(),
            'weekly' => $rows->where('list.rhythm', 'weekly')->all(),
            'library' => $this->access->drafts($user, $team) ? $this->library($team, $user) : [],
        ];
    }

    /**
     * What the homepage says about it: how many lists the business uses and how many are open today.
     *
     * @return array{taken: int, open: int}
     */
    public function summary(Team $team, User $user): array
    {
        $taken = $this->taken($team, $user, false);

        return ['taken' => $taken->count(), 'open' => $taken->filter(fn (BusinessProcess $p): bool => $p->runs->first()?->isOpen() ?? false)->count()];
    }

    /** Makes a list the business's own. Null when it already uses it, so a second press makes no second copy. */
    public function take(Team $team, User $user, string $key, string $days): ?BusinessProcess
    {
        $list = self::all()['lists'][$key];
        [$rhythm, $from] = $list['rhythm'] === 'daily' ? [$days, Rhythm::today()] : ['weekly', self::nextOn((int) $days)];

        return DB::transaction(function () use ($team, $user, $key, $list, $rhythm, $from): ?BusinessProcess {
            Team::whereKey($team->id)->lockForUpdate()->firstOrFail();

            if (BusinessProcess::where('team_id', $team->id)->where('usual', $key)->where('status', '!=', BusinessProcess::RETIRED)->exists()) {
                return null;
            }

            $process = $this->processes->create($team, $user, [
                'name' => $list['name'], 'category' => 'Operations', 'purpose' => $list['why'], 'trigger' => $list['when'],
                // Whoever is on duty ticks a line, so each is open to a member as well.
                'steps' => array_map(fn (string $line): array => ['title' => $line, 'role' => TeamRoles::MEMBER, 'approval' => false], $list['lines']),
            ]);
            $process->update(['usual' => $key]);
            $process = $this->processes->approve(BusinessProcessVersion::draftOf($process) ?? throw new \LogicException('A new process always has a first draft.'), $user);
            $this->repeats->set($process, $user, $rhythm, $from, true);

            return $process->refresh();
        });
    }

    /**
     * Saves a list as the person left it: what is ticked is done, what they took the tick off is open again. A line someone else ticked after
     * this person opened the page is left as it is. False when the list was finished or replaced in the meantime.
     *
     * @param  list<int>  $ticked  positions
     * @param  list<int>  $shown  positions that were ticked when the page was opened
     */
    public function save(ProcessRun $run, User $user, array $ticked, array $shown): bool
    {
        if (! $run->isOpen()) {
            return false;
        }

        $steps = $run->steps()->orderBy('position')->get()->filter(fn (ProcessRunStep $s): bool => $this->access->canTick($user, $s->setRelation('run', $run)));

        // Opened again first, so a line taken off is never overtaken by the last tick that finishes the list.
        $steps->filter(fn (ProcessRunStep $s): bool => $s->isDone() && in_array($s->position, array_diff($shown, $ticked), true))->each(fn (ProcessRunStep $s) => $this->processes->reopen($s, $user));
        $steps->filter(fn (ProcessRunStep $s): bool => ! $s->isDone() && in_array($s->position, array_diff($ticked, $shown), true))->each(fn (ProcessRunStep $s) => $this->processes->tick($s, $user, null));

        return true;
    }

    /** @return Collection<string, BusinessProcess> the lists the business uses and this person may see, by key, each with its last run */
    private function taken(Team $team, User $user, bool $steps = true): Collection
    {
        $taken = BusinessProcess::where('team_id', $team->id)->whereNotNull('usual')->where('status', BusinessProcess::APPROVED)->oldest('id')->get()
            ->filter(fn (BusinessProcess $p): bool => $this->access->canView($user, $p->setRelation('team', $team)))->keyBy('usual');
        $last = ProcessRun::whereIn('id', ProcessRun::selectRaw('max(id)')->whereIn('process_id', $taken->pluck('id'))->where('status', '!=', ProcessRun::CANCELLED)->groupBy('process_id'))
            ->when($steps, fn ($q) => $q->with('steps.doer:id,name'))->get()->keyBy('process_id');

        return $taken->each(fn (BusinessProcess $p) => $p->setRelation('runs', $last->has($p->id) ? collect([$last[$p->id]->setRelation('process', $p)]) : collect()))->toBase();
    }

    /**
     * Lists still open, and those finished today.
     *
     * @param  Collection<string, BusinessProcess>  $taken
     * @return list<array{process: BusinessProcess, run: ProcessRun, done: int, may: array<int, bool>}>
     */
    private function today(Collection $taken, User $user): array
    {
        $zone = (string) config('app.display_timezone', 'Africa/Johannesburg');
        $today = Rhythm::today()->toDateString();

        return $taken->map(fn (BusinessProcess $p): ?ProcessRun => $p->runs->first())->filter()
            ->filter(fn (ProcessRun $r): bool => $r->isOpen() || ($r->status === ProcessRun::DONE && $r->completed_at?->copy()->setTimezone($zone)->toDateString() === $today))
            ->map(fn (ProcessRun $r): array => ['process' => $r->process, 'run' => $r, 'done' => $r->steps->whereNotNull('done_at')->count(),
                'may' => $r->steps->mapWithKeys(fn (ProcessRunStep $s): array => [$s->position => $this->access->canTick($user, $s->setRelation('run', $r))])->all()])
            ->values()->all();
    }

    /**
     * Longer processes of the library that come round too, when what the business said makes them fit.
     *
     * @return list<array{title: string, rhythm: string, note: string, url: string, process: ?BusinessProcess}>
     */
    private function library(Team $team, User $user): array
    {
        $facts = $this->facts->for($team);
        $items = collect($this->desk->levelItems($team, $user))->flatMap(fn (array $l) => $l['items'])->keyBy(fn (array $i): string => $i['template']->slug);
        $out = [];

        foreach (self::all()['library'] as $slug => $when) {
            $item = $items->get($slug);
            $usual = Repeats::usually($slug);

            if ($item === null || $usual === null || $this->facts->holds($when, $facts) !== true || ($item['process'] === null && $item['state'] !== 'todo') || ($item['fit']['label'] ?? null) === 'left_out') {
                continue;
            }

            $process = $item['process'];
            $out[] = ['title' => $item['template']->title, 'rhythm' => $usual['rhythm'], 'note' => $usual['note'], 'process' => $process,
                'url' => $process !== null ? route('business.processes.show', [$team, $process]).'#repeat' : route('business.processes.template', [$team, $item['template']])];
        }

        return $out;
    }

    /** The first such weekday from today on. */
    private static function nextOn(int $weekday): CarbonImmutable
    {
        $today = Rhythm::today();

        return $today->addDays(($weekday - $today->dayOfWeekIso + 7) % 7);
    }
}
