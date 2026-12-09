<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Business journey, Phase C1: a company's answer about one library process, from the setup check.
 *
 * @property int $id
 * @property int $team_id
 * @property int $process_template_id
 * @property string $answer
 * @property string|null $reason
 * @property int|null $answered_by
 * @property Carbon $updated_at
 * @property-read User|null $answerer
 */
class JourneyAnswer extends Model
{
    public const IN_PLACE = 'in_place';

    public const INFORMAL = 'informal';

    public const NOT_YET = 'not_yet';

    public const NOT_FOR_US = 'not_for_us';

    /** @var array<string, string> the four answers, in the order a person sees them */
    public const ANSWERS = [
        self::IN_PLACE => 'In place',
        self::INFORMAL => 'We do it informally',
        self::NOT_YET => 'Not yet',
        self::NOT_FOR_US => 'Not for us',
    ];

    protected $guarded = ['id'];

    /** @return BelongsTo<ProcessTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ProcessTemplate::class, 'process_template_id');
    }

    /** @return BelongsTo<User, $this> */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }
}
