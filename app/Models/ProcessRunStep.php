<?php

namespace App\Models;

use App\Support\Processes\Rhythm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One step of a run, copied from the version the run follows, with who has it, when it is due and who marked it done.
 *
 * @property int $id
 * @property int $run_id
 * @property int $position
 * @property string $title
 * @property string|null $instructions
 * @property string|null $needs
 * @property string|null $responsible_role
 * @property bool $needs_approval
 * @property int|null $assignee_id
 * @property Carbon|null $due_on
 * @property int|null $done_by
 * @property Carbon|null $done_at
 * @property string|null $note
 * @property string|null $outcome
 * @property int|null $sign_off_asked_by
 * @property Carbon|null $sign_off_asked_at
 * @property string|null $hold
 * @property string|null $hold_reason
 * @property int|null $held_by
 * @property Carbon|null $held_at
 * @property string|null $platform
 * @property string|null $platform_kind
 * @property string|null $platform_action
 * @property string|null $platform_ref
 * @property string|null $platform_status
 * @property-read ProcessRun $run
 * @property-read User|null $assignee
 * @property-read User|null $doer
 * @property-read User|null $holder
 */
class ProcessRunStep extends Model
{
    /** How a finished step was finished. A step finished before outcomes existed has none and reads as done, or verified. */
    public const DONE = 'done';

    public const VERIFIED = 'verified';

    public const NOT_APPLICABLE = 'not_applicable';

    /** Where a step stands (Phase C1), for the run page and the journey desk. */
    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const AWAITING_SIGN_OFF = 'awaiting_sign_off';

    /** W5: an unfinished step held up, with the reason. Both are holds as well as states. */
    public const WAITING = 'waiting';

    public const BLOCKED = 'blocked';

    public const HOLDS = [self::WAITING => 'Waiting for information', self::BLOCKED => 'Blocked'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['needs_approval' => 'boolean', 'due_on' => 'date', 'done_at' => 'datetime', 'sign_off_asked_at' => 'datetime', 'held_at' => 'datetime'];
    }

    /** @return BelongsTo<ProcessRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ProcessRun::class, 'run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function signOffAsker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sign_off_asked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by');
    }

    /** W5: whether the step is waiting for information or blocked. Only an unfinished step can be. */
    public function isHeld(): bool
    {
        return $this->done_at === null && isset(self::HOLDS[(string) $this->hold]);
    }

    /**
     * Open, in progress (live on a Dot platform), awaiting sign-off, waiting for information, blocked, done, verified on a platform, or not
     * applicable to this business. A hold is said by a person about the step as it stands, so it reads before the rest.
     */
    public function state(): string
    {
        if ($this->done_at === null) {
            return match (true) {
                $this->isHeld() => (string) $this->hold,
                $this->sign_off_asked_at !== null => self::AWAITING_SIGN_OFF,
                in_array($this->platform_status, ['open', 'started'], true) => self::IN_PROGRESS,
                default => self::OPEN,
            };
        }

        return match ($this->outcome) {
            self::NOT_APPLICABLE => self::NOT_APPLICABLE,
            self::VERIFIED => self::VERIFIED,
            self::DONE => self::DONE,
            default => $this->platform_status === 'done' ? self::VERIFIED : self::DONE,
        };
    }

    public function isNotApplicable(): bool
    {
        return $this->done_at !== null && $this->outcome === self::NOT_APPLICABLE;
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_on !== null && $this->due_on->lt(Rhythm::today());
    }
}
