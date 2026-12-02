<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person's 30-day first-income challenge (R-76 P5): when they started, the days they ticked, and their consent for faceless content.
 *
 * @property Carbon $started_on
 * @property list<int> $done
 * @property bool $content_consent
 * @property Carbon|null $first_income_at
 */
class ChallengeEnrolment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_on' => 'date', 'done' => 'array', 'content_consent' => 'boolean', 'first_income_at' => 'datetime'];
    }
}
