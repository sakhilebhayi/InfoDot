<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A paid platform plan an owner started buying (commercial readiness C8). Pending until Dot.Finance confirms the payment, paid while the
 * plan renews, ended when it stops. Its uuid is the reference Finance's checkout is idempotent on.
 *
 * @property int $id
 * @property string $uuid
 * @property int $team_id
 * @property string $platform_key
 * @property int $plan_id
 * @property string $interval
 * @property int $amount_minor
 * @property string $currency
 * @property string $status
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class PlatformPlanOrder extends Model
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const ENDED = 'ended';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $order) => $order->uuid ??= (string) Str::uuid());
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<PlatformPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlatformPlan::class);
    }
}
