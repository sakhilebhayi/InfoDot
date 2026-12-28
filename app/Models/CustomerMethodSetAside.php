<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Customer acquisition C2: a way of finding customers (its process, by slug) that a business does not want suggested. It can bring it back.
 *
 * @property int $id
 * @property int $team_id
 * @property string $slug
 * @property int|null $set_aside_by
 */
class CustomerMethodSetAside extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
