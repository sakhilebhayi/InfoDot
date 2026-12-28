<?php

namespace App\Http\Controllers;

use App\Models\ProcessRunStep;
use App\Services\Processes\ProcessAccess;
use App\Services\Results\HelpNow;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Guided onboarding G8: "Help with this step". A Dot platform that holds the work of a step opens this page by the step's own id, so the
 * help is read here, by InfoDot's rules, and the platform is told nothing. A step the person may not see answers as one that does not exist.
 */
class StepHelpController extends Controller
{
    public function __invoke(Request $request, ProcessRunStep $step, ProcessAccess $access, HelpNow $help): View
    {
        $step->load(['run.process.team', 'run.process.sourceTemplate', 'run.starter:id,name']);
        $run = $step->run;
        abort_unless($access->canViewRun($request->user(), $run), 404);

        return view('business.processes.step-help', [
            'step' => $step,
            'run' => $run,
            'process' => $run->process,
            'team' => $run->process->team,
            'offers' => collect($help->forStep($step))->groupBy('kind'),
            'colleague' => $run->starter !== null && ! $run->starter->is($request->user()) ? $run->starter->name : null,
        ]);
    }
}
