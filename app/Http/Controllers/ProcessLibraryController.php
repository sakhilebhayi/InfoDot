<?php

namespace App\Http\Controllers;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Support\Processes\ProcessShape;
use Illuminate\Contracts\View\View;

/**
 * The public list of the process template library (owner, 2026-12-11): anyone can see which ready-made processes exist, by stage, from
 * their titles alone. Opening one, its steps and its sources, stays inside a business, so the page sends a visitor to create an account.
 * Only published templates are listed.
 */
class ProcessLibraryController extends Controller
{
    public function __invoke(): View
    {
        $templates = ProcessTemplate::published()->orderBy('title')->get(['title', 'function', 'maturity', 'stage']);

        $stages = collect(ProcessShape::STAGES)
            ->map(fn (array $stage, string $key): array => [
                'key' => $key,
                'name' => $stage['name'],
                'about' => $stage['about'],
                'templates' => $templates->filter(fn (ProcessTemplate $template): bool => $this->stageOf($template) === $key)->values(),
            ])
            ->filter(fn (array $stage): bool => $stage['templates']->isNotEmpty())
            ->values();

        /** @var Team|null $team */
        $team = auth()->user()?->currentTeam;

        return view('process-library', [
            'stages' => $stages,
            'total' => $templates->count(),
            'team' => $team !== null && ! $team->personal_team ? $team : null,
        ]);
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
