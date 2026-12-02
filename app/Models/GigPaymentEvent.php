<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One signed payment event from Dot.Finance about a gig, stored once by its event id so a repeat changes nothing (R-76 P1). */
class GigPaymentEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
