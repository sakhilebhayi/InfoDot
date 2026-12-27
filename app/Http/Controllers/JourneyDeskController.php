<?php

namespace App\Http\Controllers;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Growth\OnboardingEvents;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Processes\ProcessAccess;
use App\Support\Processes\ProcessShape;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Business journey, Phase C2: starting a library process from the desk, behind the journey desk switch. Owners, administrators and
 * managers may start one; members see the journey only.
 */
class JourneyDeskController extends Controller
{
    public function __construct(private JourneyDesk $desk, private ProcessAccess $access) {}

    public function start(Request $request, Team $team, ProcessTemplate $template): RedirectResponse
    {
        abort_unless(app(JourneyDeskFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->isMember($user, $team) && $template->isPublished(), 404);
        abort_unless($this->access->drafts($user, $team), 403);
        $level = $request->validate(['level' => ['nullable', Rule::in(ProcessShape::levelKeys())]])['level'] ?? null;

        $started = $this->desk->start($team, $user, $template, $level);

        if ($started['run'] !== null) {
            // Written once: the first process this person started for this business, whichever way they joined.
            app(OnboardingEvents::class)->record($user, 'first_process_started', $team);

            return redirect()->route('business.processes.run', [$team, $started['run']])->with('status', $started['status']);
        }

        $process = $started['process'];
        $route = $process->isApproved() ? 'business.processes.show' : 'business.processes.draft';

        return redirect()->route($route, [$team, $process])->with('status', $started['status']);
    }
}
