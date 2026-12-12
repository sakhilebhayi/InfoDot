<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Model;

/**
 * A query scope for rows that belong to the signed-in person's current company.
 */
trait RelatesToTeams
{
    /** @phpstan-require-extends Model */

    /** @property int $id */
    public function scopeForCurrentTeam($query): void
    {
        $query->where('team_id', auth()->user()->currentTeam->id);
    }
}
