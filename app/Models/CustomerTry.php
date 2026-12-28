<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Customer acquisition C3: one time a business tries a way of finding customers, with its plan and what came of it. A figure that is null was
 * not counted.
 *
 * @property int $id
 * @property int $team_id
 * @property int $run_id
 * @property string $slug
 * @property string|null $who
 * @property int|null $target
 * @property Carbon|null $until
 * @property int|null $budget
 * @property int|null $reached
 * @property int|null $answered
 * @property int|null $interested
 * @property int|null $customers
 * @property float|null $hours
 * @property int|null $spent
 * @property int|null $revenue
 * @property string|null $stopped_at what the business says held it back, a key of database/processes/customer_stops.php
 * @property string|null $changing what is different from the time before
 * @property int|null $counted_by
 * @property Carbon|null $counted_at
 * @property-read ProcessRun $run
 * @property-read User|null $counter
 */
class CustomerTry extends Model
{
    /** What is counted, and how each figure is asked for. Revenue is apart: only the owner and administrators give and see it. */
    public const FIGURES = [
        'reached' => 'People you reached',
        'answered' => 'People who answered',
        'interested' => 'People who were interested',
        'customers' => 'New customers',
        'hours' => 'Hours it took',
        'spent' => 'Rand you spent',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['until' => 'date', 'counted_at' => 'datetime', 'hours' => 'float', 'target' => 'integer', 'budget' => 'integer', 'reached' => 'integer', 'answered' => 'integer',
            'interested' => 'integer', 'customers' => 'integer', 'spent' => 'integer', 'revenue' => 'integer'];
    }

    public function hasPlan(): bool
    {
        return $this->who !== null || $this->target !== null || $this->until !== null || $this->budget !== null || $this->changing !== null;
    }

    /** @return BelongsTo<ProcessRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ProcessRun::class, 'run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }
}
