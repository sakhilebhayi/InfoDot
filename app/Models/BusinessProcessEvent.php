<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change to a process or one of its runs: who did what, and when. Append-only; shown on the process page to the people who
 * may see the process.
 *
 * @property int $id
 * @property int $team_id
 * @property int $process_id
 * @property int|null $run_id
 * @property int|null $user_id
 * @property string $action
 * @property array<string, mixed>|null $detail
 * @property Carbon $created_at
 * @property-read User|null $user
 * @property-read ProcessRun|null $run
 */
class BusinessProcessEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** How each action reads in the history. */
    public const ACTIONS = [
        'created' => 'Started a draft',
        'created_from_solution' => 'Started a draft from a solution',
        'created_from_template' => 'Started a draft from a template',
        'draft_saved' => 'Saved the draft',
        'draft_started' => 'Started a new version',
        'level_changed' => 'Moved the draft to another level',
        'draft_discarded' => 'Discarded the draft',
        'submitted' => 'Asked for approval',
        'approved' => 'Approved a version',
        'retired' => 'Retired the process',
        'restored' => 'Brought the process back into use',
        'settings_saved' => 'Changed the owner or review',
        'department_changed' => 'Moved it to another department',
        'reviewed' => 'Reviewed it and kept it as it is',
        'run_started' => 'Started a run',
        'step_done' => 'Marked a step done',
        'step_reopened' => 'Reopened a step',
        'step_done_on_platform' => 'A step was finished on a Dot platform',
        'step_reopened_on_platform' => 'A step was opened again on a Dot platform',
        'step_assigned' => 'Gave a step to someone',
        'step_not_applicable' => 'Set a step aside as not needed',
        'step_sign_off_asked' => 'Asked for a step to be signed off',
        'step_waiting' => 'Said a step is waiting for information',
        'step_blocked' => 'Said a step is blocked',
        'step_released' => 'Took a step off hold',
        'saved_to_files' => 'Saved the procedure in Dot.Files',
        'form_linked' => 'Linked a form that starts this process',
        'form_unlinked' => 'Removed the form that started this process',
        'run_started_by_form' => 'A form copy started a run',
        'run_started_by_enquiry' => 'Started a run from a customer enquiry',
        'form_start_refused' => 'A form copy could not start a run',
        'repeat_set' => 'Set how often it comes round',
        'repeat_stopped' => 'Stopped it coming round',
        'repeat_skipped' => 'Skipped it this time',
        'run_done' => 'Finished a run',
        'run_cancelled' => 'Cancelled a run',
    ];

    protected function casts(): array
    {
        return ['detail' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ProcessRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ProcessRun::class, 'run_id');
    }

    public function label(): string
    {
        return self::ACTIONS[$this->action] ?? str_replace('_', ' ', $this->action);
    }

    /** @param array<string, mixed>|null $detail */
    public static function record(BusinessProcess $process, ?User $user, string $action, ?array $detail = null, ?ProcessRun $run = null): self
    {
        return self::create([
            'team_id' => $process->team_id,
            'process_id' => $process->id,
            'run_id' => $run?->id,
            'user_id' => $user?->id,
            'action' => $action,
            'detail' => $detail,
            'created_at' => now(),
        ]);
    }
}
