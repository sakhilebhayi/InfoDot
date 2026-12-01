<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * One small, paid, clearly scoped task a verified business posted on the gig board (R-76 P1).
 *
 * Life: open (taking applications) -> awaiting_payment (an earner was chosen; the business is paying into a held payment) -> in_progress (Finance
 * confirmed the money is held) -> delivered (the earner handed in the work; the auto-payout clock runs) -> completed (accepted, paid out after the
 * window, or decided in the earner's favour). From delivered the business may ask for changes (back to in_progress) or open a dispute (disputed).
 * cancelled ends a gig that never took money or whose money went back in full.
 *
 * @property int $id
 * @property string $uuid
 * @property int $team_id
 * @property string $status
 * @property int $price_cents
 * @property int $fee_cents
 * @property int $release_cents
 * @property int $refund_cents
 * @property int $change_requests
 * @property \Illuminate\Support\Carbon $due_on
 * @property \Illuminate\Support\Carbon|null $chosen_at
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property \Illuminate\Support\Carbon|null $delivered_at
 * @property \Illuminate\Support\Carbon|null $auto_release_at
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property \Illuminate\Support\Carbon|null $released_at
 * @property \Illuminate\Support\Carbon|null $release_sent_at
 * @property \Illuminate\Support\Carbon|null $release_failed_at
 * @property \Illuminate\Support\Carbon|null $refunded_at
 * @property \Illuminate\Support\Carbon|null $refund_sent_at
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 */
class Gig extends Model
{
    public const OPEN = 'open';

    public const AWAITING_PAYMENT = 'awaiting_payment';

    public const IN_PROGRESS = 'in_progress';

    public const DELIVERED = 'delivered';

    public const DISPUTED = 'disputed';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    /** States in which the business's money is held by Finance. */
    public const HOLDING = [self::IN_PROGRESS, self::DELIVERED, self::DISPUTED];

    /** States that still need someone to act. */
    public const ACTIVE = [self::OPEN, self::AWAITING_PAYMENT, self::IN_PROGRESS, self::DELIVERED, self::DISPUTED];

    public const STATUS_WORDS = [
        self::OPEN => 'Taking applications',
        self::AWAITING_PAYMENT => 'Waiting for the business to pay',
        self::IN_PROGRESS => 'In progress, payment held',
        self::DELIVERED => 'Delivered, waiting for the business',
        self::DISPUTED => 'In review',
        self::COMPLETED => 'Completed',
        self::CANCELLED => 'Cancelled',
    ];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (self $gig) {
            $gig->uuid ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return [
            'due_on' => 'date', 'chosen_at' => 'datetime', 'paid_at' => 'datetime', 'delivered_at' => 'datetime', 'auto_release_at' => 'datetime',
            'completed_at' => 'datetime', 'released_at' => 'datetime', 'refunded_at' => 'datetime', 'release_sent_at' => 'datetime', 'release_failed_at' => 'datetime', 'refund_sent_at' => 'datetime', 'cancelled_at' => 'datetime',
            'price_cents' => 'integer', 'fee_cents' => 'integer', 'release_cents' => 'integer', 'refund_cents' => 'integer', 'change_requests' => 'integer',
        ];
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
    public function earner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'earner_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id');
    }

    /** @return HasMany<GigApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(GigApplication::class);
    }

    /** @return HasMany<GigEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(GigEvent::class)->orderBy('id');
    }

    /** @return HasMany<GigRating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(GigRating::class);
    }

    /** @return HasOne<GigDispute, $this> */
    public function dispute(): HasOne
    {
        return $this->hasOne(GigDispute::class);
    }

    /** @param Builder<Gig> $query */
    public function scopeOpenForApplications(Builder $query): void
    {
        $query->where('status', self::OPEN)->whereDate('due_on', '>=', now()->toDateString());
    }

    public function totalCents(): int
    {
        return $this->price_cents + $this->fee_cents;
    }

    public function isHolding(): bool
    {
        return in_array($this->status, self::HOLDING, true);
    }

    public function statusWords(): string
    {
        return self::STATUS_WORDS[$this->status] ?? $this->status;
    }

    public function categoryWords(): string
    {
        return (string) (config('gigs.categories')[$this->category] ?? $this->category);
    }

    public static function money(int $cents): string
    {
        return 'R'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, '.', ' ');
    }
}
