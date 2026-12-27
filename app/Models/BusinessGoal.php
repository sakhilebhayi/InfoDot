<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Business journey, Phase E: a business goal. Its progress is the latest figure the business entered; every figure is kept. It is linked to
 * the library processes the business chose to support it.
 *
 * @property int $id
 * @property string $uuid
 * @property int $team_id
 * @property string $title
 * @property string|null $starter
 * @property string $unit
 * @property string $start_value
 * @property string $target_value
 * @property Carbon $due_on
 * @property string|null $department
 * @property int|null $owner_id
 * @property string $status
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property string|null $closed_note
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read Team $team
 * @property-read User|null $owner
 * @property-read User|null $closer
 * @property-read Collection<int, BusinessGoalEntry> $entries
 * @property-read Collection<int, ProcessTemplate> $templates
 */
class BusinessGoal extends Model
{
    public const OPEN = 'open';

    /** Closed with the target reached, in the words of whoever closed it. */
    public const ACHIEVED = 'achieved';

    /** Closed without reaching the target. */
    public const CLOSED = 'closed';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(fn (self $g) => $g->uuid ??= (string) Str::uuid());
    }

    protected function casts(): array
    {
        return ['start_value' => 'decimal:2', 'target_value' => 'decimal:2', 'due_on' => 'date', 'closed_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<BusinessGoalEntry, $this> newest first */
    public function entries(): HasMany
    {
        return $this->hasMany(BusinessGoalEntry::class, 'goal_id')->orderByDesc('recorded_on')->orderByDesc('id');
    }

    /** @return BelongsToMany<ProcessTemplate, $this> */
    public function templates(): BelongsToMany
    {
        return $this->belongsToMany(ProcessTemplate::class, 'business_goal_processes', 'goal_id', 'process_template_id')->withPivot(['linked_by', 'created_at']);
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /** Whether a good figure is a higher one (sales) or a lower one (costs), from the target the business set. */
    public function goesUp(): bool
    {
        return (float) $this->target_value >= (float) $this->start_value;
    }

    /** The latest figure the business entered, or null before the first. */
    public function latest(): ?BusinessGoalEntry
    {
        return $this->relationLoaded('entries') ? $this->entries->first() : $this->entries()->first();
    }

    /**
     * How far the latest figure has moved from the starting figure towards the target, as a whole percentage from 0 to 100. Null before
     * the first figure. It describes the figures the business entered and nothing more.
     */
    public function share(): ?int
    {
        $latest = $this->latest();
        $span = (float) $this->target_value - (float) $this->start_value;

        if ($latest === null || $span == 0.0) {
            return null;
        }

        return (int) max(0, min(100, round((((float) $latest->value - (float) $this->start_value) / $span) * 100)));
    }

    /** A figure written for reading: no decimals when it is whole. */
    public static function figure(string|float|int|null $value): string
    {
        $n = (float) $value;

        return floor($n) == $n ? number_format($n, 0, '.', ' ') : number_format($n, 2, '.', ' ');
    }
}
