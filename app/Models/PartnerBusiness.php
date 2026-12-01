<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A business a partner set up on InfoDot (R-76 P4). One partner per business; commission runs for a fixed time from its first payment.
 *
 * @property Carbon|null $first_paid_at
 * @property Carbon|null $ends_at
 */
class PartnerBusiness extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['first_paid_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
