<?php

namespace App\Services\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Solutions;
use App\Models\Steps;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use App\Support\Processes\PlatformActions;
use App\Support\Processes\ProcessShape;
use App\Support\TeamRoles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Knowledge to execution, Phase 1: writing, approving and following a business's processes inside InfoDot. Every change is one
 * transaction that locks the rows it decides on, writes the history, and tells only the people the change is for.
 * Permission checks are the caller's (see ProcessAccess); this class keeps the rules about states.
 */
class ProcessService
{
    /** A step with no hold (W5): what finishing a step, or taking it off hold, writes. */
    private const NO_HOLD = ['hold' => null, 'hold_reason' => null, 'held_by' => null, 'held_at' => null];

    public function __construct(private ProcessAccess $access, private InAppNotices $notices, private StepWork $work, private StepNotices $reminders, private ProcessDocuments $documents) {}

    /**
     * A new process, as a first draft.
     *
     * @param  array{name: string, purpose?: ?string, trigger?: ?string, expected_outcome?: ?string, measures?: ?string, steps: list<array<string, mixed>>, category?: ?string}  $data
     */
    public function create(Team $team, User $user, array $data, ?Solutions $from = null, ?ProcessTemplate $template = null): BusinessProcess
    {
        return DB::transaction(function () use ($team, $user, $data, $from, $template) {
            $process = BusinessProcess::create([
                'team_id' => $team->id,
                'name' => $data['name'],
                'category' => $data['category'] ?? null,
                'owner_id' => $user->id,
                'status' => BusinessProcess::DRAFT,
                'source' => $from ? 'solution' : ($template ? 'template' : 'scratch'),
                'source_solution_id' => $from?->id,
                'source_template_id' => $template?->id,
                'source_template_version' => $template?->version,
                'created_by' => $user->id,
            ]);

            $process->versions()->create([
                'number' => 1,
                'status' => BusinessProcessVersion::DRAFT,
                'drafted_by' => $user->id,
                ...$this->content($data),
            ]);

            BusinessProcessEvent::record($process, $user, match (true) {
                $from !== null => 'created_from_solution',
                $template !== null => 'created_from_template',
                default => 'created',
            }, $from ? ['solution' => $from->id] : ($template ? ['template' => $template->slug, 'version' => $template->version] : null));

            return $process;
        });
    }

    /**
     * A first draft copied from a published template, at the level the business chose. The copy is the business's own and carries every
     * section of the template: the process keeps which template and version it came from, and nothing else ties them together.
     */
    public function createFromTemplate(Team $team, User $user, ProcessTemplate $template, ?string $level = null): BusinessProcess
    {
        return DB::transaction(function () use ($team, $user, $template, $level) {
            $copy = ['name' => Str::limit($template->title, 120, ''), 'category' => Str::limit($template->functionName(), 60, ''),
                'purpose' => trim((string) ($template->purpose ?: $template->summary)), 'level' => ProcessShape::level($level),
                'platforms' => $template->platforms, 'indicators' => $template->indicators, 'steps' => array_slice($template->steps, 0, 50)];

            foreach (array_keys(ProcessShape::SECTIONS) as $field) {
                $copy[$field] ??= $template->getAttribute($field);
            }

            // A template's sections may be longer than a business's own process allows: each is cut to fit, never refused.
            foreach (ProcessShape::SECTIONS as $field => $section) {
                $copy[$field] = Str::limit(trim((string) $copy[$field]), $section['max'], '');
            }

            $process = $this->create($team, $user, $copy, template: $template);

            $process->update([
                'review_months' => in_array($template->review_months, BusinessProcess::REVIEW_MONTHS, true) ? $template->review_months : null,
            ]);

            return $process;
        });
    }

    /** A first draft built from a solution's description and steps. The solution itself is never changed. */
    public function createFromSolution(Team $team, User $user, Solutions $solution): BusinessProcess
    {
        $steps = Steps::where('solution_id', $solution->id)->orderBy('id')->limit(50)->get()
            ->map(fn (Steps $s) => [
                'title' => Str::limit(self::text($s->solution_heading), 160, ''),
                'instructions' => Str::limit(self::text($s->solution_body), 2000, '') ?: null,
                'needs' => null, 'role' => null, 'due_days' => null, 'approval' => false,
            ])
            ->filter(fn (array $s) => $s['title'] !== '')
            ->values()->all();

        return $this->create($team, $user, [
            'name' => Str::limit(trim((string) $solution->solution_title), 120, ''),
            'purpose' => Str::limit(trim((string) $solution->solution_description), 1000, '') ?: null,
            'steps' => $steps ?: [['title' => 'First step', 'instructions' => null, 'needs' => null, 'role' => null, 'due_days' => null, 'approval' => false]],
        ], $solution);
    }

    /**
     * @param  array{name: string, purpose?: ?string, trigger?: ?string, expected_outcome?: ?string, measures?: ?string, steps: list<array<string, mixed>>, change_summary?: ?string, category?: ?string}  $data
     */
    public function saveDraft(BusinessProcessVersion $draft, User $user, array $data): BusinessProcessVersion
    {
        return DB::transaction(function () use ($draft, $user, $data) {
            $draft = BusinessProcessVersion::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->mustBeDraft($draft);

            // Saving a draft that was waiting for approval takes it back: the approvers would otherwise approve words they never read.
            $draft->update([...$this->content($data), 'submitted_at' => null]);

            $process = $draft->process;
            if ($process->status === BusinessProcess::DRAFT) {
                $process->update(['name' => $draft->name, 'category' => $data['category'] ?? $process->category]);
            }

            BusinessProcessEvent::record($process, $user, 'draft_saved', ['version' => $draft->number]);

            return $draft;
        });
    }

    /** The next version of a process in use, starting as a copy of the one in use. Returns the draft already open, if there is one. */
    public function startVersion(BusinessProcess $process, User $user, ?string $level = null): BusinessProcessVersion
    {
        return DB::transaction(function () use ($process, $user, $level) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            // A draft already open is the one to change: asking for another level moves it there, and saving takes it back from approval.
            if ($existing = BusinessProcessVersion::draftOf($process)) {
                if ($level !== null && $existing->level !== ProcessShape::level($level)) {
                    $existing->update(['level' => ProcessShape::level($level), 'submitted_at' => null]);
                    BusinessProcessEvent::record($process, $user, 'level_changed', ['version' => $existing->number, 'level' => $existing->level]);
                }

                return $existing;
            }

            if (! $process->isApproved()) {
                throw ValidationException::withMessages(['process' => 'Only a process in use can have a new version.']);
            }

            $current = $process->currentVersion;
            $draft = $process->versions()->create([
                'number' => (int) $process->versions()->max('number') + 1,
                'status' => BusinessProcessVersion::DRAFT,
                'drafted_by' => $user->id,
                ...$current->only(BusinessProcessVersion::CARRIED),
                ...($level !== null ? ['level' => ProcessShape::level($level)] : []),
            ]);

            BusinessProcessEvent::record($process, $user, 'draft_started', ['version' => $draft->number]);

            return $draft;
        });
    }

    /** A draft thrown away. For a process never approved, the process goes with it: there was nothing else to it. */
    public function discardDraft(BusinessProcessVersion $draft, User $user): ?BusinessProcess
    {
        return DB::transaction(function () use ($draft, $user) {
            $draft = BusinessProcessVersion::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->mustBeDraft($draft);
            $process = $draft->process;

            if ($process->status === BusinessProcess::DRAFT) {
                $process->delete();

                return null;
            }

            $draft->delete();
            BusinessProcessEvent::record($process, $user, 'draft_discarded', ['version' => $draft->number]);

            return $process;
        });
    }

    /** A manager asks the owner and administrators to approve the draft. */
    public function submit(BusinessProcessVersion $draft, User $user): void
    {
        DB::transaction(function () use ($draft, $user) {
            $draft = BusinessProcessVersion::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->mustBeDraft($draft);

            if ($draft->submitted_at !== null) {
                return;
            }

            $draft->update(['submitted_at' => now()]);
            $process = $draft->process;
            BusinessProcessEvent::record($process, $user, 'submitted', ['version' => $draft->number]);

            foreach ($this->approvers($process->team) as $approver) {
                $this->notices->record(UserNotice::PROCESS_APPROVAL_WANTED, $approver, 'process', $process->id, "pa:{$draft->id}", $user);
            }
        });
    }

    /** The draft becomes the version in use; the one before it is kept as history. */
    public function approve(BusinessProcessVersion $draft, User $user): BusinessProcess
    {
        return DB::transaction(function () use ($draft, $user) {
            $process = BusinessProcess::whereKey($draft->process_id)->lockForUpdate()->firstOrFail();
            $draft = BusinessProcessVersion::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->mustBeDraft($draft);

            if ($process->isRetired()) {
                throw ValidationException::withMessages(['process' => 'Bring the process back into use before approving a version of it.']);
            }

            if ($process->current_version_id !== null) {
                BusinessProcessVersion::whereKey($process->current_version_id)->update(['status' => BusinessProcessVersion::SUPERSEDED]);
            }

            $draft->update(['status' => BusinessProcessVersion::APPROVED, 'approved_by' => $user->id, 'approved_at' => now()]);

            $process->update([
                'status' => BusinessProcess::APPROVED,
                'current_version_id' => $draft->id,
                'name' => $draft->name,
                'next_review_on' => $process->review_months ? today()->addMonthsNoOverflow($process->review_months) : $process->next_review_on,
            ]);

            BusinessProcessEvent::record($process, $user, 'approved', ['version' => $draft->number]);
            $this->documents->queue($draft->setRelation('process', $process), $user);

            if ($draft->drafted_by !== null) {
                $this->notices->record(UserNotice::PROCESS_APPROVED, User::find($draft->drafted_by), 'process', $process->id, "pv:{$draft->id}", $user);
            }

            return $process;
        });
    }

    public function retire(BusinessProcess $process, User $user): void
    {
        DB::transaction(function () use ($process, $user) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            if (! $process->isApproved()) {
                throw ValidationException::withMessages(['process' => 'Only a process in use can be retired.']);
            }

            $process->update(['status' => BusinessProcess::RETIRED, 'retired_at' => now()]);
            BusinessProcessEvent::record($process, $user, 'retired');
        });
    }

    public function restore(BusinessProcess $process, User $user): void
    {
        DB::transaction(function () use ($process, $user) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            if (! $process->isRetired()) {
                return;
            }

            $process->update(['status' => BusinessProcess::APPROVED, 'retired_at' => null]);
            BusinessProcessEvent::record($process, $user, 'restored');
        });
    }

    /** Who owns the process, its category and how often it comes up for review. */
    public function saveSettings(BusinessProcess $process, User $user, ?User $owner, ?int $reviewMonths, ?string $category): void
    {
        if ($owner !== null && ! $this->access->drafts($owner, $process->team)) {
            throw ValidationException::withMessages(['owner_id' => 'Choose the owner, an administrator or a manager of this business.']);
        }

        DB::transaction(function () use ($process, $user, $owner, $reviewMonths, $category) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();
            $changedMonths = $reviewMonths !== $process->review_months;

            $process->update([
                'owner_id' => $owner?->id,
                'category' => $category,
                'review_months' => $reviewMonths,
                'next_review_on' => $reviewMonths === null ? null
                    : ($changedMonths || $process->next_review_on === null ? today()->addMonthsNoOverflow($reviewMonths) : $process->next_review_on),
            ]);

            BusinessProcessEvent::record($process, $user, 'settings_saved', ['owner' => $owner?->id, 'review_months' => $reviewMonths]);
        });
    }

    /** The process was looked at and still describes the work: the next review moves on by the interval. */
    public function markReviewed(BusinessProcess $process, User $user): void
    {
        DB::transaction(function () use ($process, $user) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            if (! $process->isApproved() || $process->review_months === null) {
                return;
            }

            $process->update(['next_review_on' => today()->addMonthsNoOverflow($process->review_months)]);
            BusinessProcessEvent::record($process, $user, 'reviewed');
        });
    }

    /**
     * A run of the version in use. Each step is copied into the run, so a later version changes nothing in it.
     *
     * @param  array<int, int|null>  $assignees  position => user id
     */
    public function startRun(BusinessProcess $process, User $user, ?string $label, array $assignees): ProcessRun
    {
        $team = $process->team;
        $members = $this->members($team);

        return DB::transaction(function () use ($process, $user, $label, $assignees, $team, $members) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            if (! $process->isApproved() || $process->current_version_id === null) {
                throw ValidationException::withMessages(['process' => 'Only a process in use can be started.']);
            }

            $version = $process->currentVersion;
            $offered = $this->work->offered($team);
            $run = ProcessRun::create([
                'team_id' => $team->id, 'process_id' => $process->id, 'version_id' => $version->id,
                'label' => $label !== null && trim($label) !== '' ? Str::limit(trim($label), 120, '') : null,
                'status' => ProcessRun::OPEN, 'started_by' => $user->id,
            ]);

            foreach ($version->stepsForLevel() as $i => $s) {
                $assignee = isset($assignees[$i]) ? $members->get((int) $assignees[$i]) : null;
                $this->mustSuit($team, $assignee, $s['approval'], "assignees.$i");

                // A step the version says is done on a Dot platform is sent there, if the business holds it and it is switched on.
                // An approval stays in InfoDot: only the owner or an administrator may give it.
                $platform = isset($s['tool']) && ! $s['approval'] && isset($offered[$s['tool']]) ? $s['tool'] : null;

                // Onboarding and offboarding are about one person: the step must be given to them. A document need not be.
                if ($platform !== null && isset($s['tool_kind']) && StepWork::needsPerson($s['tool_kind']) && $assignee === null) {
                    throw ValidationException::withMessages(["assignees.$i" => 'Choose '.StepWork::who($s['tool_kind']).': this step starts '.StepWork::record($s['tool_kind']).' in '.$this->work->label($platform).'.']);
                }

                $step = $run->steps()->create([
                    'uuid' => (string) Str::uuid(),
                    'platform' => $platform,
                    'platform_kind' => $platform !== null ? ($s['tool_kind'] ?? null) : null,
                    'platform_action' => PlatformActions::key($s['action'] ?? null),
                    'platform_status' => $platform !== null ? StepWork::SENDING : null,
                    'position' => $i + 1,
                    'title' => $s['title'],
                    'instructions' => $s['instructions'] ?? null,
                    'needs' => $s['needs'] ?? null,
                    'responsible_role' => $s['role'] ?? null,
                    'needs_approval' => $s['approval'],
                    'assignee_id' => $assignee?->id,
                    'due_on' => isset($s['due_days']) ? today()->addDays($s['due_days']) : null,
                ]);

                if ($assignee !== null) {
                    $this->notices->record(UserNotice::PROCESS_STEP_ASSIGNED, $assignee, 'process', $process->id, "ps:{$step->id}:{$assignee->id}", $user);
                    $this->reminders->assigned($step->setRelation('run', $run->setRelation('process', $process)), $assignee, $user);
                }
            }

            BusinessProcessEvent::record($process, $user, 'run_started', ['version' => $version->number, 'label' => $run->label], $run);

            return $run;
        });
    }

    public function assign(ProcessRunStep $step, User $user, ?User $assignee): void
    {
        $team = $step->run->process->team;
        $assignee = $assignee !== null ? $this->members($team)->get($assignee->id) : null;
        $this->mustSuit($team, $assignee, $step->needs_approval, 'assignee_id');

        DB::transaction(function () use ($step, $user, $assignee) {
            $step = ProcessRunStep::whereKey($step->id)->lockForUpdate()->firstOrFail();
            $run = $step->run;

            if (! $run->isOpen() || $step->isDone()) {
                throw ValidationException::withMessages(['assignee_id' => 'This step can no longer be given to someone else.']);
            }

            if ((int) $step->assignee_id === (int) $assignee?->id) {
                return;
            }

            $step->update(['assignee_id' => $assignee?->id]);
            BusinessProcessEvent::record($run->process, $user, 'step_assigned', ['step' => $step->position, 'to' => $assignee?->id], $run);

            if ($assignee !== null) {
                $this->notices->record(UserNotice::PROCESS_STEP_ASSIGNED, $assignee, 'process', $run->process_id, "ps:{$step->id}:{$assignee->id}", $user);
                $this->reminders->assigned($step, $assignee, $user);
            }
        });
    }

    /** Marks a step done. When it was the last one open, the run is finished. */
    /** Mark a step done. `$via` names the Dot platform that reported it finished; `$user` may then be nobody InfoDot knows. */
    public function tick(ProcessRunStep $step, ?User $user, ?string $note, ?string $via = null): void
    {
        DB::transaction(function () use ($step, $user, $note, $via) {
            $run = ProcessRun::whereKey($step->run_id)->lockForUpdate()->firstOrFail();
            $step = ProcessRunStep::whereKey($step->id)->lockForUpdate()->firstOrFail();

            if (! $run->isOpen() || $step->isDone()) {
                return;
            }

            $changes = ['done_by' => $user?->id, 'done_at' => now(), 'note' => $note !== null && trim($note) !== '' ? Str::limit(trim($note), 500, '') : null,
                'outcome' => $via === null ? ProcessRunStep::DONE : ProcessRunStep::VERIFIED, 'sign_off_asked_by' => null, 'sign_off_asked_at' => null,
                ...self::NO_HOLD];

            // Ticked here before its platform took it: the record is no longer wanted.
            if ($via === null && $step->platform_status === StepWork::SENDING) {
                $changes['platform_status'] = StepWork::SKIPPED;
                $changes['platform_note'] = null;
            }

            $step->update($changes);
            BusinessProcessEvent::record($run->process, $user, $via === null ? 'step_done' : 'step_done_on_platform', array_filter(['step' => $step->position, 'via' => $via]), $run);

            $this->finishIfLast($run, $user);
        });
    }

    /**
     * Marks a step as not needed for this business, with the reason. It counts as finished, so a run whose other steps are done is finished;
     * reopening the step brings it back. A step live on a Dot platform is finished there instead.
     */
    public function markNotApplicable(ProcessRunStep $step, User $user, string $reason): void
    {
        DB::transaction(function () use ($step, $user, $reason) {
            $run = ProcessRun::whereKey($step->run_id)->lockForUpdate()->firstOrFail();
            $step = ProcessRunStep::whereKey($step->id)->lockForUpdate()->firstOrFail();

            if (! $run->isOpen() || $step->isDone()) {
                return;
            }

            if ($this->work->heldElsewhere($step)) {
                throw ValidationException::withMessages(['reason' => 'This step is done in '.$this->work->label((string) $step->platform).'. Close it there.']);
            }

            $changes = ['done_by' => $user->id, 'done_at' => now(), 'note' => Str::limit(trim($reason), 500, ''), 'outcome' => ProcessRunStep::NOT_APPLICABLE,
                'sign_off_asked_by' => null, 'sign_off_asked_at' => null, ...self::NO_HOLD];

            if ($step->platform_status === StepWork::SENDING) {
                $changes['platform_status'] = StepWork::SKIPPED;
                $changes['platform_note'] = null;
            }

            $step->update($changes);
            BusinessProcessEvent::record($run->process, $user, 'step_not_applicable', ['step' => $step->position], $run);
            $this->finishIfLast($run, $user);
        });
    }

    /**
     * The person who did the work of a step that needs sign-off says it is ready; the owner and administrators are told. The step stays
     * open until one of them marks it done.
     */
    public function askSignOff(ProcessRunStep $step, User $user): void
    {
        DB::transaction(function () use ($step, $user) {
            $run = ProcessRun::whereKey($step->run_id)->lockForUpdate()->firstOrFail();
            $step = ProcessRunStep::whereKey($step->id)->lockForUpdate()->firstOrFail();

            if (! $run->isOpen() || $step->isDone() || ! $step->needs_approval || $step->sign_off_asked_at !== null) {
                return;
            }

            $step->update(['sign_off_asked_by' => $user->id, 'sign_off_asked_at' => now()]);
            BusinessProcessEvent::record($run->process, $user, 'step_sign_off_asked', ['step' => $step->position], $run);

            $team = $run->process->team;
            foreach ($this->members($team) as $member) {
                if ((int) $member->id !== (int) $user->id && $this->access->approves($member, $team)) {
                    $this->notices->record(UserNotice::PROCESS_SIGN_OFF_WANTED, $member, 'process', $run->process_id, "so:{$step->id}:{$member->id}", $user);
                }
            }
        });
    }

    /**
     * W5: an unfinished step is waiting for information or blocked, with the reason. It stays unfinished; saying it again replaces the
     * reason. A step live on a Dot platform can be held too: the hold is about the work, wherever it is done.
     */
    public function hold(ProcessRunStep $step, User $user, string $hold, string $reason): void
    {
        if (! isset(ProcessRunStep::HOLDS[$hold])) {
            throw ValidationException::withMessages(['hold' => 'Choose waiting for information or blocked.']);
        }

        DB::transaction(function () use ($step, $user, $hold, $reason) {
            $run = ProcessRun::whereKey($step->run_id)->lockForUpdate()->firstOrFail();
            $step = ProcessRunStep::whereKey($step->id)->lockForUpdate()->firstOrFail();

            if (! $run->isOpen() || $step->isDone()) {
                return;
            }

            $step->update(['hold' => $hold, 'hold_reason' => Str::limit(trim($reason), 500, ''), 'held_by' => $user->id, 'held_at' => now()]);
            BusinessProcessEvent::record($run->process, $user, $hold === ProcessRunStep::BLOCKED ? 'step_blocked' : 'step_waiting', ['step' => $step->position, 'reason' => Str::limit(trim($reason), 500, '')], $run);
        });
    }

    /** W5: the information arrived or the block is gone; the step is back to where it was. */
    public function release(ProcessRunStep $step, User $user): void
    {
        DB::transaction(function () use ($step, $user) {
            $run = ProcessRun::whereKey($step->run_id)->lockForUpdate()->firstOrFail();
            $step = ProcessRunStep::whereKey($step->id)->lockForUpdate()->firstOrFail();

            if (! $run->isOpen() || ! $step->isHeld()) {
                return;
            }

            $step->update(self::NO_HOLD);
            BusinessProcessEvent::record($run->process, $user, 'step_released', ['step' => $step->position], $run);
        });
    }

    private function finishIfLast(ProcessRun $run, ?User $user): void
    {
        if (! $run->steps()->whereNull('done_at')->exists()) {
            $run->update(['status' => ProcessRun::DONE, 'completed_at' => now()]);
            BusinessProcessEvent::record($run->process, $user, 'run_done', null, $run);
        }
    }

    public function reopen(ProcessRunStep $step, ?User $user, ?string $via = null): void
    {
        DB::transaction(function () use ($step, $user, $via) {
            $run = ProcessRun::whereKey($step->run_id)->lockForUpdate()->firstOrFail();
            $step = ProcessRunStep::whereKey($step->id)->lockForUpdate()->firstOrFail();

            if (! $run->isOpen() || ! $step->isDone()) {
                return;
            }

            $step->update(['done_by' => null, 'done_at' => null, 'note' => null, 'outcome' => null]);
            BusinessProcessEvent::record($run->process, $user, $via === null ? 'step_reopened' : 'step_reopened_on_platform', array_filter(['step' => $step->position, 'via' => $via]), $run);
        });
    }

    public function cancelRun(ProcessRun $run, User $user): void
    {
        DB::transaction(function () use ($run, $user) {
            $run = ProcessRun::whereKey($run->id)->lockForUpdate()->firstOrFail();

            if (! $run->isOpen()) {
                return;
            }

            $run->update(['status' => ProcessRun::CANCELLED, 'cancelled_at' => now()]);
            BusinessProcessEvent::record($run->process, $user, 'run_cancelled', null, $run);
        });
    }

    /**
     * Each process in use whose review date has come: its owner is told once for that date (the business owner when the process has
     * no owner, or its owner has left). Returns how many were told.
     */
    public function sendReviewReminders(): int
    {
        $sent = 0;

        BusinessProcess::with('team')->where('status', BusinessProcess::APPROVED)->whereNotNull('next_review_on')
            ->whereDate('next_review_on', '<=', today())
            ->chunkById(200, function ($processes) use (&$sent) {
                foreach ($processes as $process) {
                    $owner = $process->owner_id ? User::find($process->owner_id) : null;
                    if ($owner === null || ! $this->access->drafts($owner, $process->team)) {
                        $owner = User::find($process->team->user_id);
                    }

                    $ref = "pr:{$process->id}:".$process->next_review_on->format('Ymd');
                    $sent += (int) $this->notices->record(UserNotice::PROCESS_REVIEW_DUE, $owner, 'process', $process->id, $ref);
                }
            });

        return $sent;
    }

    /** @return Collection<int, User> keyed by id: everyone in the business, owner included. */
    public function members(Team $team): Collection
    {
        return $team->allUsers()->keyBy('id');
    }

    /** @return list<User> */
    private function approvers(Team $team): array
    {
        return $team->allUsers()->filter(fn (User $u) => $this->access->approves($u, $team))->values()->all();
    }

    private function mustSuit(Team $team, ?User $assignee, bool $approval, string $field): void
    {
        if ($assignee !== null && $approval && ! $this->access->approves($assignee, $team)) {
            throw ValidationException::withMessages([$field => 'An approval step can only be given to the owner or an administrator.']);
        }
    }

    private function mustBeDraft(BusinessProcessVersion $version): void
    {
        if (! $version->isDraft()) {
            throw ValidationException::withMessages(['version' => 'This version was approved, so it can no longer be changed. Start a new version instead.']);
        }
    }

    /**
     * The words of a version from validated input, with each step reduced to the fields a version keeps.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function content(array $data): array
    {
        $blank = fn ($v) => is_string($v) && trim($v) !== '' ? trim($v) : null;

        $content = ['name' => trim((string) $data['name']), 'level' => ProcessShape::level($data['level'] ?? null)];
        foreach (array_keys(ProcessShape::SECTIONS) as $field) {
            $content[$field] = $blank($data[$field] ?? null);
        }

        return $content + [
            'change_summary' => $blank($data['change_summary'] ?? null),
            'platforms' => ProcessShape::platforms($data['platforms'] ?? []) ?: null,
            'indicators' => ProcessShape::indicators($data['indicators'] ?? []) ?: null,
            'steps' => array_values(array_map(fn (array $s) => self::withTool([
                'title' => trim((string) $s['title']),
                'instructions' => $blank($s['instructions'] ?? null),
                'needs' => $blank($s['needs'] ?? null),
                'role' => in_array($s['role'] ?? null, [TeamRoles::OWNER, ...TeamRoles::ASSIGNABLE], true) ? $s['role'] : null,
                'due_days' => isset($s['due_days']) && $s['due_days'] !== '' ? (int) $s['due_days'] : null,
                'approval' => filter_var($s['approval'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'level' => ProcessShape::level($s['level'] ?? null),
            ] + self::withAction($s['action'] ?? null), $s['tool'] ?? null), $data['steps'])),
        ];
    }

    /**
     * Where a step is done: kept only when it names a Dot platform that takes process steps, so a step ticked in InfoDot
     * is stored as it was before Phase 3. An approval always stays in InfoDot.
     *
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private static function withTool(array $step, mixed $tool): array
    {
        $choice = $step['approval'] ? null : StepWork::parseChoice($tool);

        if ($choice !== null) {
            $step['tool'] = $choice[0];

            if ($choice[1] !== null) {
                $step['tool_kind'] = $choice[1];
            }
        }

        return $step;
    }

    /**
     * Phase C3: the Dot platform page a step opens, kept only when it is in the register.
     *
     * @return array{action?: string}
     */
    public static function withAction(mixed $action): array
    {
        $key = PlatformActions::key($action);

        return $key !== null ? ['action' => $key] : [];
    }

    /** A solution step's heading or body: stored as text, though the old cast calls it an array. */
    private static function text(mixed $value): string
    {
        return trim(is_array($value) ? implode("\n", array_map('strval', $value)) : (string) $value);
    }
}
