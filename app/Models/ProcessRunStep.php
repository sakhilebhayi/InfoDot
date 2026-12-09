<?php

namespace App\Models;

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
 * @property string|null $platform
 * @property string|null $platform_kind
 * @property string|null $platform_ref
 * @property string|null $platform_status
 * @property-read ProcessRun $run
 * @property-read User|null $assignee
 * @property-read User|null $doer
 */
class ProcessRunStep extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['needs_approval' => 'boolean', 'due_on' => 'date', 'done_at' => 'datetime'];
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

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_on !== null && $this->due_on->lt(today());
    }
}
