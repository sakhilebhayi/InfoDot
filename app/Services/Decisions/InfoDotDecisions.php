<?php

namespace App\Services\Decisions;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the owner and administrators are asked to decide about a business's processes. The one definition of "waiting", read by the next steps
 * on the desk and by the decisions page. Who may see the answers is for the caller to check (ProcessAccess::approves).
 */
class InfoDotDecisions
{
    /**
     * Versions sent for approval, oldest first. The whole process is loaded: the privacy rule reads its department and owner. One of a retired process is left out: it cannot be approved until the process is back in use.
     *
     * @return Builder<BusinessProcessVersion>
     */
    public function drafts(Team $team): Builder
    {
        return BusinessProcessVersion::where('status', BusinessProcessVersion::DRAFT)->whereNotNull('submitted_at')
            ->whereHas('process', fn (Builder $q) => $q->where('team_id', $team->id)->where('status', '!=', BusinessProcess::RETIRED))
            ->with('process')->oldest('submitted_at')->orderBy('id');
    }

    /**
     * Steps of open runs somebody says are ready for sign-off, oldest first.
     *
     * @return Builder<ProcessRunStep>
     */
    public function signOffs(Team $team): Builder
    {
        return $this->openSteps($team)->whereNotNull('sign_off_asked_at')->oldest('sign_off_asked_at')->orderBy('id');
    }

    /**
     * Sign-off steps given to this person whose turn has come: every step before it is done, and nobody had to ask.
     *
     * @return Builder<ProcessRunStep>
     */
    public function readyFor(Team $team, User $user): Builder
    {
        return $this->openSteps($team)->where('needs_approval', true)->whereNull('sign_off_asked_at')->where('assignee_id', $user->id)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('process_run_steps as earlier')->whereColumn('earlier.run_id', 'process_run_steps.run_id')
                ->whereColumn('earlier.position', '<', 'process_run_steps.position')->whereNull('earlier.done_at'))
            ->orderBy('id');
    }

    /** @return Builder<ProcessRunStep> */
    private function openSteps(Team $team): Builder
    {
        return ProcessRunStep::whereNull('done_at')->whereHas('run', fn (Builder $q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN));
    }
}
