<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Guided onboarding G4: the last week whose review a person closed in a business. Only that: not what it said, and not the weeks before.
 *
 * @property int $id
 * @property int $team_id
 * @property int $user_id
 * @property Carbon $week_of
 */
class WeekReview extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['week_of' => 'date'];
    }
}
