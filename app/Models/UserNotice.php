<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing that happened to a person's work. Holds no text and no other person's name; see the migration. */
class UserNotice extends Model
{
    public const ANSWER_RECEIVED = 'answer_received';

    public const ANSWER_ACCEPTED = 'answer_accepted';

    public const SOLUTION_VERIFIED = 'solution_verified';

    public const KNOWLEDGE_REUSED = 'knowledge_reused';

    public const COMMENT_RECEIVED = 'comment_received';

    public const SOLUTION_CONFIRMED = 'solution_confirmed';

    public const MENTIONED = 'mentioned';

    public const SOLUTION_RECOMMENDED = 'solution_recommended';

    public const IMPROVEMENT_PROPOSED = 'improvement_proposed';

    public const IMPROVEMENT_APPROVED = 'improvement_approved';

    public const IMPROVEMENT_REJECTED = 'improvement_rejected';

    public const IMPROVEMENT_CLARIFY = 'improvement_clarify';

    public const SEMINAR_REMINDER = 'seminar_reminder';

    public const SEMINAR_CANCELLED = 'seminar_cancelled';

    public const SEMINAR_CHANGED = 'seminar_changed';

    public const SEMINAR_SPOT_OPEN = 'seminar_spot_open';

    public const SEMINAR_REFUNDED = 'seminar_refunded';

    public const SEMINAR_DISPUTE = 'seminar_dispute';

    public const SEMINAR_LINK_BROKEN = 'seminar_link_broken';

    public const SEMINAR_DEBT_OPENED = 'seminar_debt_opened';

    public const SEMINAR_DEBT_CLEARED = 'seminar_debt_cleared';

    public const SEMINAR_DEBT_REOPENED = 'seminar_debt_reopened';

    public const SEMINAR_DEBT_WRITTEN_OFF = 'seminar_debt_written_off';

    public const SEMINAR_REMOVED = 'seminar_removed';

    public const SEMINAR_REINSTATED = 'seminar_reinstated';

    public const SEMINAR_APPEAL_DECIDED = 'seminar_appeal_decided';

    public const SEMINAR_REPORT_DECIDED = 'seminar_report_decided';

    /** R-29: a decision or change on the business's verification; the status is carried in `ref`. */
    public const BUSINESS_VERIFICATION = 'business_verification';

    public const BUSINESS_VERIFICATION_RENEWAL = 'business_verification_renewal';

    /** R-29: for reviewers — an application arrived, came back, or a verified identity changed. */
    public const VERIFICATION_QUEUE = 'verification_queue';

    /** R-29 Part C: reviewers — an account's details match a verified business. */
    public const IDENTITY_CONFLICT = 'identity_conflict';

    /** R-29 Part C: the verified business — another account shares its identity details. */
    public const IDENTITY_ALERT = 'identity_alert';

    public const RELATIONSHIP_REQUEST = 'relationship_request';

    public const RELATIONSHIP_DECIDED = 'relationship_decided';

    /** R-33: the InfoDot Inbox — a new enquiry, a reply, an enquiry given to you, a follow-up date reached. */
    public const ENQUIRY_RECEIVED = 'enquiry_received';

    public const ENQUIRY_REPLY = 'enquiry_reply';

    public const ENQUIRY_ASSIGNED = 'enquiry_assigned';

    public const ENQUIRY_FOLLOW_UP = 'enquiry_follow_up';

    /** R7: the business marked a support request resolved, and asks the customer whether it was. */
    public const ENQUIRY_RESOLVED = 'enquiry_resolved';

    /** R-33 Phase 4a: reviewers — a business report or appeal is waiting. */
    public const BUSINESS_TRUST_QUEUE = 'business_trust_queue';

    /** The person who reported a business — their report was reviewed. */
    public const BUSINESS_REPORT_DECIDED = 'business_report_decided';

    /** The business — an investigation was opened, changed or concluded, or an appeal decided. */
    public const BUSINESS_STANDING = 'business_standing';

    /** R-49: ownership of a business was transferred; which side the reader is on is carried in `ref`. */
    public const BUSINESS_OWNERSHIP = 'business_ownership';

    /** R-50: a platform was switched on, switched off, granted, suspended or restored for the company the reader runs. `ref` is "pe:{event}:{platform}:{type}". */
    public const PLATFORM_ENTITLEMENT = 'platform_entitlement';

    /** Commercial readiness C5: a licence payment received, a renewal paid or a cancellation (reference "lb:{type}:{batch}:{event}"). */
    public const LICENCE_BILLING = 'licence_billing';

    /** R-64 phase 6: you were invited to join a company. The invitation is the subject; the notice carries Accept and Decline. */
    public const TEAM_INVITATION = 'team_invitation';

    /**
     * R-63: appointment booking. For the business (a booking arrived, was cancelled by the customer, a move was asked for, one is coming up) and for the
     * customer (it was sent, confirmed, rejected, cancelled by the business, moved, the move declined, it expired unanswered, one is coming up).
     * The booking is the subject; `ref` carries the event and, for a reminder, the lead time.
     */
    public const BOOKING_RECEIVED = 'booking_received';

    public const BOOKING_SUBMITTED = 'booking_submitted';

    public const BOOKING_CONFIRMED = 'booking_confirmed';

    public const BOOKING_REJECTED = 'booking_rejected';

    public const BOOKING_CANCELLED = 'booking_cancelled';

    public const BOOKING_RESCHEDULED = 'booking_rescheduled';

    public const BOOKING_RESCHEDULE_REQUESTED = 'booking_reschedule_requested';

    public const BOOKING_RESCHEDULE_DECLINED = 'booking_reschedule_declined';

    public const BOOKING_EXPIRED = 'booking_expired';

    public const BOOKING_REMINDER = 'booking_reminder';

    /** R-76 P1, the gig board: one kind per thing that happened to a gig; the gig is the subject. */
    public const GIG_APPLICATION = 'gig_application';

    public const GIG_CHOSEN = 'gig_chosen';

    public const GIG_PAID = 'gig_paid';

    public const GIG_DELIVERED = 'gig_delivered';

    public const GIG_CHANGES = 'gig_changes';

    public const GIG_COMPLETED = 'gig_completed';

    public const GIG_PAID_OUT = 'gig_paid_out';

    public const GIG_PAYOUT_FAILED = 'gig_payout_failed';

    public const GIG_DISPUTED = 'gig_disputed';

    public const GIG_DISPUTE_DECIDED = 'gig_dispute_decided';

    public const GIG_CANCELLED = 'gig_cancelled';

    public const GIG_QUEUE = 'gig_queue';

    /** The support desk (the contact page): the person's side (we have it, InfoDot replied, its status changed) and staff's side (new, replied, assigned). */
    public const SUPPORT_RECEIVED = 'support_received';

    public const SUPPORT_REPLY = 'support_reply';

    public const SUPPORT_STATUS = 'support_status';

    public const SUPPORT_NEW = 'support_new';

    public const SUPPORT_PERSON_REPLIED = 'support_person_replied';

    public const SUPPORT_ASSIGNED = 'support_assigned';

    /**
     * Knowledge to execution, Phase 1: a business's processes. The process is the subject; `ref` says what happened: a step given to
     * you ("ps:{step}:{you}"), a draft waiting for approval ("pa:{version}"), your draft approved ("pv:{version}"), a review due
     * ("pr:{process}:{date}"), a step put to you for sign-off ("so:{step}:{you}").
     */
    public const PROCESS_STEP_ASSIGNED = 'process_step_assigned';

    public const PROCESS_APPROVAL_WANTED = 'process_approval_wanted';

    public const PROCESS_APPROVED = 'process_approved';

    public const PROCESS_REVIEW_DUE = 'process_review_due';

    public const PROCESS_SIGN_OFF_WANTED = 'process_sign_off_wanted';

    public const PROCESS_KINDS = [self::PROCESS_STEP_ASSIGNED, self::PROCESS_APPROVAL_WANTED, self::PROCESS_APPROVED, self::PROCESS_REVIEW_DUE, self::PROCESS_SIGN_OFF_WANTED];

    public const SUPPORT_KINDS = [
        self::SUPPORT_RECEIVED, self::SUPPORT_REPLY, self::SUPPORT_STATUS, self::SUPPORT_NEW, self::SUPPORT_PERSON_REPLIED, self::SUPPORT_ASSIGNED,
    ];

    public const GIG_KINDS = [
        self::GIG_APPLICATION, self::GIG_CHOSEN, self::GIG_PAID, self::GIG_DELIVERED, self::GIG_CHANGES, self::GIG_COMPLETED, self::GIG_PAID_OUT,
        self::GIG_PAYOUT_FAILED, self::GIG_DISPUTED, self::GIG_DISPUTE_DECIDED, self::GIG_CANCELLED, self::GIG_QUEUE,
    ];

    public const BOOKING_KINDS = [
        self::BOOKING_RECEIVED, self::BOOKING_SUBMITTED, self::BOOKING_CONFIRMED, self::BOOKING_REJECTED, self::BOOKING_CANCELLED, self::BOOKING_RESCHEDULED,
        self::BOOKING_RESCHEDULE_REQUESTED, self::BOOKING_RESCHEDULE_DECLINED, self::BOOKING_EXPIRED, self::BOOKING_REMINDER,
    ];

    /**
     * Notices that are about something the person has booked, paid for or is owed, not about their contributions. The notifications switch
     * silences the second kind only: nobody should miss a cancelled seminar, a changed time, a refund, a dispute or a debt because they
     * switched off "someone answered your question".
     */
    public const SERVICE_KINDS = [
        self::SEMINAR_CANCELLED, self::SEMINAR_CHANGED, self::SEMINAR_SPOT_OPEN, self::SEMINAR_REFUNDED, self::SEMINAR_DISPUTE, self::SEMINAR_LINK_BROKEN,
        self::SEMINAR_DEBT_OPENED, self::SEMINAR_DEBT_CLEARED, self::SEMINAR_DEBT_REOPENED, self::SEMINAR_DEBT_WRITTEN_OFF, self::SEMINAR_REMOVED, self::SEMINAR_REINSTATED, self::SEMINAR_APPEAL_DECIDED,
        self::BUSINESS_VERIFICATION, self::BUSINESS_VERIFICATION_RENEWAL, self::VERIFICATION_QUEUE,
        self::IDENTITY_CONFLICT, self::IDENTITY_ALERT, self::RELATIONSHIP_REQUEST, self::RELATIONSHIP_DECIDED,
        self::ENQUIRY_RECEIVED, self::ENQUIRY_REPLY, self::ENQUIRY_ASSIGNED, self::ENQUIRY_FOLLOW_UP, self::ENQUIRY_RESOLVED,
        self::BUSINESS_TRUST_QUEUE, self::BUSINESS_REPORT_DECIDED, self::BUSINESS_STANDING, self::BUSINESS_OWNERSHIP,
        self::PLATFORM_ENTITLEMENT, self::LICENCE_BILLING, self::TEAM_INVITATION,
        ...self::BOOKING_KINDS,
        ...self::GIG_KINDS,
        ...self::SUPPORT_KINDS,
        ...self::PROCESS_KINDS,
    ];

    public const KINDS = [
        self::ANSWER_RECEIVED, self::ANSWER_ACCEPTED, self::SOLUTION_VERIFIED, self::KNOWLEDGE_REUSED, self::COMMENT_RECEIVED,
        self::SOLUTION_CONFIRMED, self::MENTIONED, self::SOLUTION_RECOMMENDED,
        self::IMPROVEMENT_PROPOSED, self::IMPROVEMENT_APPROVED, self::IMPROVEMENT_REJECTED, self::IMPROVEMENT_CLARIFY,
        self::SEMINAR_REMINDER, self::SEMINAR_CANCELLED, self::SEMINAR_CHANGED, self::SEMINAR_SPOT_OPEN, self::SEMINAR_REFUNDED, self::SEMINAR_DISPUTE, self::SEMINAR_LINK_BROKEN,
        self::SEMINAR_DEBT_OPENED, self::SEMINAR_DEBT_CLEARED, self::SEMINAR_DEBT_REOPENED, self::SEMINAR_DEBT_WRITTEN_OFF, self::SEMINAR_REMOVED, self::SEMINAR_REINSTATED, self::SEMINAR_APPEAL_DECIDED,
        self::SEMINAR_REPORT_DECIDED,
        self::BUSINESS_VERIFICATION, self::BUSINESS_VERIFICATION_RENEWAL, self::VERIFICATION_QUEUE,
        self::IDENTITY_CONFLICT, self::IDENTITY_ALERT, self::RELATIONSHIP_REQUEST, self::RELATIONSHIP_DECIDED,
        self::ENQUIRY_RECEIVED, self::ENQUIRY_REPLY, self::ENQUIRY_ASSIGNED, self::ENQUIRY_FOLLOW_UP, self::ENQUIRY_RESOLVED,
        self::BUSINESS_TRUST_QUEUE, self::BUSINESS_REPORT_DECIDED, self::BUSINESS_STANDING, self::BUSINESS_OWNERSHIP,
        self::PLATFORM_ENTITLEMENT, self::LICENCE_BILLING, self::TEAM_INVITATION,
        ...self::BOOKING_KINDS,
        ...self::GIG_KINDS,
        ...self::SUPPORT_KINDS,
        ...self::PROCESS_KINDS,
    ];

    /**
     * The groups the notification page offers (R-64 phase 6): key => name. Every kind belongs to exactly one.
     *
     * @var array<string, string>
     */
    public const CATEGORIES = [
        'security' => 'Account and security',
        'invitations' => 'Invitations',
        'business' => 'Business workspace',
        'bookings' => 'Bookings and appointments',
        'gigs' => 'Gigs',
        'support' => 'Support',
        'knowledge' => 'Questions and solutions',
        'seminars' => 'Seminars',
        'platforms' => 'Platforms',
    ];

    /** The category a kind is listed under. */
    public static function categoryOf(string $kind): string
    {
        return match (true) {
            in_array($kind, [self::IDENTITY_CONFLICT, self::IDENTITY_ALERT], true) => 'security',
            $kind === self::TEAM_INVITATION => 'invitations',
            in_array($kind, self::BOOKING_KINDS, true) => 'bookings',
            in_array($kind, self::GIG_KINDS, true) => 'gigs',
            in_array($kind, self::SUPPORT_KINDS, true) => 'support',
            in_array($kind, [self::PLATFORM_ENTITLEMENT, self::LICENCE_BILLING], true) => 'platforms',
            str_starts_with($kind, 'seminar_') => 'seminars',
            in_array($kind, self::PROCESS_KINDS, true) => 'business',
            in_array($kind, [self::BUSINESS_VERIFICATION, self::BUSINESS_VERIFICATION_RENEWAL, self::VERIFICATION_QUEUE, self::RELATIONSHIP_REQUEST, self::RELATIONSHIP_DECIDED, self::ENQUIRY_RECEIVED, self::ENQUIRY_REPLY, self::ENQUIRY_ASSIGNED, self::ENQUIRY_FOLLOW_UP, self::ENQUIRY_RESOLVED, self::BUSINESS_TRUST_QUEUE, self::BUSINESS_REPORT_DECIDED, self::BUSINESS_STANDING, self::BUSINESS_OWNERSHIP], true) => 'business',
            default => 'knowledge',
        };
    }

    /**
     * Kinds that tell a person about a company's own affairs. They are shown only while the person still belongs to that company: someone who has left
     * must not keep reading its name and standing on an old notice. (A reporter's reply and a reviewer's queue are about the person, not their company.)
     */
    public const MEMBERS_ONLY = [
        self::BUSINESS_VERIFICATION, self::BUSINESS_VERIFICATION_RENEWAL, self::BUSINESS_STANDING, self::BUSINESS_OWNERSHIP, self::PLATFORM_ENTITLEMENT, self::LICENCE_BILLING,
        self::IDENTITY_ALERT, self::RELATIONSHIP_REQUEST, self::RELATIONSHIP_DECIDED,
    ];

    /**
     * Business workspace, W3: how much attention a notice needs. Critical: something is wrong with the account. High: someone waits on this
     * person (an approval, a sign-off, a customer, a booking to accept, an invitation). Information: news the person need not act on.
     * Normal: everything else.
     *
     * @var array<string, string>
     */
    public const PRIORITIES = ['critical' => 'Critical', 'high' => 'Needs you', 'normal' => 'Update', 'information' => 'For information'];

    public static function priorityOf(string $kind): string
    {
        return match (true) {
            in_array($kind, [self::IDENTITY_CONFLICT, self::IDENTITY_ALERT, self::GIG_PAYOUT_FAILED, self::SEMINAR_LINK_BROKEN], true) => 'critical',
            in_array($kind, [
                self::PROCESS_APPROVAL_WANTED, self::PROCESS_SIGN_OFF_WANTED, self::PROCESS_STEP_ASSIGNED, self::PROCESS_REVIEW_DUE,
                self::ENQUIRY_RECEIVED, self::ENQUIRY_REPLY, self::ENQUIRY_ASSIGNED, self::ENQUIRY_FOLLOW_UP, self::ENQUIRY_RESOLVED,
                self::BOOKING_RECEIVED, self::BOOKING_RESCHEDULE_REQUESTED, self::TEAM_INVITATION, self::RELATIONSHIP_REQUEST,
                self::GIG_APPLICATION, self::GIG_DELIVERED, self::GIG_DISPUTED, self::SUPPORT_ASSIGNED, self::SUPPORT_PERSON_REPLIED,
            ], true) => 'high',
            in_array(self::categoryOf($kind), ['knowledge', 'seminars', 'platforms'], true) => 'information',
            default => 'normal',
        };
    }

    public $timestamps = false;

    protected $fillable = ['user_id', 'team_id', 'priority', 'kind', 'subject_type', 'subject_id', 'ref', 'read_at', 'archived_at', 'created_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'archived_at' => 'datetime', 'created_at' => 'datetime', 'subject_id' => 'integer', 'team_id' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
