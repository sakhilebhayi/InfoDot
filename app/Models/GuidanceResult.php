<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Guided onboarding G5: whether something worked, in the words of who tried it: a finished run of a process (the business's answer), or a
 * solution (one person's own). Opening or finishing something never makes one.
 *
 * @property int $id
 * @property int|null $team_id
 * @property int|null $run_id
 * @property int|null $step_id
 * @property int|null $solution_id
 * @property int|null $user_id
 * @property int|null $said_by
 * @property string $result
 * @property string|null $problem
 * @property list<array{kind: string, title: string, url: string}>|null $offered
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ProcessRun|null $run
 * @property-read ProcessRunStep|null $step
 * @property-read User|null $sayer
 */
class GuidanceResult extends Model
{
    public const WORKED = 'worked';

    public const PARTLY = 'partly';

    public const FAILED = 'failed';

    public const NOT_YET = 'not_yet';

    /** How each answer reads. */
    public const RESULTS = [self::WORKED => 'It worked', self::PARTLY => 'It partly worked', self::FAILED => 'It did not work', self::NOT_YET => 'Not tried yet'];

    /** An answer is forgotten after this many months without a change, as the Privacy wording says. */
    public const KEEP_MONTHS = 24;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['offered' => 'array'];
    }

    /** Whether the answer asks for help. */
    public function needsHelp(): bool
    {
        return in_array($this->result, [self::PARTLY, self::FAILED], true);
    }

    /** How the answer reads for a finished process, where "not tried yet" would make no sense. */
    public function words(): string
    {
        return $this->run_id !== null && $this->result === self::NOT_YET ? 'Too early to say' : self::RESULTS[$this->result];
    }

    /** @return BelongsTo<ProcessRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ProcessRun::class, 'run_id');
    }

    /** @return BelongsTo<ProcessRunStep, $this> */
    public function step(): BelongsTo
    {
        return $this->belongsTo(ProcessRunStep::class, 'step_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sayer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by');
    }
}
