<?php

namespace App\Services\Workspace;

use App\Models\Booking;
use App\Models\BookingProvider;
use App\Models\BookingSetting;
use App\Models\Enquiry;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Enquiries\CustomerSupport;
use App\Services\Enquiries\SalesPipeline;
use App\Services\Processes\ProcessAccess;
use App\Services\Week\UsualWeekFeature;
use App\Support\PlatformCategories;
use App\Support\Processes\Rhythm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Business workspace, W1: what the signed-in home shows for the company in view, from InfoDot's own records only. Every list is cut to what
 * this person may open: appointments for those who manage bookings (or the provider's own), customers for the people who answer them
 * (owners, administrators, or the member an enquiry is given to), processes the person may see. Nothing here is copied from another platform.
 */
class Workspace
{
    public const LIMIT = 6;

    public function __construct(private ProcessAccess $access) {}

    /**
     * Today's work: appointments today and tomorrow (those waiting to be confirmed first), customer follow-ups due, and steps given to this
     * person that are due or overdue. Anything already among the next steps (same address) is left out, so nothing shows twice.
     *
     * @param  list<string>  $shown  addresses already on the page
     * @return list<array{kind: string, title: string, why: string, url: string, urgent: bool}>
     */
    public function today(Team $team, User $user, array $shown = []): array
    {
        $items = $this->appointments($team, $user)
            ->concat($this->followUps($team, $user))
            ->concat($this->stepsDue($team, $user))
            ->reject(fn (array $item) => in_array($item['url'], $shown, true));

        return $items->sortByDesc('urgent')->take(self::LIMIT)->values()->all();
    }

    /**
     * Customers waiting for a reply: open enquiries whose last word is the customer's, the longest waiting first. Support requests with a time to
     * answer by come before the rest, the soonest first.
     *
     * @return array{items: list<array{title: string, why: string, url: string}>, total: int}
     */
    public function customers(Team $team, User $user): array
    {
        $query = $this->handledBy(Enquiry::query()->where('team_id', $team->id)->active(), $team, $user)
            ->whereNotNull('last_customer_message_at')
            ->where(fn (Builder $q) => $q->whereNull('last_business_message_at')->orWhereColumn('last_business_message_at', '<', 'last_customer_message_at'));

        $support = app(CustomerSupport::class);
        $items = (clone $query)->when($support->available(), fn (Builder $q) => $q->orderByRaw('case when answer_by is null then 1 else 0 end')->orderBy('answer_by'))
            ->oldest('last_customer_message_at')->limit(self::LIMIT)->get()->map(fn (Enquiry $e) => [
                'title' => (string) ($e->subject ?: $e->categoryLabel()),
                'why' => match (true) {
                    $support->isLate($e) => 'Late, the answer was due '.$support->answerByLabel($e),
                    $support->answerByLabel($e) !== null => $e->categoryLabel().', answer by '.$support->answerByLabel($e),
                    default => $e->categoryLabel().', waiting since '.$e->last_customer_message_at->diffForHumans(),
                },
                'url' => route('business.inbox.show', [$team, $e]),
            ]);

        return ['items' => $items->all(), 'total' => $items->count() < self::LIMIT ? $items->count() : $query->count()];
    }

    /**
     * Processes in progress: open runs of processes this person may see, newest first, with how many steps are settled.
     *
     * @return list<array{name: string, url: string, done: int, total: int}>
     */
    public function processes(Team $team, User $user): array
    {
        return app(DepartmentAccess::class)->runs(ProcessRun::query()->where('team_id', $team->id)->where('status', ProcessRun::OPEN)
            // The lists of the usual week have a page of their own, and a new one every day would push the real work out.
            ->when(app(UsualWeekFeature::class)->available(), fn (Builder $q) => $q->whereHas('process', fn (Builder $p) => $p->whereNull('usual'))), $user, $team)
            ->with('process')
            ->withCount(['steps', 'steps as done_count' => fn (Builder $q) => $q->whereNotNull('done_at')])
            ->latest()->limit(self::LIMIT * 2)->get()
            ->filter(fn (ProcessRun $run) => $this->access->canView($user, $run->process->setRelation('team', $team)))
            ->take(self::LIMIT)
            ->map(fn (ProcessRun $run) => [
                'name' => (string) $run->process->name,
                'url' => route('business.processes.run', [$team, $run]),
                'done' => (int) $run->getAttribute('done_count'),
                'total' => (int) $run->getAttribute('steps_count'),
            ])->values()->all();
    }

    /**
     * The platforms this person can open for the company, grouped by what the business does with them (the catalogue's categories).
     *
     * @param  Collection<string, array<string, mixed>>  $rows  CompanyCatalogue rows for this person and company
     * @return list<array{label: string, platforms: list<array{key: string, name: string, tagline: string}>}>
     */
    public function ecosystem(Collection $rows): array
    {
        return $rows->filter(fn (array $row) => $row['held'] === true && $row['open'] === true)
            ->groupBy(fn (array $row) => (string) $row['category'])
            ->sortBy(fn (Collection $group, string $category) => array_search($category, array_keys(PlatformCategories::ALL), true) === false ? 99 : array_search($category, array_keys(PlatformCategories::ALL), true))
            ->map(fn (Collection $group, string $category) => [
                'label' => PlatformCategories::ALL[$category] ?? 'Other platforms',
                'platforms' => $group->map(fn (array $row) => ['key' => (string) $row['key'], 'name' => (string) $row['name'], 'tagline' => (string) $row['tagline']])->values()->all(),
            ])->values()->all();
    }

    /** @return Collection<int, array{kind: string, title: string, why: string, url: string, urgent: bool}> */
    private function appointments(Team $team, User $user): Collection
    {
        // In the business's own time zone: the database keeps UTC.
        $now = now(BookingSetting::forTeam($team)->zone());

        return $this->bookingsFor($team, $user)->whereBetween('starts_at', [$now->copy()->startOfDay()->utc(), $now->copy()->addDay()->endOfDay()->utc()])->orderBy('starts_at')->limit(self::LIMIT)->get()->map(function (Booking $b) use ($team, $now) {
            $starts = $b->starts_at->copy()->setTimezone($now->getTimezone());
            $day = $starts->isSameDay($now) ? 'Today' : 'Tomorrow';
            $pending = $b->status === Booking::PENDING;

            return [
                'kind' => 'appointment',
                'title' => 'Appointment with '.$b->customer_name,
                'why' => $day.' at '.$starts->format('H:i').($pending ? ', waiting for you to confirm' : ''),
                'url' => route('business.appointments.show', [$team, $b]),
                'urgent' => $pending,
            ];
        });
    }

    /**
     * Digital office, B28: appointments booked from Monday to Sunday of this week that still stand, for this person (all of them for those
     * who manage bookings, otherwise their own as a provider), and the next one still to come.
     *
     * @return array{count: int, next: ?array{title: string, when: string, url: string}}
     */
    public function bookedThisWeek(Team $team, User $user): array
    {
        $now = now(BookingSetting::forTeam($team)->zone());
        $week = $this->bookingsFor($team, $user)->whereBetween('starts_at', [$now->copy()->startOfWeek(Carbon::MONDAY)->utc(), $now->copy()->endOfWeek(Carbon::SUNDAY)->utc()]);
        $next = (clone $week)->where('starts_at', '>=', now())->orderBy('starts_at')->first();

        $starts = $next?->starts_at->copy()->setTimezone($now->getTimezone());

        return ['count' => $week->count(), 'next' => $next === null ? null : [
            'title' => 'Appointment with '.$next->customer_name,
            'when' => ($starts->isSameDay($now) ? 'Today' : $starts->format('l j M')).' at '.$starts->format('H:i'),
            'url' => route('business.appointments.show', [$team, $next]),
        ]];
    }

    /**
     * Bookings that still stand that this person may see.
     *
     * @return Builder<Booking>
     */
    public function bookingsFor(Team $team, User $user): Builder
    {
        $query = Booking::query()->where('team_id', $team->id)->holding();

        if (! Gate::forUser($user)->allows('manageBookings', $team)) {
            $query->whereIn('booking_provider_id', BookingProvider::query()->where('team_id', $team->id)->where('user_id', $user->id)->where('active', true)->select('id'));
        }

        return $query;
    }

    /**
     * Guided onboarding G6: customers to come back to in a stretch of days, for this person.
     *
     * @return Collection<int, array{on: Carbon, title: string, url: string}>
     */
    public function followUpsBetween(Team $team, User $user, string $from, string $to): Collection
    {
        return $this->handledBy(Enquiry::query()->where('team_id', $team->id)->active(), $team, $user)
            ->when(! app(SalesPipeline::class)->available(), fn (Builder $q) => $q->received())
            ->whereDate('follow_up_on', '>=', $from)->whereDate('follow_up_on', '<=', $to)->orderBy('follow_up_on')->limit(200)->get()->toBase()
            ->flatMap(fn (Enquiry $e): array => $e->follow_up_on === null ? [] : [['on' => $e->follow_up_on, 'title' => (string) ($e->subject ?: $e->categoryLabel()), 'url' => route('business.inbox.show', [$team, $e])]]);
    }

    /** @return Collection<int, array{kind: string, title: string, why: string, url: string, urgent: bool}> */
    private function followUps(Team $team, User $user): Collection
    {
        return $this->handledBy(Enquiry::query()->where('team_id', $team->id)->active(), $team, $user)
            ->when(! app(SalesPipeline::class)->available(), fn (Builder $q) => $q->received())
            ->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', Rhythm::today())
            ->orderBy('follow_up_on')->limit(self::LIMIT)->get()
            ->map(fn (Enquiry $e) => [
                'kind' => 'follow_up',
                'title' => 'Follow up: '.($e->subject ?: $e->categoryLabel()),
                'why' => $e->follow_up_on->isSameDay(Rhythm::today()) ? 'Follow-up due today' : 'Follow-up due since '.$e->follow_up_on->format('j M'),
                'url' => route('business.inbox.show', [$team, $e]),
                'urgent' => $e->follow_up_on->lt(Rhythm::today()),
            ]);
    }

    /** @return Collection<int, array{kind: string, title: string, why: string, url: string, urgent: bool}> */
    private function stepsDue(Team $team, User $user): Collection
    {
        return ProcessRunStep::query()->whereNull('done_at')->where('assignee_id', $user->id)
            ->whereNotNull('due_on')->whereDate('due_on', '<=', Rhythm::today()->addDay())
            ->whereHas('run', fn (Builder $q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))
            ->with('run.process:id,name')->orderBy('due_on')->limit(self::LIMIT)->get()
            ->map(fn (ProcessRunStep $s) => [
                'kind' => 'step',
                'title' => (string) $s->title,
                'why' => ($s->isOverdue() ? 'Overdue since '.$s->due_on->format('j M') : ($s->due_on->isSameDay(Rhythm::today()) ? 'Due today' : 'Due tomorrow')).', in '.$s->run->process->name,
                'url' => route('business.processes.run', [$team, $s->run]).'#step-'.$s->position,
                'urgent' => $s->isOverdue(),
            ]);
    }

    /**
     * Enquiries this person answers for the company: all of them for its owner and administrators, otherwise only those given to them.
     *
     * @param  Builder<Enquiry>  $query
     * @return Builder<Enquiry>
     */
    private function handledBy(Builder $query, Team $team, User $user): Builder
    {
        if ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin')) {
            return $query;
        }

        return $query->where('assigned_to', $user->id);
    }
}
