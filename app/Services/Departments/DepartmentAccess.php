<?php

namespace App\Services\Departments;

use App\Models\BusinessDepartment;
use App\Models\BusinessGoal;
use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The one privacy rule for departments, used by every screen, list, count, notice and assistant answer that reads a process, run or goal.
 *
 *  - A process or goal in a private department is seen by the owner, the administrators and the people in that department.
 *  - Its own owner sees it too, and so does whoever is writing its first draft.
 *  - Someone outside who was given a step sees the runs they have a step in, and the procedure, while a run is open. Nothing else.
 *  - A department run inside another keeps its own privacy: a person must be allowed by both.
 *  - A process or goal that is not placed, or is in a department that is not private, is seen by the whole business, as before.
 *
 * Being in a department only ever lets someone see. It never lets them approve, draft or start anything their company role does not.
 * The rule does not depend on the feature switch, so turning departments off never opens a private one.
 */
class DepartmentAccess
{
    /** @var array<string, bool> */
    private array $manages = [];

    public function __construct(private DepartmentRecords $records) {}

    /**
     * The departments whose work this person may not see.
     *
     * @return list<string>
     */
    public function hidden(User $user, Team $team): array
    {
        $departments = $this->records->of($team);

        if ($departments->where('private', true)->isEmpty() || $this->manages($user, $team)) {
            return [];
        }

        $shut = fn (?BusinessDepartment $d): bool => $d !== null && $d->private && ! $d->hasPerson($user);

        return $departments->filter(fn (BusinessDepartment $d) => $shut($d) || $shut($departments->get((string) $d->joined_to)))->keys()->all();
    }

    /** Whether a department is private, itself or through the one it is run inside of: for what has no reader to check, such as an index. */
    public function isPrivate(Team $team, ?string $key): bool
    {
        $department = $key === null ? null : $this->records->of($team)->get($key);

        return $department !== null && ($department->private || $this->records->of($team)->get((string) $department->joined_to)?->private === true);
    }

    /** All of a process: every run, its history and its drafts. */
    public function seesAll(User $user, BusinessProcess $process): bool
    {
        return $process->department === null
            || (int) $process->owner_id === (int) $user->id
            || ($process->status === BusinessProcess::DRAFT && (int) $process->created_by === (int) $user->id)
            || ! in_array($process->department, $this->hidden($user, $process->team), true);
    }

    /** The procedure itself: everyone who sees all of it, and whoever has a step in an open run of it. */
    public function sees(User $user, BusinessProcess $process): bool
    {
        return $this->seesAll($user, $process)
            || ProcessRunStep::where('assignee_id', $user->id)->whereHas('run', fn (Builder $q) => $q->where('process_id', $process->id)->where('status', ProcessRun::OPEN))->exists();
    }

    public function seesRun(User $user, ProcessRun $run): bool
    {
        return $this->seesAll($user, $run->process) || ($run->isOpen() && $run->steps()->where('assignee_id', $user->id)->exists());
    }

    public function seesGoal(User $user, BusinessGoal $goal): bool
    {
        return $goal->department === null || (int) $goal->owner_id === (int) $user->id || ! in_array($goal->department, $this->hidden($user, $goal->team), true);
    }

    /**
     * Only the processes this person sees all of.
     *
     * @param  Builder<BusinessProcess>  $query
     * @return Builder<BusinessProcess>
     */
    public function processes(Builder $query, User $user, Team $team): Builder
    {
        $hidden = $this->hidden($user, $team);

        return $hidden === [] ? $query : $query->where(fn (Builder $q) => $q->whereNull('department')->orWhereNotIn('department', $hidden)->orWhere('owner_id', $user->id)
            ->orWhere(fn (Builder $draft) => $draft->where('status', BusinessProcess::DRAFT)->where('created_by', $user->id)));
    }

    /**
     * Only the runs this person may see.
     *
     * @param  Builder<ProcessRun>  $query
     * @return Builder<ProcessRun>
     */
    public function runs(Builder $query, User $user, Team $team): Builder
    {
        return $this->hidden($user, $team) === [] ? $query : $query->where(fn (Builder $q) => $q->whereHas('process', fn (Builder $p) => $this->processes($p, $user, $team))
            ->orWhere(fn (Builder $own) => $own->where('status', ProcessRun::OPEN)->whereHas('steps', fn (Builder $s) => $s->where('assignee_id', $user->id))));
    }

    /**
     * Only the steps this person may see: their own, and those of processes they see all of.
     *
     * @param  Builder<ProcessRunStep>  $query
     * @return Builder<ProcessRunStep>
     */
    public function steps(Builder $query, User $user, Team $team): Builder
    {
        return $this->hidden($user, $team) === [] ? $query : $query->where(fn (Builder $q) => $q->where('assignee_id', $user->id)
            ->orWhereHas('run.process', fn (Builder $p) => $this->processes($p, $user, $team)));
    }

    /**
     * @param  Builder<BusinessGoal>  $query
     * @return Builder<BusinessGoal>
     */
    public function goals(Builder $query, User $user, Team $team): Builder
    {
        $hidden = $this->hidden($user, $team);

        return $hidden === [] ? $query : $query->where(fn (Builder $q) => $q->whereNull('department')->orWhereNotIn('department', $hidden)->orWhere('owner_id', $user->id));
    }

    /** The owner and administrators, read from the membership table (never from a relation loaded earlier). */
    private function manages(User $user, Team $team): bool
    {
        return (int) $team->user_id === (int) $user->id || ($this->manages[$team->id.':'.$user->id]
            ??= DB::table('team_user')->where('team_id', $team->id)->where('user_id', $user->id)->value('role') === 'admin');
    }
}
