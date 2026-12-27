<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Guided onboarding G1: a kind of business a company says it is (a key of database/journey/kinds.php), one of them its main one. When its
 * kind is not in the list, kind is null and `words` keeps what the person typed, so the list can grow from what people ask for.
 *
 * @property int $id
 * @property int $team_id
 * @property string|null $kind
 * @property bool $main
 * @property string|null $words
 * @property int|null $chosen_by
 */
class BusinessKind extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['main' => 'boolean'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
