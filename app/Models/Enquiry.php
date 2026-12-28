<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A conversation between a person and a business in the InfoDot Inbox (R-33 §5A). It belongs to
 * the business (the Team), never to one employee: the owner and administrators see every
 * enquiry, and a member sees the ones assigned to them. The customer sees only the messages
 * exchanged — never internal notes, events or who inside the business handled it.
 *
 * @property int $id
 * @property string $uuid
 * @property int $team_id
 * @property int|null $user_id
 * @property int|null $customer_team_id
 * @property Carbon|null $requested_on
 * @property string|null $requested_time
 * @property int|null $requested_minutes
 * @property string|null $appointment_state
 * @property Carbon|null $appointment_at
 * @property int|null $appointment_minutes
 * @property Carbon|null $appointment_decided_at
 * @property string $subject
 * @property string $category
 * @property string $status
 * @property int|null $assigned_to
 * @property Carbon|null $last_customer_message_at
 * @property Carbon|null $last_business_message_at
 * @property Carbon|null $first_response_at
 * @property Carbon|null $follow_up_on
 * @property Carbon|null $follow_up_notified_at
 * @property Carbon|null $closed_at
 * @property string $priority
 * @property Carbon|null $answer_by
 * @property Carbon|null $solved_asked_at
 * @property bool|null $solved
 * @property string|null $sale_stage
 * @property int|null $sale_value
 * @property Carbon|null $sale_month
 * @property string|null $sale_lost_reason
 * @property Carbon|null $sale_settled_at
 * @property string|null $lead_source
 * @property string|null $lead_name
 * @property string|null $lead_phone
 * @property string|null $lead_email
 * @property Carbon|null $lead_cleared_at
 * @property int|null $brought_by_run_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Enquiry extends Model
{
    public const NEW = 'new';

    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const AWAITING = 'awaiting';

    public const RESOLVED = 'resolved';

    public const CLOSED = 'closed';

    /** The category of a customer who needs help with something they bought: a support request, see App\Services\Enquiries\CustomerSupport. */
    public const SUPPORT = 'support';

    /** How soon a support request needs an answer. The customer never sees it. */
    public const PRIORITIES = ['high' => 'High', 'normal' => 'Normal', 'low' => 'Low'];

    public const SALE_NEW = 'new';

    public const SALE_WON = 'won';

    public const SALE_LOST = 'lost';

    /** Where a possible sale stands (App\Services\Enquiries\SalesPipeline). The customer never sees it. */
    public const SALE_STAGES = [self::SALE_NEW => 'New', 'contacted' => 'Contacted', 'quoted' => 'Quoted', self::SALE_WON => 'Won', self::SALE_LOST => 'Lost'];

    public const SALE_OPEN = [self::SALE_NEW, 'contacted', 'quoted'];

    public const SALE_LOST_REASONS = [
        'price' => 'The price', 'other_choice' => 'They chose someone else', 'not_needed' => 'They no longer need it',
        'no_answer' => 'They stopped answering', 'cannot' => 'We could not do it', 'other' => 'Another reason',
    ];

    /** How someone asked, when the business added them itself. */
    public const LEAD_SOURCES = [
        'call' => 'They called', 'visit' => 'They came in', 'email' => 'They sent an email', 'message' => 'They sent a message', 'referred' => 'Someone referred them', 'other' => 'Another way',
    ];

    /** R-66 phase 3: the category of an appointment request, sent to a business with no published calendar. Not offered in the message form. */
    public const APPOINTMENT = 'appointment';

    public const APPOINTMENT_REQUESTED = 'requested';

    public const APPOINTMENT_ACCEPTED = 'accepted';

    public const APPOINTMENT_DECLINED = 'declined';

    /** The parts of the day a person may ask for instead of a set time. */
    public const PARTS_OF_DAY = [
        'any' => 'Any time',
        'morning' => 'Morning',
        'afternoon' => 'Afternoon',
    ];

    /** Lengths a person may ask for, in minutes. */
    public const LENGTHS = [15, 30, 45, 60, 90, 120, 180];

    /** How the business sees each status. */
    public const STATUSES = [
        self::NEW => 'New',
        self::OPEN => 'Open',
        self::IN_PROGRESS => 'In progress',
        self::AWAITING => 'Awaiting response',
        self::RESOLVED => 'Resolved',
        self::CLOSED => 'Closed',
    ];

    /** How the customer sees the same status: what it means for them. */
    public const CUSTOMER_STATUSES = [
        self::NEW => 'Sent',
        self::OPEN => 'Open',
        self::IN_PROGRESS => 'Being handled',
        self::AWAITING => 'Waiting for your reply',
        self::RESOLVED => 'Resolved',
        self::CLOSED => 'Closed',
    ];

    protected $fillable = ['subject', 'category'];

    protected $attributes = ['priority' => 'normal'];

    protected function casts(): array
    {
        return [
            'last_customer_message_at' => 'datetime',
            'last_business_message_at' => 'datetime',
            'first_response_at' => 'datetime',
            'follow_up_on' => 'date',
            'follow_up_notified_at' => 'datetime',
            'closed_at' => 'datetime',
            'answer_by' => 'datetime',
            'solved_asked_at' => 'datetime',
            'solved' => 'boolean',
            'sale_value' => 'integer',
            'sale_month' => 'date',
            'sale_settled_at' => 'datetime',
            'lead_phone' => 'encrypted',
            'lead_email' => 'encrypted',
            'lead_cleared_at' => 'datetime',
            'requested_on' => 'date',
            'appointment_at' => 'datetime',
            'appointment_decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $e) => $e->uuid ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Team, $this> the company the person booked or wrote for (R-66), or none when they acted for themselves */
    public function customerTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'customer_team_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<EnquiryMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(EnquiryMessage::class)->orderBy('id');
    }

    /** @param Builder<Enquiry> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotIn('status', [self::RESOLVED, self::CLOSED]);
    }

    /** @param Builder<Enquiry> $query only what somebody sent through InfoDot, not what the business added itself */
    public function scopeReceived(Builder $query): void
    {
        $query->whereNull('lead_source');
    }

    /** A lead the business added itself: nobody sent it, so there is no conversation. */
    public function isByHand(): bool
    {
        return $this->lead_source !== null;
    }

    /** Who it is from, for the business. */
    public function fromLabel(): string
    {
        return $this->isByHand() ? ($this->lead_name ?? 'Details removed') : ($this->customer->name ?? 'A former InfoDot user');
    }

    public function isClosed(): bool
    {
        return $this->status === self::CLOSED;
    }

    /** The person who opened it. */
    public function isCustomer(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }

    /**
     * Someone who answers for the business: its owner or an administrator, or the member it is
     * assigned to while they are still in the business.
     */
    public function isHandler(?User $user): bool
    {
        if ($user === null || $this->team === null) {
            return false;
        }

        if ($user->ownsTeam($this->team) || $user->hasTeamRole($this->team, 'admin')) {
            return true;
        }

        return $this->assigned_to === $user->id && $user->belongsToTeam($this->team);
    }

    public function categoryLabel(): string
    {
        if ($this->isAppointmentRequest()) {
            return 'An appointment request';
        }

        return config('enquiries.categories.'.$this->category, 'Enquiry');
    }

    public function isAppointmentRequest(): bool
    {
        return $this->category === self::APPOINTMENT;
    }

    /** The time asked for, in words: "Morning", "Any time" or "14:30". */
    public function requestedTimeLabel(): string
    {
        return self::PARTS_OF_DAY[$this->requested_time] ?? (string) $this->requested_time;
    }

    /** "Tuesday 2 December 2026, morning, about 60 minutes". */
    public function requestedSummary(): string
    {
        $parts = [$this->requested_on?->format('l j F Y'), mb_strtolower($this->requestedTimeLabel())];
        if ($this->requested_minutes) {
            $parts[] = 'about '.self::lengthLabel($this->requested_minutes);
        }

        return implode(', ', array_filter($parts));
    }

    /** "Tuesday 2 December 2026 at 10:00, 1 hour", once accepted, in the business's own time zone. */
    public function appointmentSummary(): ?string
    {
        if ($this->appointment_at === null) {
            return null;
        }

        $local = $this->appointment_at->copy()->setTimezone($this->team !== null ? BookingSetting::forTeam($this->team)->zone() : BookingSetting::DEFAULT_TIMEZONE);

        return $local->format('l j F Y \a\t H:i').($this->appointment_minutes ? ', '.self::lengthLabel($this->appointment_minutes) : '');
    }

    public static function lengthLabel(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' minutes';
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $hours.' '.($hours === 1 ? 'hour' : 'hours').($rest ? ' '.$rest.' minutes' : '');
    }

    /** Whether the business side has something this person has not opened yet. */
    public function unreadForHandler(?Carbon $readAt): bool
    {
        return $this->last_customer_message_at !== null && ($readAt === null || $this->last_customer_message_at->gt($readAt));
    }

    public function unreadForCustomer(?Carbon $readAt): bool
    {
        return $this->last_business_message_at !== null && ($readAt === null || $this->last_business_message_at->gt($readAt));
    }
}
