<?php

namespace App\Models;

use App\Support\Processes\Rhythm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A process a business keeps (knowledge to execution, Phase 1): how a piece of its work is done, step by step. The words live in
 * versions; this row says which version is in use, who owns the process and when it is next reviewed.
 *
 * Draft: no version has been approved yet. Approved: a version is in use (a newer draft may be waiting). Retired: no longer followed;
 * its history stays.
 *
 * @property int $id
 * @property string $uuid
 * @property int $team_id
 * @property string $name
 * @property string|null $category
 * @property string|null $department
 * @property int|null $owner_id
 * @property string $status
 * @property int|null $current_version_id
 * @property int|null $review_months
 * @property Carbon|null $next_review_on
 * @property string $source
 * @property int|null $source_solution_id
 * @property int|null $source_template_id
 * @property int|null $source_template_version
 * @property int|null $created_by
 * @property Carbon|null $retired_at
 * @property string|null $files_document_uuid
 * @property string|null $files_document_url
 * @property string|null $start_form_id
 * @property string|null $start_form_title
 * @property int|null $start_form_linked_by
 * @property string|null $repeats
 * @property Carbon|null $repeats_from
 * @property Carbon|null $repeats_next_on
 * @property bool $repeats_start
 * @property int|null $repeats_by
 * @property string|null $usual the list of database/journey/usual_week.php it was made from
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Team $team
 * @property-read User|null $owner
 * @property-read Solutions|null $sourceSolution
 * @property-read ProcessTemplate|null $sourceTemplate
 * @property-read BusinessProcessVersion|null $currentVersion
 * @property-read BusinessProcessVersion|null $draft
 */
class BusinessProcess extends Model
{
    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const RETIRED = 'retired';

    /** How often a process may be set to come up for review, in months. */
    public const REVIEW_MONTHS = [3, 6, 12, 24];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(fn (self $p) => $p->uuid ??= (string) Str::uuid());
    }

    protected function casts(): array
    {
        return ['next_review_on' => 'date', 'retired_at' => 'datetime', 'repeats_from' => 'date', 'repeats_next_on' => 'date', 'repeats_start' => 'boolean'];
    }

    /** Guided onboarding G4: it comes round, and its next date is here or has gone by. */
    public function isDueAgain(): bool
    {
        return $this->repeats !== null && $this->repeats_next_on !== null && $this->repeats_next_on->toDateString() <= Rhythm::today()->toDateString();
    }

    /** To the first date after today, passing over every one that went by. */
    public function moveOn(): void
    {
        if ($this->repeats !== null && $this->repeats_from !== null) {
            $this->update(['repeats_next_on' => Rhythm::next($this->repeats, $this->repeats_from, Rhythm::today())]);
        }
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

    /** @return BelongsTo<Solutions, $this> */
    public function sourceSolution(): BelongsTo
    {
        return $this->belongsTo(Solutions::class, 'source_solution_id');
    }

    /** @return BelongsTo<ProcessTemplate, $this> */
    public function sourceTemplate(): BelongsTo
    {
        return $this->belongsTo(ProcessTemplate::class, 'source_template_id');
    }

    /** @return BelongsTo<BusinessProcessVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(BusinessProcessVersion::class, 'current_version_id');
    }

    /** @return HasMany<BusinessProcessVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(BusinessProcessVersion::class, 'process_id');
    }

    /** The version being written, if there is one. At most one exists at a time. @return HasOne<BusinessProcessVersion, $this> */
    public function draft(): HasOne
    {
        return $this->hasOne(BusinessProcessVersion::class, 'process_id')->where('status', BusinessProcessVersion::DRAFT);
    }

    /** @return HasMany<ProcessRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(ProcessRun::class, 'process_id');
    }

    /** @return HasMany<BusinessProcessEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(BusinessProcessEvent::class, 'process_id');
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    public function isRetired(): bool
    {
        return $this->status === self::RETIRED;
    }

    public function reviewIsDue(): bool
    {
        return $this->isApproved() && $this->next_review_on !== null && $this->next_review_on->lte(Rhythm::today());
    }
}
