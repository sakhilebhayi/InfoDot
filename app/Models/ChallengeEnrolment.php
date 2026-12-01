<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A person's 30-day first-income challenge (R-76 P5): when they started, the days they ticked, and their consent for faceless content.
 *
 * @property \Illuminate\Support\Carbon $started_on
 * @property list<int> $done
 * @property bool $content_consent
 * @property \Illuminate\Support\Carbon|null $first_income_at
 */
class ChallengeEnrolment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_on' => 'date', 'done' => 'array', 'content_consent' => 'boolean', 'first_income_at' => 'datetime'];
    }
}
