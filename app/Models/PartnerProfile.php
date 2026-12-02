<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A Dot partner (R-76 P4): their 18+ declaration, accepted terms, partner code and where commission is paid (last four digits only). */
class PartnerProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['adult_confirmed_at' => 'datetime', 'terms_accepted_at' => 'datetime', 'suspended_at' => 'datetime'];
    }
}
