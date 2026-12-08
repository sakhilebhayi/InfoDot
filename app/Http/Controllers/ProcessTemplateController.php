<?php

namespace App\Http\Controllers;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Knowledge to execution, Phase 2: the template library, seen from inside a business. Everyone in the business can read the published
 * templates; the owner, administrators and managers can copy one into a draft process of their own. Unpublished templates do not exist here.
 */
class ProcessTemplateController extends Controller
{
    public function __construct(private ProcessAccess $access, private ProcessService $processes) {}

    public function index(Request $request, Team $team): View
    {
        abort_unless($this->access->isMember($request->user(), $team), 404);

        $filters = $request->validate([
            'area' => ['nullable', 'string', Rule::in(array_keys(ProcessTemplate::FUNCTIONS))],
            'stage' => ['nullable', 'string', Rule::in(array_keys(ProcessTemplate::MATURITY))],
        ]);
        $area = $filters['area'] ?? null;
        $stage = $filters['stage'] ?? null;

        $published = ProcessTemplate::published()->orderBy('title')
            ->get(['id', 'slug', 'title', 'function', 'maturity', 'summary', 'steps']);

        $shown = $published
            ->when($area, fn ($c) => $c->where('function', $area))
            ->when($stage, fn ($c) => $c->where('maturity', $stage))
            ->values();

        return view('business.processes.templates', [
            'team' => $team,
            'shown' => $shown,
            'filtered' => $area !== null || $stage !== null,
            'area' => $area,
            'stage' => $stage,
            // Only the areas that have something in them are offered, so a filter never leads to an empty page.
            'areas' => collect(ProcessTemplate::FUNCTIONS)->only($published->pluck('function')->unique()->all()),
            'stages' => collect(ProcessTemplate::MATURITY)->only($published->pluck('maturity')->unique()->all()),
            'startHere' => $published->where('maturity', 'getting_started')->take(6)->values(),
            'total' => $published->count(),
            'canUse' => $this->access->drafts($request->user(), $team),
        ]);
    }

    public function show(Request $request, Team $team, ProcessTemplate $template): View
    {
        abort_unless($this->access->isMember($request->user(), $team) && $template->isPublished(), 404);

        return view('business.processes.template', [
            'team' => $team,
            'template' => $template,
            'roleNames' => BusinessProcessController::roles(),
            'canUse' => $this->access->drafts($request->user(), $team),
        ]);
    }

    public function use(Request $request, Team $team, ProcessTemplate $template): RedirectResponse
    {
        abort_unless($template->isPublished() && $this->access->isMember($request->user(), $team), 404);
        abort_unless($this->access->drafts($request->user(), $team), 403);

        $process = $this->processes->createFromTemplate($team, $request->user(), $template);

        return redirect()->route('business.processes.draft', [$team, $process])
            ->with('status', 'Your own copy of the template is saved as a draft. Change anything that is not how your business works, then send it for approval.');
    }
}
