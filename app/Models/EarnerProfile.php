<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What InfoDot needs to let a person earn (R-76 P1): their declaration that they are 18 or over, the version of the gig terms they accepted, and
 * where they are paid. Of the bank account InfoDot keeps only Dot.Finance's recipient id, the bank code and the last four digits.
 *
 * @property \Illuminate\Support\Carbon|null $adult_confirmed_at
 * @property \Illuminate\Support\Carbon|null $terms_accepted_at
 * @property \Illuminate\Support\Carbon|null $payout_saved_at
 */
class EarnerProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['adult_confirmed_at' => 'datetime', 'terms_accepted_at' => 'datetime', 'payout_saved_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canBePaid(): bool
    {
        return $this->payout_recipient_id !== null;
    }

    public function acceptedCurrentTerms(): bool
    {
        return $this->terms_version === config('gigs.terms_version');
    }
}
