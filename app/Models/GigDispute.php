<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A disagreement about delivered work, decided by a moderator: pay the earner, refund the business, or split the held money (R-76 P1).
 *
 * @property Carbon|null $decided_at
 */
class GigDispute extends Model
{
    public const OPEN = 'open';

    public const DECIDED = 'decided';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Gig, $this> */
    public function gig(): BelongsTo
    {
        return $this->belongsTo(Gig::class);
    }
}
