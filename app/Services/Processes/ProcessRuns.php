<?php

namespace App\Services\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use App\Services\Results\Milestones;
use App\Support\Processes\PlatformActions;
use App\Support\Processes\Rhythm;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Refactoring Phase 2d, from ProcessService: following a process in use. A run copies the steps of the version in use; each step is given
 * to someone, done, set aside, signed off or reopened, and the run finishes when the last step does. Permission checks are the caller's.
 */
final class ProcessRuns
{
    /** A step with no hold (W5): what finishing a step, or taking it off hold, writes. */
    private const NO_HOLD = ['hold' => null, 'hold_reason' => null, 'held_by' => null, 'held_at' => null];

    public function __construct(private ProcessAccess $access, private InAppNotices $notices, private StepWork $work, private StepNotices $reminders) {}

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
                $step = $run->steps()->create($this->stepRow($s, $i, $assignee, $offered));

                if ($assignee !== null) {
                    $this->notices->record(UserNotice::PROCESS_STEP_ASSIGNED, $assignee, 'process', $process->id, "ps:{$step->id}:{$assignee->id}", $user);
                    $this->reminders->assigned($step->setRelation('run', $run->setRelation('process', $process)), $assignee, $user);
                }
            }

            // Guided onboarding G4: whatever started it, this is the one that was due.
            if ($process->isDueAgain()) {
                $process->moveOn();
            }

            BusinessProcessEvent::record($process, $user, 'run_started', ['version' => $version->number, 'label' => $run->label], $run);

            return $run;
        });
    }

    /**
     * The row a run keeps for one step of the version in use, at position `$i + 1`. Refuses a platform step about one person that was
     * given to nobody.
     *
     * @param  array<string, mixed>  $s
     * @param  array<string, mixed>  $offered  the Dot platforms this business holds and has switched on
     * @return array<string, mixed>
     */
    private function stepRow(array $s, int $i, ?User $assignee, array $offered): array
    {
        // A step the version says is done on a Dot platform is sent there, if the business holds it and it is switched on.
        // An approval stays in InfoDot: only the owner or an administrator may give it.
        $platform = isset($s['tool']) && ! $s['approval'] && isset($offered[$s['tool']]) ? $s['tool'] : null;

        // Onboarding and offboarding are about one person: the step must be given to them. A document need not be.
        if ($platform !== null && isset($s['tool_kind']) && StepWork::needsPerson($s['tool_kind']) && $assignee === null) {
            throw ValidationException::withMessages(["assignees.$i" => 'Choose '.StepWork::who($s['tool_kind']).': this step starts '.StepWork::record($s['tool_kind']).' in '.$this->work->label($platform).'.']);
        }

        return [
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
            'due_on' => isset($s['due_days']) ? Rhythm::today()->addDays($s['due_days']) : null,
        ];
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

    /**
     * Marks a step done; when it was the last one open, the run is finished. `$via` names the Dot platform that reported it finished;
     * `$user` may then be nobody InfoDot knows.
     */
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
            app(Milestones::class)->runFinished($run, $user);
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

    /** @return Collection<int, User> keyed by id: everyone in the business, owner included. */
    public function members(Team $team): Collection
    {
        return $team->allUsers()->keyBy('id');
    }

    private function mustSuit(Team $team, ?User $assignee, bool $approval, string $field): void
    {
        if ($assignee !== null && $approval && ! $this->access->approves($assignee, $team)) {
            throw ValidationException::withMessages([$field => 'An approval step can only be given to the owner or an administrator.']);
        }
    }
}
