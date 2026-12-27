<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Business journey, Phase E: one figure entered against a goal, with the day it is for and an optional note. Entries are never edited or
 * deleted, so the history of a goal is what was entered.
 *
 * @property int $id
 * @property int $goal_id
 * @property string $value
 * @property Carbon $recorded_on
 * @property string|null $note
 * @property int|null $entered_by
 * @property Carbon|null $created_at
 * @property-read User|null $enterer
 */
class BusinessGoalEntry extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'recorded_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }
}
