<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Guided onboarding G5: something a business has reached, when, and how that is known. The three ways are never mixed, and none of them says
 * that the business is doing well.
 *
 * @property int $id
 * @property int $team_id
 * @property string $kind
 * @property string $ref
 * @property string $title
 * @property string $known
 * @property int|null $user_id
 * @property Carbon $reached_at
 * @property-read User|null $user
 */
class BusinessMilestone extends Model
{
    public const PROCESS = 'process';

    public const RESULT = 'result';

    public const GOAL = 'goal';

    public const LEVEL = 'level';

    public const IN_INFODOT = 'infodot';

    public const BY_PLATFORM = 'platform';

    public const BY_BUSINESS = 'business';

    public const KNOWN = [self::IN_INFODOT => 'Done in InfoDot', self::BY_PLATFORM => 'Reported by a Dot platform', self::BY_BUSINESS => 'Confirmed by the business'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reached_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
