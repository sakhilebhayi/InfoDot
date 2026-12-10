<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Business workspace, W4: one item a Dot platform reports about a company's work. Audience says who sees it: everyone in the company, only
 * its owners and admins ("approvers"), or one person.
 *
 * @property int $id
 * @property string $platform
 * @property int $team_id
 * @property string $external_id
 * @property string $audience
 * @property ?int $user_id
 * @property string $title
 * @property string $what
 * @property string $url
 * @property string $priority
 * @property Carbon $happened_at
 */
class PlatformActivity extends Model
{
    public const AUDIENCES = ['everyone', 'approvers', 'person'];

    protected $fillable = ['platform', 'team_id', 'external_id', 'audience', 'user_id', 'title', 'what', 'url', 'priority', 'happened_at'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime', 'team_id' => 'integer', 'user_id' => 'integer'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
