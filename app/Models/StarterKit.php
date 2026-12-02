<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person's starter kit for one business pack (R-76 P3): the company it set up and the steps they have ticked. */
class StarterKit extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['ticked' => 'array'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
