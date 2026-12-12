<?php

namespace App\Services\Seminars;

use App\Models\Seminar;
use App\Models\SeminarFeedback;
use App\Models\SeminarRegistration;
use App\Models\SeminarRemovalAppeal;
use App\Models\SeminarReport;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Free seminars: hosting, registering, joining, attending, rating. Rules in one place:
 *  - any verified person may host; no tier, reputation or seat is needed;
 *  - a host can have only a few upcoming published seminars (config), so the list cannot be flooded;
 *  - the join link is the host's own and is handed out only to registered people inside the window; opening it records attendance;
 *  - the last seat is taken under a row lock, so two people cannot both get it; the rest wait in order and are moved up when a place opens;
 *  - only people who attended can rate, once; the comment is for the host, and a host's average is shown publicly only from a few ratings.
 *
 * Refactoring Phase 2h: this class is the one door every caller uses. Registering, joining, attending and rating are here; setting up a
 * seminar is SeminarSetup, tickets and money SeminarTickets, cancelling SeminarCancellation, reports and removals SeminarModeration, and
 * telling people SeminarAudience.
 */
class SeminarService
{
    public function __construct(
        private readonly InAppNotices $notices,
        private readonly SeminarSetup $setup,
        private readonly SeminarTickets $tickets,
        private readonly SeminarCancellation $cancellation,
        private readonly SeminarModeration $moderation,
        private readonly SeminarAudience $audience,
    ) {}

    /** @return array<string, mixed> validation rules for the host's form */
    public static function rules(): array
    {
        return SeminarSetup::rules();
    }

    /** @return array<string, string> messages for rules() */
    public static function messages(): array
    {
        return SeminarSetup::messages();
    }

    /** @param  array<string, mixed>  $data  validated by rules() */
    public function save(User $host, ?Seminar $seminar, array $data, bool $publish): Seminar
    {
        return $this->setup->save($host, $seminar, $data, $publish);
    }

    /** @return string registered|waitlist */
    public function register(Seminar $seminar, User $user): string
    {
        if ($seminar->host_id === $user->id) {
            throw ValidationException::withMessages(['seminar' => 'You are hosting this seminar.']);
        }

        if ($seminar->isPaid()) {
            throw ValidationException::withMessages(['seminar' => 'This seminar sells tickets.']);
        }

        return DB::transaction(function () use ($seminar, $user) {
            $locked = Seminar::whereKey($seminar->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPublished() || $locked->hasEnded()) {
                throw ValidationException::withMessages(['seminar' => 'This seminar is not open for registration.']);
            }

            $existing = SeminarRegistration::where('seminar_id', $locked->id)->where('user_id', $user->id)->first();

            if ($existing && $existing->status !== SeminarRegistration::CANCELLED) {
                return $existing->status;
            }

            $taken = SeminarRegistration::where('seminar_id', $locked->id)->where('status', SeminarRegistration::REGISTERED)->count();
            $status = $locked->capacity !== null && $taken >= $locked->capacity ? SeminarRegistration::WAITLIST : SeminarRegistration::REGISTERED;

            SeminarRegistration::updateOrCreate(['seminar_id' => $locked->id, 'user_id' => $user->id], ['status' => $status, 'attended_at' => null]);

            return $status;
        });
    }

    public function unregister(Seminar $seminar, User $user): void
    {
        $refund = null;

        DB::transaction(function () use ($seminar, $user, &$refund) {
            $locked = Seminar::whereKey($seminar->id)->lockForUpdate()->firstOrFail();
            $reg = SeminarRegistration::where('seminar_id', $locked->id)->where('user_id', $user->id)->first();

            if (! $reg || $reg->status === SeminarRegistration::CANCELLED) {
                return;
            }

            $held = $reg->status === SeminarRegistration::REGISTERED;
            $reg->forceFill(['status' => SeminarRegistration::CANCELLED])->save();

            // A paid ticket cancelled early enough is refunded in full; inside the window the place is freed and no money moves.
            if ($held && in_array($reg->payment_status, ['paid', 'partially_refunded'], true) && $reg->dispute_status === null
                && $reg->refundableCents() > 0 && $this->refundWindowOpen($locked)) {
                $reg->forceFill(['refund_requested_at' => now(), 'refund_pending_cents' => $reg->refundableCents()])->save();
                $this->tickets->saleOf($reg)?->forceFill(['refund_requested_at' => now()])->save();
                $refund = $reg;
            }

            if ($held && ! $locked->isPaid() && $locked->isPublished() && ! $locked->hasEnded()) {
                $next = SeminarRegistration::where('seminar_id', $locked->id)->where('status', SeminarRegistration::WAITLIST)->orderBy('id')->first();

                if ($next) {
                    $next->forceFill(['status' => SeminarRegistration::REGISTERED])->save();
                    $this->notices->record(UserNotice::SEMINAR_SPOT_OPEN, User::find($next->user_id), 'seminar', $locked->id, 'seminar:'.$locked->id.':spot');
                }
            }
        });

        if ($refund) {
            $this->tickets->requestRefund($refund);
        }
    }

    /** Whether cancelling now still earns a refund: at least the configured number of hours before the start. */
    public function refundWindowOpen(Seminar $seminar): bool
    {
        return $seminar->starts_at->gte(now()->addHours((int) config('seminars.paid.refund_hours_before', 24)));
    }

    /** The link to open, or null when this person may not join now. Opening it is what records attendance. */
    public function joinUrl(Seminar $seminar, User $user): ?string
    {
        $reg = SeminarRegistration::where('seminar_id', $seminar->id)->where('user_id', $user->id)->where('status', SeminarRegistration::REGISTERED)->first();

        if ($seminar->host_id === $user->id) {
            return $seminar->isPublished() ? $seminar->join_url : null;
        }

        if (! $reg || ! $seminar->joinIsOpen()) {
            return null;
        }

        if ($reg->attended_at === null) {
            $reg->forceFill(['attended_at' => now()])->save();
        }

        return $seminar->join_url;
    }

    /** Why this person cannot enter the InfoDot room right now, or null when they can. */
    public function roomRefusal(Seminar $seminar, User $user): ?string
    {
        if (! config('seminars.video.enabled') || ! $seminar->isRoom() || ! $seminar->isPublished()) {
            return 'This seminar has no InfoDot room.';
        }

        if ($seminar->host_id === $user->id) {
            return $seminar->hasEnded() ? 'This seminar has finished.' : null;
        }

        $registered = SeminarRegistration::where('seminar_id', $seminar->id)->where('user_id', $user->id)->where('status', SeminarRegistration::REGISTERED)->exists();

        return match (true) {
            DB::table('seminar_room_bans')->where('seminar_id', $seminar->id)->where('user_id', $user->id)->exists() => 'The host removed you from this room.',
            ! $registered => 'The room is for people who registered.',
            $seminar->hasEnded() => 'This seminar has finished.',
            ! $seminar->joinIsOpen() => 'The room opens '.config('seminars.join_opens_minutes_before', 15).' minutes before the start.',
            default => null,
        };
    }

    /** LiveKit says this person really connected. Recorded once; the host and strangers are ignored. */
    public function markJoinedFromRoom(Seminar $seminar, int $userId): bool
    {
        if ($userId === $seminar->host_id) {
            return false;
        }

        return SeminarRegistration::where('seminar_id', $seminar->id)->where('user_id', $userId)->where('status', SeminarRegistration::REGISTERED)->whereNull('attended_at')
            ->update(['attended_at' => now()]) > 0;
    }

    /** A person who registered says the host's meeting link did not open. The host is told (once for a while); it clears when the link changes. */
    public function reportLink(Seminar $seminar, User $user): void
    {
        $registered = SeminarRegistration::where('seminar_id', $seminar->id)->where('user_id', $user->id)->where('status', SeminarRegistration::REGISTERED)->exists();

        if (! $registered || ! $seminar->isPublished() || $seminar->isRoom() || $seminar->isP2p() || ! $seminar->joinIsOpen()) {
            throw ValidationException::withMessages(['link' => 'You can report a link once the seminar has opened and you are registered.']);
        }

        DB::table('seminar_link_reports')->insertOrIgnore(['seminar_id' => $seminar->id, 'user_id' => $user->id, 'created_at' => now()]);
        $this->notices->record(UserNotice::SEMINAR_LINK_BROKEN, User::find($seminar->host_id), 'seminar', $seminar->id, 'seminar:'.$seminar->id.':link:'.(int) floor(now()->timestamp / 1800));
    }

    public function linkReports(Seminar $seminar): int
    {
        return (int) DB::table('seminar_link_reports')->where('seminar_id', $seminar->id)->count();
    }

    public function setAttended(Seminar $seminar, User $person, bool $attended): void
    {
        SeminarRegistration::where('seminar_id', $seminar->id)->where('user_id', $person->id)->where('status', SeminarRegistration::REGISTERED)
            ->update(['attended_at' => $attended ? now() : null]);
    }

    public function rate(Seminar $seminar, User $user, int $rating, ?string $comment): void
    {
        $attended = SeminarRegistration::where('seminar_id', $seminar->id)->where('user_id', $user->id)->whereNotNull('attended_at')->exists();

        if (! $seminar->isPublished() || ! $seminar->hasEnded() || ! $attended || $seminar->host_id === $user->id) {
            throw ValidationException::withMessages(['rating' => 'Only people who attended can rate a seminar, once it has finished.']);
        }

        SeminarFeedback::updateOrCreate(['seminar_id' => $seminar->id, 'user_id' => $user->id], ['rating' => max(1, min(5, $rating)), 'comment' => $comment !== null && trim($comment) !== '' ? mb_substr(trim($comment), 0, 1000) : null]);
    }

    /** @return array{hosted: int, attendees: int, ratings: int, average: ?float} average is null until enough people have rated */
    public function hostStats(User $host): array
    {
        $ended = Seminar::where('host_id', $host->id)->where('status', Seminar::PUBLISHED)->get()->filter->hasEnded();
        $ids = $ended->pluck('id');
        $ratings = SeminarFeedback::whereIn('seminar_id', $ids)->pluck('rating');

        return [
            'hosted' => $ended->count(),
            'attendees' => SeminarRegistration::whereIn('seminar_id', $ids)->whereNotNull('attended_at')->count(),
            'ratings' => $ratings->count(),
            'average' => $ratings->count() >= (int) config('seminars.min_ratings_shown', 3) ? round($ratings->avg(), 1) : null,
        ];
    }

    /**
     * @param  string  $refunds  all | complainants | none: who is refunded among people who paid. Only a moderator's removal of a seminar that
     *                           has already started uses anything but "all"; people part-way through paying are always released.
     * @param  list<int>  $refundUserIds  with "complainants", the people whose tickets are refunded
     */
    public function cancel(Seminar $seminar, string $refunds = 'all', array $refundUserIds = []): void
    {
        $this->cancellation->cancel($seminar, $refunds, $refundUserIds);
    }

    /**
     * The host refunds part of one ticket. Sent to Finance with a key so a retry is the same refund; the ticket changes only when
     * Finance confirms. Not possible while the ticket is disputed or once it is fully refunded.
     */
    public function hostRefund(Seminar $seminar, SeminarRegistration $reg, int $cents): void
    {
        $this->tickets->hostRefund($seminar, $reg, $cents);
    }

    /**
     * Holds a place and starts the payment for a paid seminar. Returns the Paystack page to send the attendee to. The place is held for
     * a short time; it becomes a registration only when Finance reports the payment verified, never because the browser came back.
     */
    public function startCheckout(Seminar $seminar, User $user): string
    {
        return $this->tickets->startCheckout($seminar, $user);
    }

    /**
     * Applies one signed callback from Finance. Each (event, ticket) is applied once. The amount and currency must equal what was asked
     * for; anything else is recorded and left for a person to look at. @return string applied|duplicate|unknown|mismatch|ignored
     */
    public function applyTicketEvent(string $event, string $ticketRef, int $amountCents, string $currency, array $extra = []): string
    {
        return $this->tickets->applyTicketEvent($event, $ticketRef, $amountCents, $currency, $extra);
    }

    /** Places held for payment that ran out of time are given back, and Finance is told not to take a late payment. */
    public function expireHolds(): int
    {
        return $this->tickets->expireHolds();
    }

    /** Asks again for refunds that were requested but not yet confirmed, sale by sale. Finance treats a repeat as the same request. */
    public function retryRefunds(): int
    {
        return $this->tickets->retryRefunds();
    }

    /** @return array{tickets: int, gross_cents: int, platform_cents: int, host_cents: int} what the host has taken, before Paystack's fee */
    public function hostRevenue(Seminar $seminar): array
    {
        return $this->tickets->hostRevenue($seminar);
    }

    /** A signed-in person reports a seminar. One report each; the host cannot report their own. */
    public function report(Seminar $seminar, User $reporter, string $reason, ?string $detail, ?string $aboutName = null): SeminarReport
    {
        return $this->moderation->report($seminar, $reporter, $reason, $detail, $aboutName);
    }

    /**
     * A moderator takes a seminar down. It is cancelled (everyone who registered is told and everyone who paid is refunded in full), the host is told
     * why, the reports about it are closed, and the decision goes in the moderation record.
     */
    public function removeByModerator(Seminar $seminar, User $moderator, string $reason, string $refunds = 'all'): void
    {
        $this->moderation->removeByModerator($seminar, $moderator, $reason, $refunds);
    }

    /** The host's one appeal against a removal, within the configured number of days. */
    public function appealRemoval(Seminar $seminar, User $host, string $message): SeminarRemovalAppeal
    {
        return $this->moderation->appealRemoval($seminar, $host, $message);
    }

    /**
     * A different moderator from the one who removed it decides (unless there is only one moderator). Reinstating works only before the start;
     * refunds already made stay made, and people who were still registered are told it is back on.
     */
    public function decideRemovalAppeal(SeminarRemovalAppeal $appeal, User $moderator, bool $reinstate, string $note): void
    {
        $this->moderation->decideRemovalAppeal($appeal, $moderator, $reinstate, $note);
    }

    /** A moderator bars a registered person from the seminar's room because of a report about them. They stay registered; they cannot get back in. */
    public function barFromRoom(Seminar $seminar, User $target, User $moderator, string $note): void
    {
        $this->moderation->barFromRoom($seminar, $target, $moderator, $note);
    }

    public function dismissReport(SeminarReport $report, User $moderator, string $note): void
    {
        $this->moderation->dismissReport($report, $moderator, $note);
    }

    /** Day-before and hour-before reminders to people who registered. Safe to run often: one notice per person, seminar and kind of reminder. */
    public function sendReminders(): int
    {
        return $this->audience->sendReminders();
    }
}
