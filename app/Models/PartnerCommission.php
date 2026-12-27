<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A partner's share of one paid licence payment (R-76 P4): held for the referral hold, then payable, then paid out by Dot.Finance.
 *
 * @property string $status
 * @property int $commission_minor
 * @property int $payment_minor
 * @property Carbon $hold_until
 * @property Carbon|null $paid_at
 */
class PartnerCommission extends Model
{
    public const HELD = 'held';

    public const PAYING = 'paying';

    public const PAID = 'paid';

    public const REVERSED = 'reversed';

    protected $guarded = [];

    /** A new commission is held, in memory as in the database, so it reads as such before it is reloaded. */
    protected $attributes = ['status' => self::HELD];

    protected static function booted(): void
    {
        static::creating(fn (self $c) => $c->uuid ??= (string) Str::uuid());
    }

    protected function casts(): array
    {
        return ['hold_until' => 'datetime', 'paid_at' => 'datetime', 'payment_minor' => 'integer', 'commission_minor' => 'integer'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function isPayable(): bool
    {
        return $this->status === self::HELD && $this->hold_until->isPast();
    }
}
