<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One member was emailed about a new version of the terms: when, from which day it applies to them, and whether they closed the message. */
class TermsNotice extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['emailed_at' => 'datetime', 'applies_on' => 'date', 'closed_at' => 'datetime'];
    }
}
