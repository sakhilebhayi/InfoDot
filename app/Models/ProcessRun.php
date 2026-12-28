<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One time a business follows a process, pinned to the version it was started from: a later version changes nothing here.
 *
 * @property int $id
 * @property string $uuid
 * @property int $team_id
 * @property int $process_id
 * @property int $version_id
 * @property string|null $label
 * @property string $status
 * @property int|null $started_by
 * @property string|null $source
 * @property string|null $source_label
 * @property string|null $source_url
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read BusinessProcess $process
 * @property-read BusinessProcessVersion $version
 * @property-read User|null $starter
 * @property-read Collection<int, ProcessRunStep> $steps
 * @property-read CustomerTry|null $customerTry
 */
class ProcessRun extends Model
{
    public const OPEN = 'open';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(fn (self $r) => $r->uuid ??= (string) Str::uuid());
    }

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<BusinessProcess, $this> */
    public function process(): BelongsTo
    {
        return $this->belongsTo(BusinessProcess::class, 'process_id');
    }

    /** @return BelongsTo<BusinessProcessVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(BusinessProcessVersion::class, 'version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** @return HasMany<ProcessRunStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(ProcessRunStep::class, 'run_id')->orderBy('position');
    }

    /** @return HasOne<CustomerTry, $this> set when the process is a way of finding customers */
    public function customerTry(): HasOne
    {
        return $this->hasOne(CustomerTry::class, 'run_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }
}
