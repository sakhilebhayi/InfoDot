<?php

namespace App\Services\Workspace;

use App\Models\Booking;
use App\Models\BookingProvider;
use App\Models\BookingSetting;
use App\Models\BusinessProcess;
use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDesk;
use App\Services\Processes\ProcessAccess;
use App\Services\Week\WeekFeature;
use App\Support\Processes\Rhythm;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Guided onboarding G6: what the homepage's panels show, from InfoDot's own records only: appointments, steps of processes with a date or a
 * person, customers to follow up, and who is on leave when Dot.HR reports it. A task on another platform belongs to the person it was given
 * to, so it is never counted against somebody here. Times are in the business's own time zone.
 *
 * @phpstan-type Entry array{at: CarbonImmutable, timed: bool, title: string, why: string, url: string, late: bool}
 */
class HomePanels
{
    /**
     * The way to a first paid job, each step the library process that does it.
     *
     * @var array<string, array{name: string, about: string}>
     */
    public const FIRST_JOB = [
        'defining-what-you-sell-and-to-whom' => ['name' => 'What you sell', 'about' => 'What you offer, said so a customer understands it'],
        'setting-prices-that-cover-your-costs' => ['name' => 'Your price', 'about' => 'The least you can charge and still earn'],
        'writing-and-sending-a-quote' => ['name' => 'Your quote', 'about' => 'The work, the price and the date in writing'],
        'finding-your-first-customers' => ['name' => 'Your first customer', 'about' => 'Who to ask first, and what to say'],
        'invoicing-and-following-up' => ['name' => 'Your first payment', 'about' => 'The invoice, and what to do when it is late'],
    ];

    /** The library process for a shop's daily list. */
    public const DAILY = 'opening-and-closing-the-business-each-day';

    /** Entries shown for one day, one week or one person before the rest are only counted. */
    public const SHOWN = 4;

    public function __construct(private Workspace $workspace, private ProcessAccess $access, private JourneyDesk $desk) {}

    public function now(Team $team): CarbonImmutable
    {
        return CarbonImmutable::now(BookingSetting::forTeam($team)->zone());
    }

    /**
     * Where the business is on the way to its first paid job. A step is done when the business said it has it or finished a run of it.
     *
     * @return list<array{name: string, about: string, state: string, url: string, title: string}>
     */
    public function path(Team $team, User $user): array
    {
        $items = $this->items($team, $user);
        $path = [];
        $here = false;

        foreach (self::FIRST_JOB as $slug => $step) {
            $item = $items->get($slug);
            if ($item === null || $item['state'] === 'not_for_us') {
                continue;
            }

            $done = in_array($item['state'], JourneyDesk::COUNTED_DONE, true);
            $path[] = [...$step, 'title' => $item['template']->title, 'state' => $done ? 'done' : ($here ? 'later' : 'now'), 'url' => match (true) {
                $item['run'] !== null => route('business.processes.run', [$team, $item['run']]),
                $item['process'] !== null => route('business.processes.show', [$team, $item['process']]),
                default => route('business.processes.template', [$team, $item['template']]),
            }];
            $here = $here || ! $done;
        }

        return $path;
    }

    /** The library's daily opening and closing list, while the business has not taken it up. */
    public function dailyList(Team $team, User $user): ?string
    {
        $item = $this->items($team, $user)->get(self::DAILY);

        return $item !== null && $item['state'] === 'todo' ? route('business.processes.template', [$team, $item['template']]) : null;
    }

    /** Whether the business has never said what it already has in place, so its journey can only start at the beginning. */
    public function unasked(Team $team): bool
    {
        return JourneySetting::where('team_id', $team->id)->value('chosen_level') === null && JourneyAnswer::where('team_id', $team->id)->doesntExist();
    }

    /**
     * Today and the six days after it. What is late leads the page instead, so nothing is lost by not looking back.
     *
     * @return list<array{date: CarbonImmutable, today: bool, entries: Collection<int, Entry>}>
     */
    public function week(Team $team, User $user): array
    {
        $today = $this->now($team)->startOfDay();
        $entries = $this->entries($team, $user, $today, $today->addDays(6)->endOfDay());

        return array_map(function (int $i) use ($today, $entries): array {
            $day = $today->addDays($i);

            return ['date' => $day, 'today' => $i === 0, 'entries' => $entries->filter(fn (array $e): bool => $e['at']->isSameDay($day))->values()];
        }, range(0, 6));
    }

    /**
     * This week and the three after it.
     *
     * @return list<array{from: CarbonImmutable, to: CarbonImmutable, entries: Collection<int, Entry>}>
     */
    public function weeks(Team $team, User $user): array
    {
        $now = $this->now($team);
        $monday = $now->startOfWeek(Carbon::MONDAY);
        $entries = $this->entries($team, $user, $now->startOfDay(), $monday->addDays(27)->endOfDay());

        return array_map(function (int $i) use ($monday, $entries): array {
            $from = $monday->addWeeks($i);
            $to = $from->addDays(6)->endOfDay();

            return ['from' => $from, 'to' => $to, 'entries' => $entries->filter(fn (array $e): bool => $e['at']->betweenIncluded($from, $to))->values()];
        }, range(0, 3));
    }

    /**
     * Who in the business has what: the steps given to each person, their appointments today, and leave. Steps nobody holds are counted apart.
     *
     * @param  list<array{user: User, role: string, online: bool, seen: ?Carbon, away: ?Carbon}>  $staff  Yard::people()
     * @return array{people: list<array{user: User, away: ?Carbon, open: int, late: int, next: list<array{title: string, why: string, url: string, late: bool}>, today: int}>, nobody: list<array{title: string, why: string, url: string, late: bool}>, nobody_total: int}
     */
    public function people(Team $team, User $viewer, array $staff): array
    {
        $now = $this->now($team);
        $steps = $this->steps($team, $viewer)->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->limit(500)->get()
            ->filter(fn (ProcessRunStep $s): bool => $this->access->canViewRun($viewer, $s->run))->toBase();
        // A step waits for the ones before it, so only the first open step of a run counts as one nobody has taken.
        $open = $steps->sortBy('position')->unique('run_id')->whereNull('assignee_id')->sortBy(fn (ProcessRunStep $s): string => $s->due_on?->toDateString() ?? '9999')->values();
        $given = $steps->whereNotNull('assignee_id')->groupBy('assignee_id');
        $today = $this->workspace->bookingsFor($team, $viewer)->whereBetween('starts_at', $this->between($now->startOfDay(), $now->endOfDay()))->get();
        $of = BookingProvider::where('team_id', $team->id)->pluck('user_id', 'id');
        $line = fn (ProcessRunStep $s): array => ['title' => (string) $s->title, 'why' => $this->due($s, $now).$s->run->process->name, 'url' => $this->stepUrl($team, $s), 'late' => $this->late($s, $now)];

        $people = array_map(function (array $p) use ($given, $today, $of, $line, $now): array {
            $theirs = $given->get($p['user']->id, collect());

            return [
                'user' => $p['user'], 'away' => $p['away'], 'open' => $theirs->count(),
                'late' => $theirs->filter(fn (ProcessRunStep $s): bool => $this->late($s, $now))->count(),
                'next' => $theirs->take(2)->map($line)->values()->all(),
                'today' => $today->filter(fn (Booking $b): bool => ($of[$b->booking_provider_id] ?? null) === $p['user']->id)->count(),
            ];
        }, $staff);

        // Whoever has something late, or is away with work open, is read first.
        usort($people, fn (array $a, array $b): int => [$b['late'], $b['away'] !== null && $b['open'] > 0, $b['today'] + $b['open']] <=> [$a['late'], $a['away'] !== null && $a['open'] > 0, $a['today'] + $a['open']]);

        return ['people' => $people, 'nobody' => $open->take(self::SHOWN)->map($line)->all(), 'nobody_total' => $open->count()];
    }

    /**
     * Everything with a date in a stretch of time, in order. Somebody who manages the business sees all of it, others their own.
     *
     * @return Collection<int, Entry>
     */
    private function entries(Team $team, User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $now = $this->now($team);
        $day = fn (Carbon $date): CarbonImmutable => CarbonImmutable::parse($date->toDateString(), $now->getTimezone());

        $bookings = $this->workspace->bookingsFor($team, $user)->whereBetween('starts_at', $this->between($from, $to))->orderBy('starts_at')->limit(200)->get()->toBase()
            ->map(fn (Booking $b): array => [
                'at' => $b->starts_at->toImmutable()->setTimezone($now->getTimezone()), 'timed' => true, 'title' => (string) $b->customer_name,
                'why' => $b->status === Booking::PENDING ? 'Waiting for you to confirm' : 'Until '.$b->ends_at->toImmutable()->setTimezone($now->getTimezone())->format('H:i'),
                'url' => route('business.appointments.show', [$team, $b]), 'late' => false,
            ]);

        $steps = $this->steps($team, $user)->whereDate('due_on', '>=', $from->toDateString())->whereDate('due_on', '<=', $to->toDateString())
            ->when(! $this->access->drafts($user, $team), fn ($q) => $q->where('assignee_id', $user->id))->orderBy('due_on')->limit(200)->get()->toBase()
            ->filter(fn (ProcessRunStep $s): bool => $s->assignee_id === $user->id || $this->access->canViewRun($user, $s->run))
            ->map(fn (ProcessRunStep $s): array => [
                'at' => $day($s->due_on), 'timed' => false, 'title' => (string) $s->title, 'why' => ($this->late($s, $now) ? 'Late, in ' : 'Due, in ').$s->run->process->name,
                'url' => $this->stepUrl($team, $s), 'late' => $this->late($s, $now),
            ]);

        $follow = $this->workspace->followUpsBetween($team, $user, $from->toDateString(), $to->toDateString())
            ->map(fn (array $f): array => [
                'at' => $day($f['on']), 'timed' => false, 'title' => $f['title'], 'why' => 'Follow up', 'url' => $f['url'], 'late' => $f['on']->toDateString() < $now->toDateString(),
            ]);

        // What comes round on most days is on the usual week's page, and would only fill every day here.
        $rounds = app(WeekFeature::class)->available() ? BusinessProcess::where('team_id', $team->id)->where('status', BusinessProcess::APPROVED)->whereNotNull('repeats')->whereNotIn('repeats', Rhythm::DAYS)
            ->whereDate('repeats_next_on', '>=', $from->toDateString())->whereDate('repeats_next_on', '<=', $to->toDateString())->orderBy('repeats_next_on')->limit(50)->get()->toBase()
            ->filter(fn (BusinessProcess $p): bool => $this->access->canStartRun($user, $p->setRelation('team', $team)))
            ->map(fn (BusinessProcess $p): array => [
                'at' => $day($p->repeats_next_on), 'timed' => false, 'title' => $p->name, 'why' => 'Comes round', 'url' => route('business.processes.show', [$team, $p]), 'late' => false,
            ]) : collect();

        return $bookings->concat($steps)->concat($follow)->concat($rounds)->sortBy(fn (array $e): array => [$e['at']->toDateString(), $e['timed'] ? 0 : 1, $e['at']->format('H:i')])->values();
    }

    /** @return Builder<ProcessRunStep> open steps of the business's open runs */
    private function steps(Team $team, User $user): Builder
    {
        return ProcessRunStep::query()->whereNull('done_at')->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))
            ->with(['run.process.team']);
    }

    private function late(ProcessRunStep $step, CarbonImmutable $now): bool
    {
        return $step->due_on !== null && $step->due_on->toDateString() < $now->toDateString();
    }

    private function due(ProcessRunStep $step, CarbonImmutable $now): string
    {
        return match (true) {
            $step->due_on === null => 'In ',
            $this->late($step, $now) => 'Late since '.$step->due_on->format('j M').', in ',
            $step->due_on->toDateString() === $now->toDateString() => 'Due today, in ',
            default => 'Due '.$step->due_on->format('D j M').', in ',
        };
    }

    private function stepUrl(Team $team, ProcessRunStep $step): string
    {
        return route('business.processes.run', [$team, $step->run]).'#step-'.$step->position;
    }

    /** @return array{Carbon, Carbon} the same stretch in the time the database keeps */
    private function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [Carbon::instance($from)->utc(), Carbon::instance($to)->utc()];
    }

    /** @return Collection<string, array<string, mixed>> every process of the business's journey, by its library name */
    private function items(Team $team, User $user): Collection
    {
        return collect($this->desk->levelItems($team, $user))->flatMap(fn (array $l) => $l['items'])->keyBy(fn (array $i): string => $i['template']->slug);
    }
}
