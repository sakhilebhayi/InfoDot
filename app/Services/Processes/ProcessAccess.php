<?php

namespace App\Services\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Support\TeamRoles;
use Illuminate\Support\Facades\DB;

/**
 * Who may do what with a business's processes (owner decision 4, 2026-12-08):
 *  - the owner and administrators approve, retire and bring back processes, and see every draft;
 *  - managers write drafts, ask for approval and start runs;
 *  - members see the processes in use and work the steps given to them;
 *  - a draft is seen only by the person who wrote it and by the people who approve;
 *  - work in a private department is kept to the people DepartmentAccess allows, whatever their role below administrator;
 *  - nobody outside the business sees anything, and a personal workspace has no processes.
 */
class ProcessAccess
{
    public function __construct(private DepartmentAccess $departments) {}

    /** The person's role in the business (owner included), or null when they are not in it. */
    public function role(User $user, Team $team): ?string
    {
        if ($team->personal_team) {
            return null;
        }

        if ((int) $team->user_id === (int) $user->id) {
            return TeamRoles::OWNER;
        }

        // Read from the membership table each time (once per person and business in this object), never from a relation loaded
        // earlier: someone removed from the business a moment ago must not keep their access.
        $key = $team->id.':'.$user->id;
        if (! array_key_exists($key, $this->roles)) {
            $row = DB::table('team_user')->where('team_id', $team->id)->where('user_id', $user->id)->first(['role']);
            $this->roles[$key] = $row === null ? null : (TeamRoles::normalise($row->role) ?? TeamRoles::MEMBER);
        }

        return $this->roles[$key];
    }

    /** @var array<string, string|null> */
    private array $roles = [];

    public function isMember(User $user, Team $team): bool
    {
        return $this->role($user, $team) !== null;
    }

    public function approves(User $user, Team $team): bool
    {
        return in_array($this->role($user, $team), [TeamRoles::OWNER, TeamRoles::ADMIN], true);
    }

    public function drafts(User $user, Team $team): bool
    {
        return in_array($this->role($user, $team), [TeamRoles::OWNER, TeamRoles::ADMIN, TeamRoles::MANAGER], true);
    }

    public function canView(User $user, BusinessProcess $process): bool
    {
        $team = $process->team;

        if (! $this->isMember($user, $team)) {
            return false;
        }

        // Never approved: it is still only a draft, so only its writer and the approvers see it.
        if ($process->status === BusinessProcess::DRAFT) {
            return $this->approves($user, $team) || (int) $process->created_by === (int) $user->id;
        }

        return $this->departments->sees($user, $process);
    }

    /** One run of a process this person may see: someone from outside a private department sees only the runs they have a step in. */
    public function canViewRun(User $user, ProcessRun $run): bool
    {
        return $this->canView($user, $run->process) && $this->departments->seesRun($user, $run);
    }

    /** Whether the person works with the whole process, as a manager or approver does, and not only with a step they were given. */
    private function runsIt(User $user, BusinessProcess $process): bool
    {
        return $this->drafts($user, $process->team) && $this->departments->seesAll($user, $process);
    }

    public function canSeeDraft(User $user, BusinessProcessVersion $draft): bool
    {
        $team = $draft->process->team;

        return $this->approves($user, $team) || ($this->runsIt($user, $draft->process) && (int) $draft->drafted_by === (int) $user->id);
    }

    public function canEditDraft(User $user, BusinessProcessVersion $draft): bool
    {
        return $draft->isDraft() && ! $draft->process->isRetired() && $this->canSeeDraft($user, $draft);
    }

    /** A manager may start the next version of a process in use; the approvers may too. */
    public function canStartVersion(User $user, BusinessProcess $process): bool
    {
        return $process->isApproved() && $this->runsIt($user, $process);
    }

    public function canStartRun(User $user, BusinessProcess $process): bool
    {
        return $process->isApproved() && $process->current_version_id !== null && $this->runsIt($user, $process);
    }

    public function canManageRun(User $user, ProcessRun $run): bool
    {
        return $run->isOpen() && $this->runsIt($user, $run->process);
    }

    /**
     * An approval step is marked done only by the owner or an administrator. Any other step by the person it was given to, or by a
     * manager or approver working for them; a step nobody has yet is open to a person with the step's role too.
     */
    public function canTick(User $user, ProcessRunStep $step): bool
    {
        $run = $step->run;
        $team = $run->process->team;

        if (! $run->isOpen() || ! $this->isMember($user, $team)) {
            return false;
        }

        // Its record is live on a Dot platform: it is ticked (and opened again) there, and the platform reports back.
        if (app(StepWork::class)->heldElsewhere($step)) {
            return false;
        }

        if ($step->needs_approval) {
            return $this->approves($user, $team);
        }

        if ($this->runsIt($user, $run->process) || (int) $step->assignee_id === (int) $user->id) {
            return true;
        }

        return $step->assignee_id === null && $step->responsible_role !== null && $this->role($user, $team) === $step->responsible_role
            && $this->departments->seesAll($user, $run->process);
    }

    /**
     * Phase C1: a step that does not apply to this business is set aside by a manager or an approver; an approval step only by an approver.
     * A step live on a Dot platform is closed there instead.
     */
    public function canMarkNotApplicable(User $user, ProcessRunStep $step): bool
    {
        $run = $step->run;
        $team = $run->process->team;

        if (! $run->isOpen() || $step->isDone() || app(StepWork::class)->heldElsewhere($step)) {
            return false;
        }

        return $step->needs_approval ? $this->approves($user, $team) : $this->runsIt($user, $run->process);
    }

    /**
     * W5: whoever works on a step, or runs the business's processes, says it is waiting for information or blocked, and takes it off hold:
     * a manager, an approver, the person it was given to, or, when nobody has it, a person with the step's role.
     */
    public function canHold(User $user, ProcessRunStep $step): bool
    {
        $run = $step->run;
        $team = $run->process->team;

        if (! $run->isOpen() || $step->isDone() || ! $this->isMember($user, $team)) {
            return false;
        }

        if ($this->runsIt($user, $run->process) || (int) $step->assignee_id === (int) $user->id) {
            return true;
        }

        return $step->assignee_id === null && $step->responsible_role !== null && $this->role($user, $team) === $step->responsible_role
            && $this->departments->seesAll($user, $run->process);
    }

    /**
     * Phase C1: the person who did the work of a step that needs sign-off, and cannot sign it off themself, puts it to the owner and the
     * administrators: the person it was given to, a manager, or, when nobody has it, a person with the step's role.
     */
    public function canAskSignOff(User $user, ProcessRunStep $step): bool
    {
        $run = $step->run;
        $team = $run->process->team;

        if (! $run->isOpen() || $step->isDone() || ! $step->needs_approval || $step->sign_off_asked_at !== null
            || ! $this->isMember($user, $team) || $this->approves($user, $team)) {
            return false;
        }

        if ($this->runsIt($user, $run->process) || (int) $step->assignee_id === (int) $user->id) {
            return true;
        }

        return $step->assignee_id === null && $step->responsible_role !== null && $this->role($user, $team) === $step->responsible_role
            && $this->departments->seesAll($user, $run->process);
    }
}
