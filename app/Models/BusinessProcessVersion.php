<?php

namespace App\Models;

use App\Support\Processes\ProcessShape;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One version of a process, kept whole. A draft can be edited; once approved it never changes again, and the next edit
 * becomes a new version. A superseded version stays readable, and runs started from it keep following it.
 *
 * Each step: title, instructions, needs (what to have ready), role (who does it: owner, admin, manager or member, or none),
 * due_days (days after the run starts), approval (true when only the owner or an administrator may mark it done).
 *
 * @property int $id
 * @property int $process_id
 * @property int $number
 * @property string $status
 * @property string $name
 * @property string|null $purpose
 * @property string|null $trigger
 * @property string|null $expected_outcome
 * @property string|null $measures
 * @property string $level essential, structured or advanced: the steps up to it are shown and run
 * @property string|null $prerequisites
 * @property string|null $required_information
 * @property string|null $resources
 * @property string|null $involved
 * @property string|null $approvers
 * @property string|null $duration
 * @property string|null $documents
 * @property string|null $common_mistakes
 * @property string|null $examples
 * @property string|null $scripts words to say or write
 * @property string|null $troubleshooting
 * @property string|null $improvement
 * @property string|null $completion_criteria
 * @property list<string>|null $platforms registry keys of the Dot platforms that help
 * @property list<array{name: string, unit: ?string, how: ?string}>|null $indicators
 * @property list<array{title: string, instructions: ?string, needs: ?string, role: ?string, due_days: ?int, approval: bool, level?: string, tool?: string, tool_kind?: string}> $steps
 * @property string|null $change_summary
 * @property int|null $drafted_by
 * @property Carbon|null $submitted_at
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $files_status
 * @property int|null $files_person_id
 * @property string|null $files_note
 * @property int $files_tries
 * @property int|null $files_version
 * @property Carbon|null $files_next_try_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read BusinessProcess $process
 * @property-read User|null $drafter
 * @property-read User|null $approver
 */
class BusinessProcessVersion extends Model
{
    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const SUPERSEDED = 'superseded';

    /** The words and steps; an approved version refuses any change to them. */
    public const CONTENT = ['name', 'level', 'purpose', 'trigger', 'expected_outcome', 'measures', 'steps', 'change_summary', 'prerequisites',
        'required_information', 'resources', 'involved', 'approvers', 'duration', 'documents', 'common_mistakes', 'completion_criteria',
        ...ProcessShape::EXTRA_SECTIONS, 'platforms', 'indicators'];

    /** What a new version copies from the one before it: everything but the note of what changed. */
    public const CARRIED = ['name', 'level', 'purpose', 'trigger', 'expected_outcome', 'measures', 'steps', 'prerequisites', 'required_information',
        'resources', 'involved', 'approvers', 'duration', 'documents', 'common_mistakes', 'completion_criteria', ...ProcessShape::EXTRA_SECTIONS,
        'platforms', 'indicators'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // An approved version is a record of what the business agreed. Nothing may rewrite it, whatever code path tries.
        static::updating(function (self $v) {
            if ($v->getOriginal('status') !== self::DRAFT && $v->isDirty(self::CONTENT)) {
                throw new LogicException('An approved process version cannot be changed. Edit the process to make a new version.');
            }
        });
    }

    protected function casts(): array
    {
        return ['steps' => 'array', 'platforms' => 'array', 'indicators' => 'array', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'files_next_try_at' => 'datetime'];
    }

    /** @return BelongsTo<BusinessProcess, $this> */
    public function process(): BelongsTo
    {
        return $this->belongsTo(BusinessProcess::class, 'process_id');
    }

    /** @return BelongsTo<User, $this> */
    public function drafter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'drafted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** The version being written for a process, if there is one. */
    public static function draftOf(BusinessProcess $process): ?self
    {
        return self::where('process_id', $process->id)->where('status', self::DRAFT)->first();
    }

    /**
     * The steps this version shows and runs: those at or below its level.
     *
     * @return list<array<string, mixed>>
     */
    public function stepsForLevel(): array
    {
        return ProcessShape::stepsFor($this->steps, $this->level);
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }
}
