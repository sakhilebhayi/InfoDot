<?php

namespace App\Http\Controllers;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Support\Processes\ProcessShape;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The public process template library. The list (owner, 2026-12-11) shows every published template by stage. Each template also has
 * its own public page (owner, 2026-12-15: so the processes can be found in search): its purpose, steps and sources can be read by
 * anyone. Using one, which makes it the business's own process, still happens inside a business. Only published templates are shown.
 */
class ProcessLibraryController extends Controller
{
    public function __invoke(): View
    {
        $templates = ProcessTemplate::published()->orderBy('title')->get(['slug', 'title', 'function', 'maturity', 'stage']);

        $stages = collect(ProcessShape::STAGES)
            ->map(fn (array $stage, string $key): array => [
                'key' => $key,
                'name' => $stage['name'],
                'about' => $stage['about'],
                'templates' => $templates->filter(fn (ProcessTemplate $template): bool => $this->stageOf($template) === $key)->values(),
            ])
            ->filter(fn (array $stage): bool => $stage['templates']->isNotEmpty())
            ->values();

        return view('process-library', [
            'stages' => $stages,
            'total' => $templates->count(),
            'team' => $this->team(),
        ]);
    }

    /** One published template, readable by anyone. A template in draft or review answers 404, like one that does not exist. */
    public function show(Request $request, ProcessTemplate $template): View
    {
        abort_unless($template->isPublished(), 404);
        $level = ProcessShape::level($request->query('level'));
        $stage = $this->stageOf($template);

        $related = ProcessTemplate::published()->whereKeyNot($template->getKey())->orderBy('title')->get(['slug', 'title', 'function', 'maturity', 'stage'])
            ->filter(fn (ProcessTemplate $other): bool => $this->stageOf($other) === $stage)
            ->take(6)
            ->values();

        return view('process-library-show', [
            'template' => $template,
            'level' => $level,
            'steps' => $template->stepsForLevel($level),
            'roleNames' => BusinessProcessController::roles(),
            'related' => $related,
            'team' => $this->team(),
        ]);
    }

    /** The signed-in person's current business, when it is a business and not their personal space. */
    private function team(): ?Team
    {
        /** @var Team|null $team */
        $team = auth()->user()?->currentTeam;

        return $team !== null && ! $team->personal_team ? $team : null;
    }

    /** The stage a template is filed under: its own, or the one its maturity implies (the same rule ProcessTemplate::stageName() uses). */
    private function stageOf(ProcessTemplate $template): string
    {
        if ($template->stage !== null && isset(ProcessShape::STAGES[$template->stage])) {
            return $template->stage;
        }

        return ProcessShape::STAGE_OF_MATURITY[$template->maturity] ?? 'manage';
    }
}
