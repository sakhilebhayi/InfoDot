<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone told the moderators that a gig, its business or its earner is not right (R-76 P1). */
class GigReport extends Model
{
    public const ABOUT = ['gig' => 'The gig itself', 'business' => 'The business', 'earner' => 'The earner'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<Gig, $this> */
    public function gig(): BelongsTo
    {
        return $this->belongsTo(Gig::class);
    }
}
