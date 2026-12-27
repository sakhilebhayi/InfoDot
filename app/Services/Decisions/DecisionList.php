<?php

namespace App\Services\Decisions;

use App\Models\Booking;
use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Booking\BookingBoard;
use App\Services\Booking\BookingFeature;
use App\Services\Processes\ProcessAccess;
use App\Services\Workspace\Office;
use App\Services\Workspace\PlatformActivityFeed;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Business Operating System R5: everything waiting for one person's decision, from InfoDot and from every Dot platform that reports it, in one
 * list. The decision itself is made where the record lives, by that place's own rules: this class only finds the work and links to it.
 *
 * A row is shown only to someone who can decide it. Process approvals and sign-offs: the owner and administrators. Booking requests: whoever
 * may answer them. A platform's request: whoever the platform addressed it to. No platform is called; it is what each last reported.
 *
 * @phpstan-type Row array{platform: string, name: string, title: string, what: string, since: ?CarbonInterface, by: ?CarbonInterface, url: string}
 */
class DecisionList
{
    /** Rows read from each source. */
    public const LIMIT = 100;

    /** The figure in which a platform says how many decisions it holds for the whole business, so a list cut short or not sent is never read as empty. */
    public const COUNTS = [
        'finance' => 'Approvals waiting', 'hr' => 'Leave waiting', 'files' => 'Share requests waiting', 'docs' => 'Access requests', 'sheet' => 'Waiting for approval',
        'forms' => 'Waiting for approval', 'agents' => 'Approvals waiting', 'press' => 'Reviews waiting', 'design' => 'Reviews waiting', 'assets' => 'Approvals waiting',
    ];

    /** Where Dot.Finance keeps who approves what, and from which amount. */
    private const FINANCE_LIMITS = '/controls/policies';

    public function __construct(
        private InfoDotDecisions $own,
        private ProcessAccess $access,
        private PlatformActivityFeed $feed,
        private BookingFeature $bookings,
    ) {}

    /**
     * @return array{
     *   waiting: Collection<int, Row>,
     *   asked: Collection<int, array{title: string, what: string, since: ?Carbon, url: string}>,
     *   more: list<array{name: string, count: int, url: string}>,
     *   quiet: list<array{name: string, at: CarbonInterface}>,
     *   tasks: bool, forms: bool, deciders: Collection<int, User>, bookings: bool, limits: ?string
     * }
     */
    public function for(Team $team, User $user): array
    {
        $approver = $this->access->approves($user, $team);
        $platforms = collect($this->feed->decisions($team, $user, $approver))->map(fn (array $i) => [
            'platform' => $i['platform'], 'name' => $i['name'], 'title' => $i['title'], 'what' => $i['what'],
            'since' => $i['at'], 'by' => $i['due'], 'url' => Office::open($i['platform'], $i['url'], $team),
        ]);

        $waiting = collect([...($approver ? [...$this->drafts($team), ...$this->signOffs($team, $user)] : []), ...$this->requests($team, $user), ...$platforms->all()])
            // What has a date comes first, soonest first; then whatever has waited longest.
            ->sortBy([
                fn (array $a, array $b) => ($a['by']->timestamp ?? PHP_INT_MAX) <=> ($b['by']->timestamp ?? PHP_INT_MAX),
                fn (array $a, array $b) => ($a['since']->timestamp ?? PHP_INT_MAX) <=> ($b['since']->timestamp ?? PHP_INT_MAX),
            ])->values();

        $reported = $this->feed->figuresFor($team, $user, $approver);

        return [
            'waiting' => $waiting,
            'asked' => $approver ? collect() : $this->asked($team, $user),
            'more' => $approver ? $this->more($team, $reported, $platforms->countBy('platform')) : [],
            'quiet' => array_values(array_map(fn (array $f) => ['name' => $f['name'], 'at' => $f['reported_at']],
                array_filter($reported, fn (array $f) => $f['quiet'] && ($approver || $platforms->contains('platform', $f['platform']))))),
            'tasks' => isset($reported['tasks']),
            'forms' => isset($reported['forms']),
            'deciders' => $team->allUsers()->filter(fn (User $u) => $this->access->approves($u, $team))->values(),
            'bookings' => $this->bookings->available(),
            'limits' => $approver && isset($reported['finance'])
                ? Office::open('finance', rtrim((string) config('ecosystem.platforms.finance.url'), '/').self::FINANCE_LIMITS, $team) : null,
        ];
    }

    /**
     * Versions sent for approval, without those of a retired process.
     *
     * @return Builder<BusinessProcessVersion>
     */
    private function drafted(Team $team): Builder
    {
        return $this->own->drafts($team)->whereHas('process', fn (Builder $q) => $q->where('status', '!=', BusinessProcess::RETIRED));
    }

    /** @return list<Row> */
    private function drafts(Team $team): array
    {
        return $this->drafted($team)->limit(self::LIMIT)->get()->map(fn (BusinessProcessVersion $v) => $this->row(
            'Approve '.$v->name, 'Version '.$v->number.' of the process', $v->submitted_at, null, route('business.processes.draft', [$team, $v->process]),
        ))->all();
    }

    /** @return list<Row> */
    private function signOffs(Team $team, User $user): array
    {
        return $this->own->signOffs($team)->with('run.process:id,name')->limit(self::LIMIT)->get()
            ->concat($this->own->readyFor($team, $user)->with('run.process:id,name')->limit(self::LIMIT)->get())
            ->map(fn (ProcessRunStep $s) => $this->row(
                'Sign off '.$s->title, 'In '.$s->run->process->name.($s->run->label ? ', '.$s->run->label : ''), $s->sign_off_asked_at, $s->due_on, $this->step($team, $s),
            ))->all();
    }

    /**
     * Appointment requests, and requests to move one, that this person may answer.
     *
     * @return list<Row>
     */
    private function requests(Team $team, User $user): array
    {
        if (! $this->bookings->available()) {
            return [];
        }

        return BookingBoard::for($user, $team)->query()->where('starts_at', '>', now())
            ->where(fn ($q) => $q->where('status', Booking::PENDING)->orWhere(fn ($m) => $m->whereIn('status', Booking::HOLDING)->whereNotNull('reschedule_requested_at')))
            ->with('appointmentType:id,name,team_id')->orderBy('starts_at')->limit(self::LIMIT)->get()
            ->map(function (Booking $b) use ($team) {
                $new = $b->status === Booking::PENDING;

                return $this->row(($new ? 'Answer the appointment request from ' : 'Answer the request to move the appointment of ').$b->customer_name,
                    $b->appointmentType->name ?? 'Appointment', $new ? $b->created_at : $b->reschedule_requested_at, $b->starts_at, route('business.appointments.show', [$team, $b]));
            })->all();
    }

    /**
     * What this person sent to the owner and administrators and is waiting to hear about.
     *
     * @return Collection<int, array{title: string, what: string, since: ?Carbon, url: string}>
     */
    private function asked(Team $team, User $user): Collection
    {
        $drafts = $this->drafted($team)->where('drafted_by', $user->id)->limit(self::LIMIT)->get()
            ->filter(fn (BusinessProcessVersion $v) => $this->access->canSeeDraft($user, $v))
            ->map(fn (BusinessProcessVersion $v) => ['title' => $v->name, 'what' => 'Version '.$v->number.' of the process', 'since' => $v->submitted_at, 'url' => route('business.processes.draft', [$team, $v->process])]);

        $steps = $this->own->signOffs($team)->where('sign_off_asked_by', $user->id)->with('run.process')->limit(self::LIMIT)->get()
            ->filter(fn (ProcessRunStep $s) => $this->access->canViewRun($user, $s->run))
            ->map(fn (ProcessRunStep $s) => ['title' => $s->title, 'what' => 'Sign-off in '.$s->run->process->name, 'since' => $s->sign_off_asked_at, 'url' => $this->step($team, $s)]);

        return collect([...$drafts->all(), ...$steps->all()])->sortBy('since')->values();
    }

    /**
     * Platforms that count more decisions in the business than are listed here: the rest are with other people, or the platform sent only some.
     *
     * @param  array<string, array<string, mixed>>  $reported
     * @param  Collection<string, int>  $listed
     * @return list<array{name: string, count: int, url: string}>
     */
    private function more(Team $team, array $reported, Collection $listed): array
    {
        $out = [];

        foreach (array_intersect_key(self::COUNTS, $reported) as $platform => $label) {
            $figure = collect($reported[$platform]['figures'])->firstWhere('label', $label);

            if ($figure !== null && $figure['count'] > $listed->get($platform, 0)) {
                $out[] = ['name' => $reported[$platform]['name'], 'count' => $figure['count'], 'url' => Office::open($platform, $figure['url'], $team)];
            }
        }

        return $out;
    }

    private function step(Team $team, ProcessRunStep $step): string
    {
        return route('business.processes.run', [$team, $step->run]).'#step-'.$step->position;
    }

    /** @return Row */
    private function row(string $title, string $what, ?CarbonInterface $since, ?CarbonInterface $by, string $url): array
    {
        return ['platform' => 'infodot', 'name' => 'InfoDot', 'title' => $title, 'what' => $what, 'since' => $since, 'by' => $by, 'url' => $url];
    }
}
