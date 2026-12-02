<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One side's rating of the other after a completed gig: the business rates the earner and the earner rates the business, once each (R-76 P1). */
class GigRating extends Model
{
    public const BUSINESS_RATES_EARNER = 'business_rates_earner';

    public const EARNER_RATES_BUSINESS = 'earner_rates_business';

    protected $guarded = [];

    /** @return BelongsTo<Gig, $this> */
    public function gig(): BelongsTo
    {
        return $this->belongsTo(Gig::class);
    }
}
