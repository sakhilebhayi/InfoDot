<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Business navigation N4: one decision about one line of the list of work.
 *
 * @property int $id
 * @property int $team_id
 * @property string $audience
 * @property string $item
 * @property string $choice
 * @property Carbon|null $until
 * @property string|null $reason
 * @property string $title
 * @property array<string, scalar|null> $facts
 * @property int|null $user_id
 * @property int|null $chosen_by
 * @property Carbon $updated_at
 * @property-read User|null $chooser
 */
class WorkChoice extends Model
{
    public const LATER = 'later';

    public const FIRST = 'first';

    public const NOT_FOR_US = 'not_for_us';

    public const TEAM = 'team';

    /** A choice is forgotten after this many months, as the Privacy wording for the list says. */
    public const KEEP_MONTHS = 12;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['until' => 'date', 'facts' => 'array'];
    }

    public static function audienceOf(User $user): string
    {
        return 'u'.$user->id;
    }

    public function isForTeam(): bool
    {
        return $this->audience === self::TEAM;
    }

    /**
     * What holds for this person in this business: their own choices and the ones made for everyone, and nobody else's.
     *
     * @param  Builder<WorkChoice>  $query
     * @return Builder<WorkChoice>
     */
    public function scopeSeenBy(Builder $query, Team $team, User $user): Builder
    {
        return $query->where('team_id', $team->id)->whereIn('audience', [self::TEAM, self::audienceOf($user)])
            ->where('updated_at', '>=', now()->subMonths(self::KEEP_MONTHS));
    }

    /** @return BelongsTo<User, $this> */
    public function chooser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chosen_by');
    }
}
