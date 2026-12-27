<?php

namespace App\Services\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Knowledge to execution, Phase 1: writing, approving and following a business's processes inside InfoDot. Every change is one
 * transaction that locks the rows it decides on, writes the history, and tells only the people the change is for.
 * Permission checks are the caller's (see ProcessAccess); this class keeps the rules about states.
 *
 * Refactoring Phase 2d: the work is done by ProcessDrafts (writing and approving versions), ProcessRuns (following a process) and
 * ProcessUpkeep (retiring, settings and reviews). This class stays the one door every caller uses, so none of them changed.
 */
class ProcessService
{
    public function __construct(private ProcessDrafts $drafts, private ProcessRuns $runs, private ProcessUpkeep $upkeep) {}

    /**
     * A new process, as a first draft.
     *
     * @param  array{name: string, purpose?: ?string, trigger?: ?string, expected_outcome?: ?string, measures?: ?string, steps: list<array<string, mixed>>, category?: ?string}  $data
     */
    public function create(Team $team, User $user, array $data, ?Solutions $from = null, ?ProcessTemplate $template = null): BusinessProcess
    {
        return $this->drafts->create($team, $user, $data, $from, $template);
    }

    /**
     * A first draft copied from a published template, at the level the business chose. The copy is the business's own and carries every
     * section of the template: the process keeps which template and version it came from, and nothing else ties them together.
     */
    public function createFromTemplate(Team $team, User $user, ProcessTemplate $template, ?string $level = null): BusinessProcess
    {
        return $this->drafts->createFromTemplate($team, $user, $template, $level);
    }

    /** A first draft built from a solution's description and steps. The solution itself is never changed. */
    public function createFromSolution(Team $team, User $user, Solutions $solution): BusinessProcess
    {
        return $this->drafts->createFromSolution($team, $user, $solution);
    }

    /**
     * @param  array{name: string, purpose?: ?string, trigger?: ?string, expected_outcome?: ?string, measures?: ?string, steps: list<array<string, mixed>>, change_summary?: ?string, category?: ?string}  $data
     */
    public function saveDraft(BusinessProcessVersion $draft, User $user, array $data): BusinessProcessVersion
    {
        return $this->drafts->saveDraft($draft, $user, $data);
    }

    /** The next version of a process in use, starting as a copy of the one in use. Returns the draft already open, if there is one. */
    public function startVersion(BusinessProcess $process, User $user, ?string $level = null): BusinessProcessVersion
    {
        return $this->drafts->startVersion($process, $user, $level);
    }

    /** A draft thrown away. For a process never approved, the process goes with it: there was nothing else to it. */
    public function discardDraft(BusinessProcessVersion $draft, User $user): ?BusinessProcess
    {
        return $this->drafts->discardDraft($draft, $user);
    }

    /** A manager asks the owner and administrators to approve the draft. */
    public function submit(BusinessProcessVersion $draft, User $user): void
    {
        $this->drafts->submit($draft, $user);
    }

    /** The draft becomes the version in use; the one before it is kept as history. */
    public function approve(BusinessProcessVersion $draft, User $user): BusinessProcess
    {
        return $this->drafts->approve($draft, $user);
    }

    /**
     * Phase C3: the Dot platform page a step opens, kept only when it is in the register.
     *
     * @return array{action?: string}
     */
    public static function withAction(mixed $action): array
    {
        return ProcessDrafts::withAction($action);
    }

    /**
     * A run of the version in use. Each step is copied into the run, so a later version changes nothing in it.
     *
     * @param  array<int, int|null>  $assignees  position => user id
     */
    public function startRun(BusinessProcess $process, User $user, ?string $label, array $assignees): ProcessRun
    {
        return $this->runs->startRun($process, $user, $label, $assignees);
    }

    public function assign(ProcessRunStep $step, User $user, ?User $assignee): void
    {
        $this->runs->assign($step, $user, $assignee);
    }

    /**
     * Marks a step done; when it was the last one open, the run is finished. `$via` names the Dot platform that reported it finished;
     * `$user` may then be nobody InfoDot knows.
     */
    public function tick(ProcessRunStep $step, ?User $user, ?string $note, ?string $via = null): void
    {
        $this->runs->tick($step, $user, $note, $via);
    }

    /**
     * Marks a step as not needed for this business, with the reason. It counts as finished, so a run whose other steps are done is finished;
     * reopening the step brings it back. A step live on a Dot platform is finished there instead.
     */
    public function markNotApplicable(ProcessRunStep $step, User $user, string $reason): void
    {
        $this->runs->markNotApplicable($step, $user, $reason);
    }

    /** W5: an unfinished step is waiting for information or blocked, with the reason (see ProcessRuns::hold). */
    public function hold(ProcessRunStep $step, User $user, string $hold, string $reason): void
    {
        $this->runs->hold($step, $user, $hold, $reason);
    }

    /** W5: the information arrived or the block is gone; the step is back to where it was. */
    public function release(ProcessRunStep $step, User $user): void
    {
        $this->runs->release($step, $user);
    }

    /**
     * The person who did the work of a step that needs sign-off says it is ready; the owner and administrators are told. The step stays
     * open until one of them marks it done.
     */
    public function askSignOff(ProcessRunStep $step, User $user): void
    {
        $this->runs->askSignOff($step, $user);
    }

    public function reopen(ProcessRunStep $step, ?User $user, ?string $via = null): void
    {
        $this->runs->reopen($step, $user, $via);
    }

    public function cancelRun(ProcessRun $run, User $user): void
    {
        $this->runs->cancelRun($run, $user);
    }

    /** @return Collection<int, User> keyed by id: everyone in the business, owner included. */
    public function members(Team $team): Collection
    {
        return $this->runs->members($team);
    }

    public function retire(BusinessProcess $process, User $user): void
    {
        $this->upkeep->retire($process, $user);
    }

    public function restore(BusinessProcess $process, User $user): void
    {
        $this->upkeep->restore($process, $user);
    }

    /** Who owns the process, its category and how often it comes up for review. */
    public function saveSettings(BusinessProcess $process, User $user, ?User $owner, ?int $reviewMonths, ?string $category): void
    {
        $this->upkeep->saveSettings($process, $user, $owner, $reviewMonths, $category);
    }

    /** The process was looked at and still describes the work: the next review moves on by the interval. */
    public function markReviewed(BusinessProcess $process, User $user): void
    {
        $this->upkeep->markReviewed($process, $user);
    }

    /**
     * Each process in use whose review date has come: its owner is told once for that date (the business owner when the process has
     * no owner, or its owner has left). Returns how many were told.
     */
    public function sendReviewReminders(): int
    {
        return $this->upkeep->sendReviewReminders();
    }
}
