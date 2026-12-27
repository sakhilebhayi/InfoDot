<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Business journey, Phase C1: a company's journey settings. Whether it employs people (none, planning to hire, yes) and the level its owner
 * chose, when they chose one instead of the level the answers point to.
 *
 * @property int $id
 * @property int $team_id
 * @property string|null $employs
 * @property int|null $chosen_level
 * @property int|null $updated_by
 * @property string|null $works how the business works, a key of HomeStage::WAYS
 * @property string|null $home_stage the furthest homepage stage it has reached
 * @property string|null $home_told the stage its owner has been told about
 * @property string|null $home_view the view its owner chose instead
 */
class JourneySetting extends Model
{
    public const NONE = 'none';

    public const PLANNING = 'planning';

    public const YES = 'yes';

    /** @var array<string, string> what a person picks, in order */
    public const EMPLOYS = [
        self::NONE => 'No, it is just me (or the founders)',
        self::PLANNING => 'Not yet, but we plan to hire within a year',
        self::YES => 'Yes, we employ people',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['chosen_level' => 'integer'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
