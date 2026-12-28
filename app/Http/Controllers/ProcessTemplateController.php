<?php

namespace App\Http\Controllers;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Services\Journey\BusinessGoals;
use App\Services\Journey\GoalsFeature;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Support\Knowledge\LinkedContent;
use App\Support\Processes\IndustryLibrary;
use App\Support\Processes\ProcessShape;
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
            // Older links named the maturity; each still lands on the stage it became.
            'stage' => ['nullable', 'string', Rule::in([...array_keys(ProcessShape::STAGES), ...array_keys(ProcessShape::STAGE_OF_MATURITY)])],
        ]);
        $area = $filters['area'] ?? null;
        $stage = isset($filters['stage']) ? (ProcessShape::STAGE_OF_MATURITY[$filters['stage']] ?? $filters['stage']) : null;

        $published = ProcessTemplate::published()->orderBy('title')
            ->get(['id', 'slug', 'title', 'function', 'maturity', 'stage', 'summary', 'steps']);

        $shown = $published
            ->when($area, fn ($c) => $c->where('function', $area))
            ->when($stage, fn ($c) => $c->where('stage', $stage))
            ->values();

        return view('business.processes.templates', [
            'team' => $team,
            'shown' => $shown,
            'filtered' => $area !== null || $stage !== null,
            'area' => $area,
            'stage' => $stage,
            // Only the areas that have something in them are offered, so a filter never leads to an empty page.
            'areas' => collect(ProcessTemplate::FUNCTIONS)->only($published->pluck('function')->unique()->all()),
            'stages' => collect(ProcessShape::STAGES)->map(fn (array $s) => $s['name'])->only($published->pluck('stage')->unique()->all()),
            // How to build one kind of business is not where most businesses start, so those are left to the area filter.
            'startHere' => $published->where('stage', 'start')->whereNotIn('function', IndustryLibrary::areas())->take(6)->values(),
            'total' => $published->count(),
            'canUse' => $this->access->drafts($request->user(), $team),
        ]);
    }

    public function show(Request $request, Team $team, ProcessTemplate $template): View
    {
        abort_unless($this->access->isMember($request->user(), $team) && $template->isPublished(), 404);
        $level = ProcessShape::level($request->query('level'));

        return view('business.processes.template', [
            'team' => $team,
            'template' => $template,
            'level' => $level,
            'steps' => $template->stepsForLevel($level),
            'linked' => app(LinkedContent::class)->process($template),
            'roleNames' => BusinessProcessController::roles(),
            'canUse' => $this->access->drafts($request->user(), $team),
            // Guided onboarding G7: a goal can be set from the process that helps with it.
            'aims' => app(GoalsFeature::class)->available() && app(BusinessGoals::class)->canSet($request->user(), $team) ? BusinessGoals::helpedBy($template->slug) : [],
        ]);
    }

    public function use(Request $request, Team $team, ProcessTemplate $template): RedirectResponse
    {
        abort_unless($template->isPublished() && $this->access->isMember($request->user(), $team), 404);
        abort_unless($this->access->drafts($request->user(), $team), 403);
        $level = $request->validate(['level' => ['nullable', Rule::in(ProcessShape::levelKeys())]])['level'] ?? null;

        $process = $this->processes->createFromTemplate($team, $request->user(), $template, $level);

        return redirect()->route('business.processes.draft', [$team, $process])
            ->with('status', 'Your own copy of the template is saved as a draft. Change anything that is not how your business works, then send it for approval.');
    }
}
