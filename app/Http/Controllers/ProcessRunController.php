<?php

namespace App\Http\Controllers;

use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Services\Enquiries\EnquiryProcesses;
use App\Services\Journey\CustomerStops;
use App\Services\Journey\CustomerTries;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\NextProcesses;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Services\Processes\StepWork;
use App\Services\Results\DidItWorkFeature;
use App\Services\Results\Results;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Knowledge to execution, Phase 1: following a process. Starting a run, giving steps to people, marking steps done, and the
 * "my steps" list a person sees across their business.
 */
class ProcessRunController extends Controller
{
    public function __construct(private ProcessAccess $access, private ProcessService $processes, private StepWork $work) {}

    public function start(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        abort_unless((int) $process->team_id === (int) $team->id, 404);
        abort_unless($this->access->canStartRun($request->user(), $process), 403);

        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'assignees' => ['nullable', 'array', 'max:50'],
            'assignees.*' => ['nullable', 'integer'],
        ]);

        // Customer acquisition C3: a way of finding customers can start with a plan.
        $tries = app(CustomerTries::class);
        $plan = $tries->isWay($process) ? CustomerTries::plan($request) : null;

        $members = $this->processes->members($team);
        foreach ($data['assignees'] ?? [] as $i => $id) {
            if ($id !== null && ! $members->has((int) $id)) {
                return back()->withErrors(["assignees.$i" => 'Choose someone in this business.'])->withInput();
            }
        }

        $run = $this->processes->startRun($process, $request->user(), $data['label'] ?? null, array_map(fn ($v) => $v === null ? null : (int) $v, $data['assignees'] ?? []));
        if ($plan !== null) {
            $tries->savePlan($run, $plan);
        }
        $this->work->sendSoon($run);

        $sending = $this->work->sendable($run)->count();

        return redirect()->route('business.processes.run', [$team, $run])->with('status', $sending > 0
            ? 'Run started. Everyone given a step has been told, and the steps done on another Dot platform are being sent there.'
            : 'Run started. Everyone given a step has been told.');
    }

    public function show(Request $request, Team $team, ProcessRun $run): View
    {
        $user = $request->user();
        abort_unless((int) $run->team_id === (int) $team->id && $this->access->canViewRun($user, $run), 404);

        $run->load(['process', 'version:id,number', 'starter:id,name', 'steps.assignee:id,name', 'steps.doer:id,name', 'steps.signOffAsker:id,name', 'steps.holder:id,name']);

        // Guided onboarding G5: the business's answer to whether it worked, behind its own switch. A list that
        // comes round most days is not asked about.
        $worked = app(DidItWorkFeature::class)->available() && $run->status === ProcessRun::DONE && $run->process->usual === null ? ['said' => app(Results::class)->aboutRun($run), 'may' => app(Results::class)->maySay($user, $run)] : null;

        return view('business.processes.run', [
            'team' => $team,
            'run' => $run,
            'process' => $run->process,
            'members' => $this->processes->members($team)->sortBy('name'),
            'canManage' => $this->access->canManageRun($user, $run),
            'journeyDesk' => app(JourneyDeskFeature::class)->available(),
            'access' => $this->access,
            'work' => $this->work,
            'enquiry' => app(EnquiryProcesses::class)->enquiryFor($run, $user),
            'roleNames' => BusinessProcessController::roles(),
            'trying' => app(CustomerTries::class)->card($run, $user),
            'stopped' => app(CustomerStops::class)->card($run, $user, $worked['said'] ?? null),
            'next' => app(NextProcesses::class)->after($run),
            'worked' => $worked,
        ]);
    }

    public function tick(Request $request, Team $team, ProcessRun $run, ProcessRunStep $step): RedirectResponse
    {
        $this->mustBelong($team, $run, $step);
        abort_unless($this->access->canTick($request->user(), $step), 403);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->processes->tick($step, $request->user(), $data['note'] ?? null);
        $this->work->sendSoon($run);

        return back()->with('status', $run->fresh()->status === ProcessRun::DONE ? 'That was the last step. The run is finished.' : 'Step marked done.');
    }

    public function reopen(Request $request, Team $team, ProcessRun $run, ProcessRunStep $step): RedirectResponse
    {
        $this->mustBelong($team, $run, $step);
        abort_unless($this->access->canTick($request->user(), $step), 403);
        $this->processes->reopen($step, $request->user());

        return back()->with('status', 'Step reopened.');
    }

    /** Phase C1, behind the journey desk switch: this step does not apply to this business. */
    public function notApplicable(Request $request, Team $team, ProcessRun $run, ProcessRunStep $step): RedirectResponse
    {
        abort_unless(app(JourneyDeskFeature::class)->available(), 404);
        $this->mustBelong($team, $run, $step);
        abort_unless($this->access->canMarkNotApplicable($request->user(), $step), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], ['reason.required' => 'Say briefly why this step does not apply.']);
        $this->processes->markNotApplicable($step, $request->user(), $data['reason']);
        $this->work->sendSoon($run);

        return back()->with('status', $run->fresh()->status === ProcessRun::DONE ? 'Step set aside as not needed. That was the last step: the run is finished.' : 'Step set aside as not needed. Reopen it if that changes.');
    }

    /** W5, behind the journey desk switch: an unfinished step is waiting for information or blocked, with the reason. */
    public function hold(Request $request, Team $team, ProcessRun $run, ProcessRunStep $step): RedirectResponse
    {
        abort_unless(app(JourneyDeskFeature::class)->available(), 404);
        $this->mustBelong($team, $run, $step);
        abort_unless($this->access->canHold($request->user(), $step), 403);
        $data = $request->validate([
            'hold' => ['required', Rule::in(array_keys(ProcessRunStep::HOLDS))],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'hold.required' => 'Choose waiting for information or blocked.',
            'hold.in' => 'Choose waiting for information or blocked.',
            'reason.required' => 'Say briefly what it is waiting for, or what is in the way.',
        ]);
        $this->processes->hold($step, $request->user(), $data['hold'], $data['reason']);

        return back()->with('status', $data['hold'] === ProcessRunStep::BLOCKED
            ? 'Step marked blocked. It stays open, and the reason shows on the run and the desk.'
            : 'Step marked as waiting for information. It stays open, and the reason shows on the run and the desk.');
    }

    /** W5: the information arrived, or the block is gone. */
    public function release(Request $request, Team $team, ProcessRun $run, ProcessRunStep $step): RedirectResponse
    {
        abort_unless(app(JourneyDeskFeature::class)->available(), 404);
        $this->mustBelong($team, $run, $step);
        abort_unless($this->access->canHold($request->user(), $step), 403);
        $this->processes->release($step, $request->user());

        return back()->with('status', 'Step taken off hold.');
    }

    /** Phase C1, behind the journey desk switch: the work of an approval step is ready for the owner's sign-off. */
    public function askSignOff(Request $request, Team $team, ProcessRun $run, ProcessRunStep $step): RedirectResponse
    {
        abort_unless(app(JourneyDeskFeature::class)->available(), 404);
        $this->mustBelong($team, $run, $step);
        abort_unless($this->access->canAskSignOff($request->user(), $step), 403);
        $this->processes->askSignOff($step, $request->user());

        return back()->with('status', 'The owner and administrators have been told this step is ready for their sign-off.');
    }

    public function assign(Request $request, Team $team, ProcessRun $run, ProcessRunStep $step): RedirectResponse
    {
        $this->mustBelong($team, $run, $step);
        abort_unless($this->access->canManageRun($request->user(), $run), 403);
        // Who has a step that lives on a Dot platform is changed there; changing it here would leave the two apart.
        if ($this->work->heldElsewhere($step) || ($this->work->isSending($step) && $this->work->waitsFor($step) === null)) {
            return back()->withErrors(['assignee_id' => 'This step is done in '.$this->work->label($step->platform).'. Change who has it there.']);
        }
        $data = $request->validate(['assignee_id' => ['nullable', 'integer']]);

        $assignee = isset($data['assignee_id']) ? $this->processes->members($team)->get((int) $data['assignee_id']) : null;
        if (isset($data['assignee_id']) && $assignee === null) {
            return back()->withErrors(['assignee_id' => 'Choose someone in this business.']);
        }

        $this->processes->assign($step, $request->user(), $assignee);

        return back()->with('status', $assignee ? "Step {$step->position} given to {$assignee->name}. They have been told." : "Step {$step->position} is no longer given to anyone.");
    }

    public function cancel(Request $request, Team $team, ProcessRun $run): RedirectResponse
    {
        abort_unless((int) $run->team_id === (int) $team->id, 404);
        abort_unless($this->access->canManageRun($request->user(), $run), 403);
        $this->processes->cancelRun($run, $request->user());

        return back()->with('status', 'Run cancelled. Its steps and history are kept.');
    }

    /** Every open step given to the person, across the business. */
    public function mine(Request $request, Team $team): View
    {
        $user = $request->user();
        abort_unless($this->access->isMember($user, $team), 404);

        $steps = ProcessRunStep::where('assignee_id', $user->id)->whereNull('done_at')
            ->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))
            ->with('run.process:id,uuid,name')
            ->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')
            ->limit(200)->get();

        return view('business.processes.mine', ['team' => $team, 'steps' => $steps]);
    }

    private function mustBelong(Team $team, ProcessRun $run, ProcessRunStep $step): void
    {
        abort_unless((int) $run->team_id === (int) $team->id && (int) $step->run_id === (int) $run->id, 404);
    }
}
