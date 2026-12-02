<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An earner's offer to do one gig: a short pitch, nothing more (R-76 P1). */
class GigApplication extends Model
{
    public const PENDING = 'pending';

    public const CHOSEN = 'chosen';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    protected $guarded = [];

    /** @return BelongsTo<Gig, $this> */
    public function gig(): BelongsTo
    {
        return $this->belongsTo(Gig::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
