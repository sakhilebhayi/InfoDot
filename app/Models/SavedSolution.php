<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A solution a person saved to come back to, and whether they marked it done. Private to that person: nothing here is shown to anyone else.
 *
 * @property int $user_id
 * @property int $solution_id
 * @property string $status
 */
class SavedSolution extends Model
{
    public const SAVED = 'saved';

    public const DONE = 'done';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    /** @return BelongsTo<Solutions, $this> */
    public function solution(): BelongsTo
    {
        return $this->belongsTo(Solutions::class, 'solution_id');
    }
}
