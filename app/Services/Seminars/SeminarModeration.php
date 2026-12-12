<?php

namespace App\Services\Seminars;

use App\Models\ModerationAction;
use App\Models\Seminar;
use App\Models\SeminarRegistration;
use App\Models\SeminarRemovalAppeal;
use App\Models\SeminarReport;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refactoring Phase 2h, from SeminarService: reports about seminars and the people in them, removal by a moderator, the host's appeal, and
 * barring a person from a room. A moderator never decides about their own seminar.
 */
final class SeminarModeration
{
    public function __construct(private readonly InAppNotices $notices, private readonly SeminarAudience $audience, private readonly SeminarCancellation $cancellation) {}

    /** A signed-in person reports a seminar. One report each; the host cannot report their own. */
    public function report(Seminar $seminar, User $reporter, string $reason, ?string $detail, ?string $aboutName = null): SeminarReport
    {
        $aboutName = $aboutName !== null && trim($aboutName) !== '' ? mb_substr(trim($aboutName), 0, 60) : null;
        $isHost = $seminar->host_id === $reporter->id;

        if ($aboutName === null) {
            // Reporting the seminar itself: published, and not by its own host.
            $allowed = ! $isHost && $seminar->isPublished();
        } else {
            // Reporting a person in the room: the host, or someone registered for it, while the seminar is not a draft.
            $allowed = $seminar->status !== Seminar::DRAFT && ($isHost || SeminarRegistration::where('seminar_id', $seminar->id)->where('user_id', $reporter->id)->where('status', '!=', SeminarRegistration::CANCELLED)->exists());
        }

        if (! $allowed || ! array_key_exists($reason, SeminarReport::REASONS)) {
            throw ValidationException::withMessages(['report' => $aboutName === null ? 'This seminar cannot be reported by you.' : 'You cannot report someone in this seminar.']);
        }

        // One report per person per subject, enforced by the database (about_key: the lower-cased name, or empty for the seminar itself).
        // Two simultaneous submits cannot both create it; the loser gets the first one back.
        $key = $aboutName === null ? '' : mb_substr(mb_strtolower($aboutName), 0, 60);

        try {
            return SeminarReport::firstOrCreate(['seminar_id' => $seminar->id, 'reporter_id' => $reporter->id, 'about_key' => $key], [
                'about_name' => $aboutName, 'reason' => $reason, 'detail' => $detail !== null && trim($detail) !== '' ? mb_substr(trim($detail), 0, 1000) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return SeminarReport::where('seminar_id', $seminar->id)->where('reporter_id', $reporter->id)->where('about_key', $key)->firstOrFail();
        }
    }

    /**
     * A moderator takes a seminar down. It is cancelled (everyone who registered is told and everyone who paid is refunded in full), the host is told
     * why, the reports about it are closed, and the decision goes in the moderation record.
     */
    public function removeByModerator(Seminar $seminar, User $moderator, string $reason, string $refunds = 'all'): void
    {
        abort_unless($moderator->isModerator(), 403);   // the route says so too; a service called from anywhere else must not rely on that

        if ($seminar->removed_at !== null) {
            return;
        }

        // A draft is the host's private work: it is not published, so there is nothing to remove.
        if ($seminar->status === Seminar::DRAFT) {
            throw ValidationException::withMessages(['reason' => 'A draft cannot be removed; it is not published.']);
        }

        // Before the start everyone who paid is refunded. Once it has started the moderator chooses: everyone, only the people who reported it, or no one.
        $refunds = $seminar->starts_at->isFuture() || ! in_array($refunds, ['all', 'complainants', 'none'], true) ? 'all' : $refunds;
        $complainants = $refunds === 'complainants'
            ? SeminarReport::where('seminar_id', $seminar->id)->whereNull('about_name')->pluck('reporter_id')->map(fn ($id) => (int) $id)->all()
            : [];

        $reporters = SeminarReport::where('seminar_id', $seminar->id)->where('status', 'open')->whereNull('about_name')->get(['id', 'reporter_id']);
        $seminar->forceFill(['removed_at' => now(), 'removed_reason' => mb_substr($reason, 0, 500), 'removed_refunds' => $refunds])->save();
        $this->cancellation->cancel($seminar->fresh(), $refunds, $complainants);
        $this->notices->record(UserNotice::SEMINAR_REMOVED, User::find($seminar->host_id), 'seminar', $seminar->id, 'seminar:'.$seminar->id.':removed');
        ModerationAction::record($seminar, $moderator, ModerationAction::SEMINAR_REMOVED, $reason.' [refunds: '.$refunds.']');

        // Whoever reported it hears that a moderator acted (never what the moderator wrote, and never who else reported).
        foreach ($reporters as $r) {
            $this->notices->record(UserNotice::SEMINAR_REPORT_DECIDED, User::find($r->reporter_id), 'seminar', $seminar->id, 'seminar:'.$seminar->id.':report:'.$r->id);
        }
        SeminarReport::where('seminar_id', $seminar->id)->where('status', 'open')->update(['status' => 'actioned', 'resolved_by' => $moderator->id, 'resolution_note' => 'Seminar removed.', 'resolved_at' => now()]);
    }

    /** The host's one appeal against a removal, within the configured number of days. */
    public function appealRemoval(Seminar $seminar, User $host, string $message): SeminarRemovalAppeal
    {
        $days = (int) config('seminars.removal_appeal_days', 30);

        if ($seminar->host_id !== $host->id || $seminar->removed_at === null) {
            throw ValidationException::withMessages(['appeal' => 'There is nothing to appeal.']);
        }

        if ($seminar->removed_at->lt(now()->subDays($days))) {
            throw ValidationException::withMessages(['appeal' => "An appeal must be made within $days days of the removal."]);
        }

        if (SeminarRemovalAppeal::where('seminar_id', $seminar->id)->exists()) {
            throw ValidationException::withMessages(['appeal' => 'You have already appealed this removal.']);
        }

        return SeminarRemovalAppeal::create(['seminar_id' => $seminar->id, 'host_id' => $host->id, 'message' => mb_substr(trim($message), 0, 1000)]);
    }

    /**
     * A different moderator from the one who removed it decides (unless there is only one moderator). Reinstating works only before the start;
     * refunds already made stay made, and people who were still registered are told it is back on.
     */
    public function decideRemovalAppeal(SeminarRemovalAppeal $appeal, User $moderator, bool $reinstate, string $note): void
    {
        abort_unless($moderator->isModerator(), 403);

        $seminar = Seminar::findOrFail($appeal->seminar_id);
        $appeal = $appeal->fresh();

        // A moderator does not decide an appeal about their own seminar (content moderation has the same rule).
        if ($seminar->host_id === $moderator->id) {
            throw ValidationException::withMessages(['appeal' => 'You cannot decide an appeal about your own seminar.']);
        }

        if ($appeal->status !== SeminarRemovalAppeal::OPEN) {
            throw ValidationException::withMessages(['appeal' => 'This appeal has already been decided.']);
        }

        $remover = ModerationAction::where('subject_type', $seminar->getMorphClass())->where('subject_id', $seminar->id)->where('action', ModerationAction::SEMINAR_REMOVED)->latest('id')->value('actor_id');

        if ($remover !== null && (int) $remover === $moderator->id && User::where('is_moderator', true)->count() > 1) {
            throw ValidationException::withMessages(['appeal' => 'A different moderator must decide an appeal against your own removal.']);
        }

        if ($reinstate && ! $seminar->starts_at->isFuture()) {
            throw ValidationException::withMessages(['appeal' => 'The seminar has already started, so it cannot be put back on.']);
        }

        DB::transaction(function () use ($appeal, $seminar, $moderator, $reinstate, $note) {
            $appeal->forceFill(['status' => $reinstate ? SeminarRemovalAppeal::REINSTATED : SeminarRemovalAppeal::DENIED, 'resolved_by' => $moderator->id, 'resolution_note' => mb_substr($note, 0, 500), 'resolved_at' => now()])->save();

            if ($reinstate) {
                $seminar->forceFill(['status' => Seminar::PUBLISHED, 'cancelled_at' => null, 'removed_at' => null, 'removed_reason' => null, 'removed_refunds' => null])->save();
            }
        });

        if ($reinstate) {
            $this->audience->tell(UserNotice::SEMINAR_REINSTATED, $seminar->fresh(), 'reinstated:'.$appeal->id);
        }

        $this->notices->record(UserNotice::SEMINAR_APPEAL_DECIDED, User::find($seminar->host_id), 'seminar', $seminar->id, 'seminar:'.$seminar->id.':appeal:'.$appeal->id);
        ModerationAction::record($seminar, $moderator, $reinstate ? ModerationAction::SEMINAR_REINSTATED : ModerationAction::SEMINAR_APPEAL_DENIED, $note);
    }

    /** A moderator bars a registered person from the seminar's room because of a report about them. They stay registered; they cannot get back in. */
    public function barFromRoom(Seminar $seminar, User $target, User $moderator, string $note): void
    {
        abort_unless($moderator->isModerator(), 403);

        DB::table('seminar_room_bans')->insertOrIgnore(['seminar_id' => $seminar->id, 'user_id' => $target->id, 'created_at' => now()]);
        app(P2pRoom::class)->remove($seminar, $target);

        if ($seminar->isRoom() && app(LiveKit::class)->configured()) {
            try {
                app(LiveKit::class)->remove($seminar, $target);
            } catch (\Throwable) {
                // The ban already stops a new entry pass; disconnecting someone who is in the room right now is best effort.
            }
        }

        ModerationAction::record($seminar, $moderator, ModerationAction::SEMINAR_PERSON_BARRED, $note);
    }

    public function dismissReport(SeminarReport $report, User $moderator, string $note): void
    {
        abort_unless($moderator->isModerator(), 403);

        // A report that was already decided (actioned by a removal, or dismissed) is not decided a second time.
        if ($report->fresh()?->status !== 'open') {
            throw ValidationException::withMessages(['reason' => 'This report has already been decided.']);
        }

        if (Seminar::whereKey($report->seminar_id)->value('host_id') === $moderator->id) {
            throw ValidationException::withMessages(['reason' => 'You cannot decide a report about your own seminar.']);
        }

        $report->forceFill(['status' => 'dismissed', 'resolved_by' => $moderator->id, 'resolution_note' => mb_substr($note, 0, 500), 'resolved_at' => now()])->save();

        $this->notices->record(UserNotice::SEMINAR_REPORT_DECIDED, User::find($report->reporter_id), 'seminar', $report->seminar_id, 'seminar:'.$report->seminar_id.':report:'.$report->id);
    }
}
