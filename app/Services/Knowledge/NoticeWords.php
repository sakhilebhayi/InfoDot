<?php

namespace App\Services\Knowledge;

use App\Models\Booking;
use App\Models\BusinessProcess;
use App\Models\Enquiry;
use App\Models\Gig;
use App\Models\ProcessRunStep;
use App\Models\Questions;
use App\Models\Seminar;
use App\Models\Solutions;
use App\Models\SupportEnquiry;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Booking\BookingActions;
use App\Services\Commercial\BillingNotices;
use App\Services\Platforms\PlatformNotices;
use App\Services\Processes\ProcessAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Laravel\Jetstream\Jetstream;

/**
 * Refactoring Phase 2f, from InAppNotices: the words of a notice. A notice holds no words; they are written here when the page is shown, from
 * what the reader may see now, so an item that was hidden, made private, deleted or that the reader may no longer open shows as "no longer
 * available", never as its title. Nothing private about the other person is ever part of a notice.
 */
final class NoticeWords
{
    /** @var array<string, array<int, Model|null>> subject type => id => the item (null: not visible or gone), filled by preload() */
    private array $preloaded = [];

    /**
     * One query per kind of subject for a whole page of notices, instead of one per notice. The same scoped queries as the single lookups, so
     * what a person may not see is still reported as gone.
     *
     * @param  iterable<UserNotice>  $notices
     */
    public function preload(iterable $notices): void
    {
        $ids = [];

        foreach ($notices as $n) {
            $ids[$n->subject_type][] = $n->subject_id;
        }

        $models = ['question' => Questions::class, 'solution' => Solutions::class, 'seminar' => Seminar::class];

        foreach ($ids as $type => $list) {
            if (! isset($models[$type])) {
                continue;
            }

            $found = $models[$type]::whereIn('id', array_unique($list))->get()->keyBy('id');

            foreach (array_unique($list) as $id) {
                $this->preloaded[$type][$id] = $found->get($id);
            }
        }
    }

    /** R-72 (E-08): the person a notice is for, once per request, so a title is shown only if they may read it. */
    private function recipientOf(UserNotice $notice): ?User
    {
        return $this->recipients[$notice->user_id] ??= User::find($notice->user_id);
    }

    /** @var array<int, User|null> */
    private array $recipients = [];

    private function subject(string $type, int $id): ?Model
    {
        if (isset($this->preloaded[$type]) && array_key_exists($id, $this->preloaded[$type])) {
            return $this->preloaded[$type][$id];
        }

        return match ($type) {
            'question' => Questions::find($id),
            'solution' => Solutions::find($id),
            'seminar' => Seminar::find($id),
            default => null,
        };
    }

    /**
     * What to show for one notice, from what the signed-in person may see now. `url` is null when the item cannot be opened, and `gone` is
     * set when the item is no longer there for this reader.
     *
     * Holds `text` and `url`, `gone` when the item is no longer there for this reader, and `actions` for an open invitation.
     *
     * @return array<string, mixed>
     */
    public function describe(UserNotice $notice): array
    {
        $gone = ['text' => $this->gone($notice->kind), 'url' => null, 'gone' => true];

        return match ($notice->subject_type) {
            'question' => $this->question($notice) ?? $gone,
            'solution' => $this->solution($notice) ?? $gone,
            'seminar' => $this->seminar($notice) ?? $gone,
            'business' => $this->businessNotice($notice) ?? $gone,
            'invitation' => $this->invitation($notice) ?? $gone,
            'enquiry' => $this->enquiry($notice) ?? $gone,
            'booking' => $this->booking($notice) ?? $gone,
            'gig' => $this->gig($notice) ?? $gone,
            'support' => $this->support($notice) ?? $gone,
            'process' => $this->process($notice) ?? $gone,
            default => $gone,
        };
    }

    /** @return array{text: string, url: string}|null */
    private function question(UserNotice $notice): ?array
    {
        $q = $this->subject('question', $notice->subject_id);

        return ! $q instanceof Questions || $q->isHidden() || ! $q->visibleTo($this->recipientOf($notice)) ? null : ['text' => $this->words($notice->kind, (string) $q->question), 'url' => route('questions.view', ['qid' => $q->id])];
    }

    /** @return array{text: string, url: string}|null */
    private function solution(UserNotice $notice): ?array
    {
        $s = $this->subject('solution', $notice->subject_id);

        return ! $s instanceof Solutions || $s->isHidden() || ! $s->visibleTo($this->recipientOf($notice)) ? null : ['text' => $this->words($notice->kind, (string) $s->solution_title), 'url' => route('solutions.view', ['id' => $s->id])];
    }

    /** A seminar while it is not a draft; a reminder adds when it starts. @return array{text: string, url: string}|null */
    private function seminar(UserNotice $notice): ?array
    {
        $sem = $this->subject('seminar', $notice->subject_id);

        if (! $sem instanceof Seminar || $sem->status === Seminar::DRAFT) {
            return null;
        }

        return ['text' => $this->words($notice->kind, (string) $sem->title, $sem).($notice->kind === UserNotice::SEMINAR_REMINDER ? ' Starts '.$sem->starts_at->copy()->timezone(config('app.display_timezone'))->format('j M, H:i').'.' : ''), 'url' => route('seminars.show', ['seminar' => $sem->id])];
    }

    /** A notice about a business, read only by someone who may still read it. @return array{text: string, url: ?string}|null */
    private function businessNotice(UserNotice $notice): ?array
    {
        $team = Team::find($notice->subject_id);

        if ($team === null) {
            return null;
        }

        // A person who has left the company no longer reads its name and standing on an old notice.
        if (in_array($notice->kind, UserNotice::MEMBERS_ONLY, true)) {
            $viewer = (int) auth()->id() === (int) $notice->user_id ? auth()->user() : $notice->user;

            if ($viewer === null || ! $viewer->belongsToTeam($team)) {
                return null;
            }
        }

        return $this->business($notice, $team);
    }

    /**
     * Verification notices (R-29) and the other notices about a business. The status at the time is carried in the reference
     * ("bv:{id}:{status}:…"), so an old notice keeps saying what happened then.
     *
     * @return array{text: string, url: ?string}
     */
    private function business(UserNotice $notice, Team $team): array
    {
        [, $id, $status] = array_pad(explode(':', $notice->ref), 3, null);
        $name = '“'.Str::limit($team->name, 60, '…', true).'”';

        return match ($notice->kind) {
            // R-50. The reference carries the platform and what happened: "pe:{event}:{platform}:{type}".
            UserNotice::PLATFORM_ENTITLEMENT => PlatformNotices::describe($notice->ref, $team, $name),
            // Commercial readiness C5: billing news about the company's licences.
            UserNotice::LICENCE_BILLING => BillingNotices::describe($notice->ref, $team, $name),
            UserNotice::BUSINESS_OWNERSHIP => $this->ownership($notice, $team, $name),
            UserNotice::BUSINESS_TRUST_QUEUE => $this->trustQueue($notice, $name),
            UserNotice::BUSINESS_REPORT_DECIDED => $this->reportDecided($notice, $name),
            UserNotice::BUSINESS_STANDING => $this->standing($notice, $team, $name),
            // R-29 Part C. The other account is never named in the verified business's notice.
            UserNotice::IDENTITY_CONFLICT => [
                'text' => "A business account shares identity details with verified $name ($status match). It needs a reviewer.",
                'url' => route('moderation.identity.show', ['conflict' => (int) $id]),
            ],
            UserNotice::IDENTITY_ALERT => [
                'text' => "Another account on InfoDot shares identity details with $name. InfoDot is looking into it; you can add what you know on the verification page.",
                'url' => route('business.verification', $team).'#identity',
            ],
            UserNotice::RELATIONSHIP_REQUEST => ['text' => "A business asked $name to confirm it is related (branch, franchise, representative…). Confirm or decline it on the verification page.", 'url' => route('business.verification', $team).'#linked'],
            UserNotice::RELATIONSHIP_DECIDED => ['text' => "{$name}’s request to be linked to a verified business was ".($status === 'confirmed' ? 'confirmed.' : 'declined.'), 'url' => route('business.verification', $team).'#linked'],
            UserNotice::VERIFICATION_QUEUE => [
                'text' => $status === 'under_review'
                    ? "$name changed identity details it was verified with. Its badge is off until a reviewer confirms the new details."
                    : "$name is waiting for a business verification review.",
                'url' => route('moderation.verifications.show', ['verification' => (int) $id]),
            ],
            default => ['text' => $this->verification($notice->kind, $status, $name), 'url' => route('business.verification', $team)],
        };
    }

    /**
     * R-49. The reference says which side the reader is on: "own:{team}:owner:…" or "own:{team}:{role they now hold}:…".
     *
     * @return array{text: string, url: string}
     */
    private function ownership(UserNotice $notice, Team $team, string $name): array
    {
        [, , $side] = array_pad(explode(':', $notice->ref), 3, null);
        $role = mb_strtolower(Jetstream::findRole((string) $side)->name ?? 'member');

        return [
            'text' => $side === 'owner'
                ? "You are now the owner of $name. Licences, ownership and deleting the company are yours to decide."
                : "You transferred ownership of $name. You are still in the company as $role.",
            'url' => route('teams.show', $team->getKey()),
        ];
    }

    /**
     * R-33 Phase 4a. Reviewers see what is waiting; the reporter learns only whether action was taken (reportDecided); the business is pointed
     * at its standing page, where the explanation is (standing).
     *
     * @return array{text: string, url: string}
     */
    private function trustQueue(UserNotice $notice, string $name): array
    {
        [, $what, $itemId] = array_pad(explode(':', $notice->ref), 3, null);

        return match ($what) {
            'appeal' => ['text' => "$name appealed a decision about it. It needs a reviewer who did not make that decision.", 'url' => route('moderation.trust.appeal', ['appeal' => (int) $itemId])],
            'feature' => ['text' => "$name asked to be featured in the directory.", 'url' => route('moderation.trust').'#featured'],
            default => ['text' => "Someone reported $name. It needs a reviewer.", 'url' => route('moderation.trust.report', ['report' => (int) $itemId])],
        };
    }

    /** @return array{text: string, url: null} */
    private function reportDecided(UserNotice $notice, string $name): array
    {
        [, , $outcome] = array_pad(explode(':', $notice->ref), 3, null);

        return ['text' => "Your report about $name was reviewed. ".($outcome === 'actioned' ? 'InfoDot acted on it.' : 'InfoDot found no problem it could act on.').' Thank you for raising it.', 'url' => null];
    }

    /** @return array{text: string, url: string} */
    private function standing(UserNotice $notice, Team $team, string $name): array
    {
        $parts = explode(':', $notice->ref);
        if (($parts[1] ?? '') === 'feature') {
            $text = match ($parts[3] ?? '') {
                'active' => "$name is featured in the directory. The dates are on its profile page.",
                'declined' => "The request to feature $name was declined. The reason is on its profile page.",
                default => "{$name}’s featured placement has ended.",
            };

            return ['text' => $text, 'url' => route('business.edit', $team).'#featured'];
        }

        $text = match (true) {
            ($parts[1] ?? '') === 'appeal' => 'A reviewer decided the appeal for '.$name.': '.(($parts[3] ?? '') === 'upheld' ? 'upheld.' : 'not upheld.'),
            ($parts[3] ?? '') === 'restricted' => "InfoDot is reviewing $name and has taken it out of the directory meanwhile. The reason, and how to respond, are on its standing page.",
            ($parts[3] ?? '') === 'concluded' => "InfoDot finished reviewing $name. The outcome is on its standing page.",
            ($parts[3] ?? '') === 'lifted' => "$name is back in the directory.",
            default => "InfoDot wrote to $name about a review. Read it on its standing page.",
        };

        return ['text' => $text, 'url' => route('business.standing', $team)];
    }

    /** The verification and renewal words, from the status the notice was written with. */
    private function verification(string $kind, ?string $status, string $name): string
    {
        return $kind === UserNotice::BUSINESS_VERIFICATION_RENEWAL
            ? "InfoDot verification of $name lapses soon. Renew it from the verification page so the badge stays."
            : match ($status) {
                'verified' => "InfoDot verified $name. The badge is on the business page.",
                'info_required' => "InfoDot needs more information to verify $name. What is needed is on the verification page.",
                'rejected' => "The verification application for $name was not approved. The reason is on the verification page.",
                'under_review' => "$name changed details it was verified with, so its badge is off until InfoDot confirms them.",
                'suspended' => "InfoDot suspended the verification of $name. The reason is on the verification page.",
                'revoked' => "InfoDot withdrew the verification of $name. The reason is on the verification page.",
                'expired' => "InfoDot verification of $name has lapsed. Apply again to renew it.",
                default => "There is news about the verification of $name.",
            };
    }

    /**
     * A company invitation (R-64 phase 6). It is shown, with Accept and Decline, only while the invitation is still open and was sent to the address of the
     * person reading; otherwise the notice says it is no longer open and offers nothing.
     *
     * @return array{text: string, url: ?string, actions?: list<array{key: string, label: string}>}|null
     */
    private function invitation(UserNotice $notice): ?array
    {
        $invitation = TeamInvitation::with('team:id,name')->find($notice->subject_id);
        $viewer = (int) auth()->id() === (int) $notice->user_id ? auth()->user() : $notice->user;

        if ($invitation === null || $invitation->isExpired() || $viewer === null || ! self::invitationIsFor($invitation, $viewer)) {
            return null;
        }

        $role = mb_strtolower((string) (Jetstream::findRole((string) $invitation->role)->name ?? 'member'));

        return [
            'text' => 'You have been invited to join “'.Str::limit((string) $invitation->team->name, 60, '…', true).'” as '.$role.'.',
            'url' => null,
            'actions' => [['key' => 'accept', 'label' => 'Accept'], ['key' => 'decline', 'label' => 'Decline']],
        ];
    }

    /** An invitation belongs to whoever owns the address it was sent to, and only once that address is confirmed. */
    public static function invitationIsFor(TeamInvitation $invitation, User $user): bool
    {
        return $user->email_verified_at !== null && mb_strtolower((string) $user->email) === mb_strtolower((string) $invitation->email);
    }

    /**
     * Inbox notices (R-33). Written for whichever side the reader is on, and only while they may
     * still open the conversation; the message's words are never part of a notice.
     *
     * @return array{text: string, url: string}|null
     */
    private function enquiry(UserNotice $notice): ?array
    {
        $enquiry = Enquiry::with(['team', 'customer'])->find($notice->subject_id);
        $reader = $notice->user;

        if ($enquiry === null || $enquiry->team === null || $reader === null) {
            return null;
        }

        $subject = '“'.Str::limit($enquiry->subject, 70, '…', true).'”';
        $business = Str::limit($enquiry->team->name, 60, '…', true);

        if ($enquiry->isHandler($reader)) {
            $who = $enquiry->customer->name ?? 'A former InfoDot user';
            $text = match ($notice->kind) {
                UserNotice::ENQUIRY_RECEIVED => "New enquiry for $business from $who: $subject.",
                UserNotice::ENQUIRY_REPLY => "$who replied to $subject.",
                UserNotice::ENQUIRY_ASSIGNED => "The enquiry $subject for $business is now yours.",
                UserNotice::ENQUIRY_FOLLOW_UP => "Today is the follow-up date for $subject.",
                default => "There is news on $subject.",
            };

            return ['text' => $text, 'url' => route('business.inbox.show', [$enquiry->team, $enquiry])];
        }

        if ($enquiry->isCustomer($reader)) {
            return ['text' => $notice->kind === UserNotice::ENQUIRY_RESOLVED ? "$business marked your request $subject as resolved. Say whether it was." : "$business replied to your enquiry $subject.", 'url' => route('inbox.show', $enquiry)];
        }

        return null;
    }

    /**
     * Appointment notices (R-63). Written for whichever side the reader is on, and only while they may still open the booking: the customer who booked it, or
     * the business people who may act on it. Time is the business's own, with its zone named; nothing about the customer is part of a notice.
     *
     * @return array{text: string, url: string}|null
     */
    private function booking(UserNotice $notice): ?array
    {
        $booking = Booking::with(['team', 'appointmentType'])->find($notice->subject_id);
        $reader = $notice->user;

        if ($booking === null || $booking->team === null || $booking->appointmentType === null || $reader === null) {
            return null;
        }

        $zone = $booking->team->bookingSetting?->zone() ?? new \DateTimeZone('Africa/Johannesburg');
        $when = $booking->starts_at->copy()->setTimezone($zone)->format('D j M, H:i').' ('.$zone->getName().')';
        $business = Str::limit($booking->team->name, 60, '…', true);
        $type = '“'.Str::limit($booking->appointmentType->name, 60, '…', true).'”';

        if ($booking->customer_user_id !== null && (int) $booking->customer_user_id === (int) $reader->getKey()) {
            $text = match ($notice->kind) {
                UserNotice::BOOKING_SUBMITTED => "Your request to $business for $type on $when is waiting for them to confirm.",
                UserNotice::BOOKING_CONFIRMED => "$business confirmed your $type on $when.",
                UserNotice::BOOKING_REJECTED => "$business could not take your request for $type on $when.",
                UserNotice::BOOKING_CANCELLED => "$business cancelled your $type on $when.",
                UserNotice::BOOKING_RESCHEDULED => "$business moved your $type to $when.",
                UserNotice::BOOKING_RESCHEDULE_DECLINED => "$business kept your $type at $when; it could not be moved.",
                UserNotice::BOOKING_EXPIRED => "$business did not answer your request for $type on $when in time.",
                UserNotice::BOOKING_REMINDER => "Reminder: $type with $business, $when.",
                default => "There is news on your $type with $business.",
            };

            return ['text' => $text, 'url' => route('my-bookings.show', $booking->reference)];
        }

        if (BookingActions::canManage($reader, $booking)) {
            $text = match ($notice->kind) {
                UserNotice::BOOKING_RECEIVED => str_contains($notice->ref, ':assigned:') ? "The appointment $type on $when is now yours." : "New booking request for $business, $type, $when.",
                UserNotice::BOOKING_CANCELLED => "The customer cancelled $type on $when.",
                UserNotice::BOOKING_RESCHEDULE_REQUESTED => "The customer asked to move $type on $when.",
                UserNotice::BOOKING_REMINDER => "Reminder: $type, $when.",
                default => "There is news on the appointment $type, $when.",
            };

            return ['text' => $text, 'url' => route('business.appointments.show', [$booking->team, $booking])];
        }

        return null;
    }

    /**
     * A gig (R-76 P1). The words name the gig and the business, never the other person, and point to the gig's own page (or the moderators' queue).
     *
     * @return array{text: string, url: ?string}|null
     */
    private function gig(UserNotice $notice): ?array
    {
        $gig = Gig::with('team:id,name')->find($notice->subject_id);

        if ($gig === null || $gig->team === null) {
            return null;
        }

        $title = '“'.Str::limit((string) $gig->title, 70, '…', true).'”';
        $business = Str::limit((string) $gig->team->name, 60, '…', true);
        $paid = Gig::money((int) $gig->release_cents);

        $text = match ($notice->kind) {
            UserNotice::GIG_APPLICATION => "Someone applied for your gig $title.",
            UserNotice::GIG_CHOSEN => "$business chose you for $title. Work starts once their payment is held.",
            UserNotice::GIG_PAID => "The payment for $title is held. You can start the work.",
            UserNotice::GIG_DELIVERED => "Work was handed in for $title. Accept it or ask for changes.",
            UserNotice::GIG_CHANGES => "$business asked for changes to $title.",
            UserNotice::GIG_COMPLETED => "$title is completed. $paid is on its way to the earner.",
            UserNotice::GIG_PAID_OUT => "$paid for $title has been paid into your bank account.",
            UserNotice::GIG_PAYOUT_FAILED => "The payment for $title could not reach your bank account. Check your payout details.",
            UserNotice::GIG_DISPUTED => "A review was opened on $title. A moderator will decide how the held payment is shared.",
            UserNotice::GIG_DISPUTE_DECIDED => "The review of $title has been decided.",
            UserNotice::GIG_CANCELLED => "$title was cancelled. Any held payment goes back to the business.",
            UserNotice::GIG_QUEUE => "A gig needs a moderator: $title.",
            default => "There is news on the gig $title.",
        };

        return ['text' => $text, 'url' => $notice->kind === UserNotice::GIG_QUEUE ? route('moderation.gigs') : route('gigs.show', $gig)];
    }

    /**
     * Support desk notices. Only the reference and the team or status appear, never the message or a name. The person's notices open their own
     * enquiry; staff notices open the desk, and are shown only while the reader may still use it.
     *
     * @return array{text: string, url: string}|null
     */
    private function support(UserNotice $notice): ?array
    {
        $enquiry = SupportEnquiry::find($notice->subject_id);
        $reader = $this->recipientOf($notice);

        if ($enquiry === null || $reader === null) {
            return null;
        }

        $ref = $enquiry->reference;
        $staffKinds = [UserNotice::SUPPORT_NEW, UserNotice::SUPPORT_PERSON_REPLIED, UserNotice::SUPPORT_ASSIGNED];

        if (in_array($notice->kind, $staffKinds, true)) {
            if (! $reader->isPlatformAdmin()) {
                return null;
            }
            $text = match ($notice->kind) {
                UserNotice::SUPPORT_NEW => "New enquiry $ref for {$enquiry->teamLabel()}.",
                UserNotice::SUPPORT_PERSON_REPLIED => "The person replied on enquiry $ref.",
                default => "Enquiry $ref was assigned to you.",
            };

            return ['text' => $text, 'url' => route('admin.support.show', $enquiry)];
        }

        $text = match ($notice->kind) {
            UserNotice::SUPPORT_REPLY => "InfoDot replied to your enquiry $ref.",
            UserNotice::SUPPORT_STATUS => "Your enquiry $ref is now: ".mb_strtolower($enquiry->statusLabel()).'.',
            default => "We received your enquiry $ref. It has gone to {$enquiry->teamLabel()}.",
        };

        return ['text' => $text, 'url' => route('support.show', $enquiry)];
    }

    /**
     * Knowledge to execution, Phase 1. Shown only while the reader may still see the process (they are still in the business, and a
     * draft is still theirs to see); the words name the process as it is called now.
     *
     * @return array{text: string, url: ?string}|null
     */
    private function process(UserNotice $notice): ?array
    {
        $process = BusinessProcess::with('team')->find($notice->subject_id);
        $viewer = (int) auth()->id() === (int) $notice->user_id ? auth()->user() : $notice->user;

        if ($process === null || $viewer === null || ! app(ProcessAccess::class)->canView($viewer, $process)) {
            return null;
        }

        $name = '“'.Str::limit($process->name, 80, '…', true).'”';
        $page = route('business.processes.show', [$process->team, $process]);

        if ($notice->kind === UserNotice::PROCESS_SIGN_OFF_WANTED) {
            $step = $this->stepOf($notice, $process);

            if ($step === null) {
                return null;
            }

            return ['text' => 'The step “'.Str::limit($step->title, 60, '…', true)."” in $name is ready for your sign-off.", 'url' => route('business.processes.run', [$process->team, $step->run]).'#step-'.$step->position];
        }

        if ($notice->kind === UserNotice::PROCESS_STEP_ASSIGNED) {
            $step = $this->stepOf($notice, $process);

            if ($step === null) {
                return null;
            }

            return ['text' => 'You were given the step “'.Str::limit($step->title, 60, '…', true)."” in $name".($step->due_on ? ', due '.$step->due_on->format('j M') : '').'.', 'url' => route('business.processes.run', [$process->team, $step->run])];
        }

        return match ($notice->kind) {
            UserNotice::PROCESS_APPROVAL_WANTED => ['text' => "A new version of the process $name is waiting for your approval.", 'url' => route('business.processes.draft', [$process->team, $process])],
            UserNotice::PROCESS_APPROVED => ['text' => "Your version of the process $name was approved and is now the one in use.", 'url' => $page],
            UserNotice::PROCESS_REVIEW_DUE => ['text' => "The process $name is due for review. Check it still describes how the work is done.", 'url' => $page],
            default => null,
        };
    }

    /** The run step a process notice names ("ps:{step}:…" or "so:{step}:…"), only when it belongs to this process. */
    private function stepOf(UserNotice $notice, BusinessProcess $process): ?ProcessRunStep
    {
        [, $stepId] = array_pad(explode(':', $notice->ref), 2, null);
        $step = ProcessRunStep::with('run')->find((int) $stepId);

        return $step === null || (int) $step->run->process_id !== (int) $process->id ? null : $step;
    }

    /** The short plate shown beside a notice: what kind of thing happened. */
    public static function label(string $kind): string
    {
        return match ($kind) {
            UserNotice::ANSWER_RECEIVED => 'Answer',
            UserNotice::COMMENT_RECEIVED => 'Comment',
            UserNotice::ANSWER_ACCEPTED => 'Accepted',
            UserNotice::SOLUTION_VERIFIED => 'Verified',
            UserNotice::KNOWLEDGE_REUSED => 'Library',
            UserNotice::SOLUTION_CONFIRMED => 'Tried it',
            UserNotice::MENTIONED => 'Mention',
            UserNotice::SOLUTION_RECOMMENDED => 'Recommended',
            UserNotice::IMPROVEMENT_PROPOSED, UserNotice::IMPROVEMENT_APPROVED, UserNotice::IMPROVEMENT_REJECTED, UserNotice::IMPROVEMENT_CLARIFY => 'Improvement',
            UserNotice::PROCESS_STEP_ASSIGNED, UserNotice::PROCESS_APPROVAL_WANTED, UserNotice::PROCESS_APPROVED, UserNotice::PROCESS_REVIEW_DUE, UserNotice::PROCESS_SIGN_OFF_WANTED => 'A notice about a business process that is no longer available to you.',
            UserNotice::SEMINAR_REMINDER, UserNotice::SEMINAR_CHANGED, UserNotice::SEMINAR_CANCELLED, UserNotice::SEMINAR_SPOT_OPEN, UserNotice::SEMINAR_REFUNDED, UserNotice::SEMINAR_DISPUTE, UserNotice::SEMINAR_LINK_BROKEN, UserNotice::SEMINAR_DEBT_OPENED, UserNotice::SEMINAR_DEBT_CLEARED, UserNotice::SEMINAR_DEBT_REOPENED, UserNotice::SEMINAR_DEBT_WRITTEN_OFF, UserNotice::SEMINAR_REMOVED, UserNotice::SEMINAR_REINSTATED, UserNotice::SEMINAR_APPEAL_DECIDED, UserNotice::SEMINAR_REPORT_DECIDED => 'Seminar',
            UserNotice::BUSINESS_VERIFICATION, UserNotice::BUSINESS_VERIFICATION_RENEWAL, UserNotice::VERIFICATION_QUEUE => 'Verification',
            UserNotice::IDENTITY_CONFLICT, UserNotice::IDENTITY_ALERT => 'Identity',
            UserNotice::RELATIONSHIP_REQUEST, UserNotice::RELATIONSHIP_DECIDED => 'Linked business',
            UserNotice::ENQUIRY_RECEIVED, UserNotice::ENQUIRY_REPLY, UserNotice::ENQUIRY_ASSIGNED, UserNotice::ENQUIRY_FOLLOW_UP, UserNotice::ENQUIRY_RESOLVED => 'Inbox',
            UserNotice::BUSINESS_TRUST_QUEUE, UserNotice::BUSINESS_REPORT_DECIDED, UserNotice::BUSINESS_STANDING => 'Business review',
            UserNotice::BOOKING_RECEIVED, UserNotice::BOOKING_SUBMITTED, UserNotice::BOOKING_CONFIRMED, UserNotice::BOOKING_REJECTED, UserNotice::BOOKING_CANCELLED, UserNotice::BOOKING_RESCHEDULED, UserNotice::BOOKING_RESCHEDULE_REQUESTED, UserNotice::BOOKING_RESCHEDULE_DECLINED, UserNotice::BOOKING_EXPIRED, UserNotice::BOOKING_REMINDER => 'Bookings',
            UserNotice::BUSINESS_OWNERSHIP => 'Ownership',
            UserNotice::TEAM_INVITATION => 'Invitation',
            UserNotice::PLATFORM_ENTITLEMENT => 'Platforms',
            default => 'Update',
        };
    }

    private function words(string $kind, string $title, ?Seminar $seminar = null): string
    {
        $title = '“'.Str::limit(trim($title), 90, '…', true).'”';

        return match ($kind) {
            UserNotice::ANSWER_RECEIVED => "Someone answered your question $title.",
            UserNotice::ANSWER_ACCEPTED => "Your answer to $title was accepted as the solution.",
            UserNotice::SOLUTION_VERIFIED => "Your solution $title was verified by a moderator.",
            UserNotice::KNOWLEDGE_REUSED => "Your work on $title was added to the knowledge library.",
            UserNotice::COMMENT_RECEIVED => "Someone commented on $title. They may be asking for more detail.",
            UserNotice::SOLUTION_CONFIRMED => "Someone tried your solution $title in practice and confirmed it worked for them.",
            UserNotice::MENTIONED => "You were mentioned on $title because someone thinks you have the experience to help.",
            UserNotice::SOLUTION_RECOMMENDED => "Your solution $title was recommended as an answer to a question.",
            UserNotice::IMPROVEMENT_PROPOSED => "Someone proposed an improvement to your solution $title. Review it on the solution page. Nothing changes until you approve it.",
            UserNotice::IMPROVEMENT_APPROVED => "Your proposed improvement to $title was approved and is now part of the solution, credited to you.",
            UserNotice::IMPROVEMENT_REJECTED => "Your proposed improvement to $title was not taken up. The author's note, if any, is on the solution page.",
            UserNotice::IMPROVEMENT_CLARIFY => "The author of $title asked you to clarify your proposed improvement. Their question is on the solution page.",
            default => $this->seminarWords($kind, $title, $seminar),
        };
    }

    /** The sentence for a seminar notice, which may depend on how the seminar was removed; any other kind gets the general sentence. */
    private function seminarWords(string $kind, string $title, ?Seminar $seminar): string
    {
        return match ($kind) {
            UserNotice::SEMINAR_REMINDER => "Reminder: you registered for the seminar $title.",
            UserNotice::SEMINAR_CANCELLED => $seminar?->removed_at
                ? "The seminar $title was removed by a moderator. If you paid for a ticket and you are due a refund, we will tell you when it is made."
                : "The seminar $title was cancelled by its host. If you paid for a ticket, it is being refunded in full.",
            UserNotice::SEMINAR_CHANGED => "The host changed the time of the seminar $title.",
            UserNotice::SEMINAR_SPOT_OPEN => "A place opened and you are now registered for the seminar $title.",
            UserNotice::SEMINAR_REFUNDED => "Your ticket for the seminar $title was refunded. It can take a few days to show on your statement.",
            UserNotice::SEMINAR_DISPUTE => "A ticket for your seminar $title was disputed with the card issuer. We will tell you the outcome.",
            UserNotice::SEMINAR_DEBT_OPENED => "A chargeback on a ticket for your seminar $title was lost, so you now owe InfoDot an amount. It is taken only from your share of future tickets, never more than half of your share of any ticket. See what you owe on the page where you set up payouts.",
            UserNotice::SEMINAR_DEBT_CLEARED => "What you owed InfoDot after a lost chargeback on your seminar $title has been paid off. Nothing more is taken.",
            UserNotice::SEMINAR_DEBT_REOPENED => "A refund on a ticket meant part of what was taken for a lost chargeback (seminar $title) was given back, so some of it is owed again.",
            UserNotice::SEMINAR_DEBT_WRITTEN_OFF => "InfoDot wrote off what was still owed after a lost chargeback on your seminar $title. Nothing more is taken for it.",
            UserNotice::SEMINAR_REMOVED => "A moderator removed your seminar $title. ".match ($seminar?->removed_refunds) {
                'complainants' => 'Tickets are being refunded to the people who reported it.',
                'none' => 'The seminar had already taken place, so tickets were not refunded.',
                default => 'Anyone who paid is being refunded in full.',
            }.' If you think this was a mistake, you can appeal once on the seminar page.',
            UserNotice::SEMINAR_REINSTATED => "The seminar $title was removed but is back on. You are still registered if you were before. Tickets that were already refunded stay refunded.",
            UserNotice::SEMINAR_REPORT_DECIDED => "A moderator looked at your report about the seminar $title. ".($seminar?->removed_at ? 'The seminar was removed.' : 'No action was taken.'),
            UserNotice::SEMINAR_APPEAL_DECIDED => "A different moderator looked at your appeal about the seminar $title. The answer and its reason are on the seminar page.",
            UserNotice::SEMINAR_LINK_BROKEN => "Someone could not open the meeting link for your seminar $title. Please check it and fix it before the start.",
            default => 'Something happened to your work.',
        };
    }

    private function gone(string $kind): string
    {
        return match ($kind) {
            UserNotice::ANSWER_RECEIVED => 'Someone answered a question of yours that is no longer available.',
            UserNotice::ANSWER_ACCEPTED => 'One of your answers was accepted, on a question that is no longer available.',
            UserNotice::SOLUTION_VERIFIED => 'A solution of yours was verified; it is no longer available.',
            UserNotice::KNOWLEDGE_REUSED => 'Some of your work was added to the knowledge library; it is no longer available.',
            UserNotice::COMMENT_RECEIVED => 'Someone commented on something of yours that is no longer available.',
            UserNotice::SUPPORT_RECEIVED, UserNotice::SUPPORT_REPLY, UserNotice::SUPPORT_STATUS, UserNotice::SUPPORT_NEW, UserNotice::SUPPORT_PERSON_REPLIED, UserNotice::SUPPORT_ASSIGNED => 'A support enquiry that is no longer available.',
            UserNotice::SEMINAR_REMINDER, UserNotice::SEMINAR_CHANGED, UserNotice::SEMINAR_CANCELLED, UserNotice::SEMINAR_SPOT_OPEN, UserNotice::SEMINAR_REFUNDED, UserNotice::SEMINAR_DISPUTE, UserNotice::SEMINAR_LINK_BROKEN, UserNotice::SEMINAR_DEBT_OPENED, UserNotice::SEMINAR_DEBT_CLEARED, UserNotice::SEMINAR_DEBT_REOPENED, UserNotice::SEMINAR_DEBT_WRITTEN_OFF, UserNotice::SEMINAR_REMOVED, UserNotice::SEMINAR_REINSTATED, UserNotice::SEMINAR_APPEAL_DECIDED, UserNotice::SEMINAR_REPORT_DECIDED => 'A seminar notice that is no longer available.',
            default => 'Something happened to your work that is no longer available.',
        };
    }
}
