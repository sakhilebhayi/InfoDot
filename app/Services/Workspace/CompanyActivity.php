<?php

namespace App\Services\Workspace;

use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\BookingProvider;
use App\Models\BookingSetting;
use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Departments\DepartmentAccess;
use App\Services\Knowledge\InAppNotices;
use App\Services\Processes\ProcessAccess;
use App\Services\Results\BusinessHistory;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Business workspace, W3: what has been happening at a company, from three records InfoDot already keeps: the history of its processes
 * (to people who may see each process), its appointments (to people who manage bookings, or the provider an appointment is with), and the
 * notices this person was sent about the company. Several updates to the same thing (one process, one appointment) become one line with the
 * newest first, so a busy item never floods the list. Nothing is copied or stored; it is read when the page is drawn.
 *
 * @phpstan-type Entry array{key: string, title: string, what: string, who: ?string, at: \Carbon\CarbonInterface, url: ?string, priority: string}
 */
class CompanyActivity
{
    public const DAYS = 30;

    /** How each appointment event reads. */
    public const BOOKING_LABELS = [
        'booking_created' => 'New appointment booked',
        'booking_accepted' => 'Appointment confirmed',
        'booking_rejected' => 'Appointment declined',
        'booking_cancelled_by_customer' => 'Cancelled by the customer',
        'booking_cancelled_by_business' => 'Cancelled by the business',
        'booking_completed' => 'Appointment completed',
        'booking_no_show' => 'Customer did not come',
        'booking_rescheduled' => 'Appointment moved',
        'booking_reschedule_requested' => 'Customer asked to move it',
        'booking_reschedule_declined' => 'Request to move it declined',
        'booking_expired' => 'Expired before anyone answered',
        'booking_provider_assigned' => 'Given to a provider',
        'booking_note_updated' => 'Note updated',
    ];

    /** Appointment events someone must act on. */
    private const BOOKING_HIGH = ['booking_created', 'booking_reschedule_requested', 'booking_cancelled_by_customer'];

    /** Process events that ask someone for something. */
    private const PROCESS_HIGH = ['submitted', 'form_start_refused'];

    public function __construct(private ProcessAccess $access, private InAppNotices $notices, private PlatformActivityFeed $platforms, private DepartmentAccess $departments, private BusinessHistory $history) {}

    /**
     * @param  int  $page  how many spans of 30 days back, 0 for the last
     * @return list<array{key: string, title: string, what: string, who: ?string, at: CarbonInterface, url: ?string, priority: string, more: int}>
     */
    public function for(Team $team, User $user, int $limit = 8, ?string $priority = null, int $page = 0): array
    {
        $until = now()->addSecond()->subDays(self::DAYS * $page);
        $since = now()->subDays(self::DAYS * ($page + 1));

        $entries = collect([...$this->processEvents($team, $user, $since, $until), ...$this->bookingEvents($team, $user, $since, $until), ...$this->notices($team, $user, $since, $until),
            ...$this->platforms->for($team, $user, $this->access->approves($user, $team), $since), ...$this->history->entries($team, $user, $since, $until)])
            ->filter(fn (array $e): bool => $e['at'] < $until)
            ->sortByDesc(fn (array $e) => $e['at']->getTimestamp());

        $order = array_keys(UserNotice::PRIORITIES);
        $out = [];
        foreach ($entries->groupBy('key') as $group) {
            /** @var Entry $first */
            $first = $group->first();
            $priorities = $group->pluck('priority')->all();
            usort($priorities, fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
            $first['priority'] = (string) ($priorities[0] ?? 'normal');
            if ($priority !== null && isset(UserNotice::PRIORITIES[$priority]) && $first['priority'] !== $priority) {
                continue;
            }
            $out[] = $first + ['more' => $group->count() - 1];
        }

        usort($out, fn (array $a, array $b) => $b['at']->getTimestamp() <=> $a['at']->getTimestamp());

        return array_slice($out, 0, $limit);
    }

    /** @return list<Entry> */
    private function processEvents(Team $team, User $user, Carbon $since, Carbon $until): array
    {
        $events = BusinessProcessEvent::where('team_id', $team->id)->where('created_at', '>=', $since)->where('created_at', '<', $until)
            // Every tick of a daily list would push the rest off the page: only that it was finished is news.
            ->where(fn ($q) => $q->whereNotIn('action', ['run_started', 'step_done', 'step_reopened', 'run_cancelled'])
                ->orWhereNotIn('process_id', BusinessProcess::select('id')->where('team_id', $team->id)->whereNotNull('usual')))
            ->with(['user:id,name', 'run:id,uuid,process_id,status'])->latest('id')->limit(200)->get();
        $processes = BusinessProcess::whereIn('id', $events->pluck('process_id')->unique())->get()->keyBy('id')
            ->filter(fn (BusinessProcess $p) => $this->access->canView($user, $p->setRelation('team', $team)));
        // A process someone sees only for a step they were given shows them the events of their own runs.
        $whole = $processes->filter(fn (BusinessProcess $p) => $this->departments->seesAll($user, $p));

        return $events->filter(fn (BusinessProcessEvent $e) => $processes->has($e->process_id)
            && ($whole->has($e->process_id) || ($e->run !== null && $this->departments->seesRun($user, $e->run->setRelation('process', $processes->get($e->process_id))))))->map(function (BusinessProcessEvent $e) use ($processes, $team) {
                $process = $processes->get($e->process_id);

                return [
                    'key' => 'process:'.$process->id,
                    'title' => (string) $process->name,
                    'what' => $e->label(),
                    'who' => $e->user?->name,
                    'at' => $e->created_at,
                    'url' => $e->run !== null ? route('business.processes.run', [$team, $e->run]) : route('business.processes.show', [$team, $process]),
                    'priority' => in_array($e->action, self::PROCESS_HIGH, true) ? 'high' : 'normal',
                ];
            })->values()->all();
    }

    /** @return list<Entry> */
    private function bookingEvents(Team $team, User $user, Carbon $since, Carbon $until): array
    {
        $query = BookingEvent::where('team_id', $team->id)->where('created_at', '>=', $since)->where('created_at', '<', $until)->whereNotNull('booking_id')
            ->whereIn('type', array_keys(self::BOOKING_LABELS));

        if (! Gate::forUser($user)->allows('manageBookings', $team)) {
            $mine = BookingProvider::where('team_id', $team->id)->where('user_id', $user->id)->where('active', true)->pluck('id');
            if ($mine->isEmpty()) {
                return [];
            }
            $query->whereIn('booking_id', Booking::where('team_id', $team->id)->whereIn('booking_provider_id', $mine)->select('id'));
        }

        $events = $query->with('actor:id,name')->latest('id')->limit(200)->get();
        $bookings = Booking::whereIn('id', $events->pluck('booking_id')->unique())->get(['id', 'team_id', 'customer_name', 'starts_at'])->keyBy('id');

        $zone = BookingSetting::forTeam($team)->zone();

        return $events->filter(fn (BookingEvent $e) => $bookings->has($e->booking_id))->map(function (BookingEvent $e) use ($bookings, $team, $zone) {
            $booking = $bookings->get($e->booking_id);

            return [
                'key' => 'booking:'.$booking->id,
                'title' => 'Appointment with '.$booking->customer_name.', '.$booking->starts_at->copy()->setTimezone($zone)->format('j M H:i'),
                'what' => self::BOOKING_LABELS[$e->type],
                'who' => $e->actor?->name,
                'at' => $e->created_at,
                'url' => route('business.appointments.show', [$team, $booking]),
                'priority' => in_array($e->type, self::BOOKING_HIGH, true) ? 'high' : 'normal',
            ];
        })->values()->all();
    }

    /**
     * The person's own notices about this company. Process and appointment notices repeat what the histories above already show, so they
     * join the same line; the text and link come from what this person may see now.
     *
     * @return list<Entry>
     */
    private function notices(Team $team, User $user, Carbon $since, Carbon $until): array
    {
        return UserNotice::where('user_id', $user->id)->where('team_id', $team->id)->whereNull('archived_at')->where('created_at', '>=', $since)->where('created_at', '<', $until)
            ->latest('id')->limit(100)->get()
            ->map(function (UserNotice $n) {
                $said = $this->notices->describe($n);

                return ($said['gone'] ?? false) ? null : [
                    'key' => in_array($n->subject_type, ['process', 'booking'], true) ? $n->subject_type.':'.$n->subject_id : 'notice:'.$n->id,
                    'title' => (string) $said['text'],
                    'what' => UserNotice::PRIORITIES[$n->priority] ?? 'Update',
                    'who' => null,
                    'at' => Carbon::parse($n->created_at),
                    'url' => isset($said['url']) && is_string($said['url']) ? $said['url'] : null,
                    'priority' => (string) $n->priority,
                ];
            })->filter()->values()->all();
    }
}
