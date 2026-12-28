<?php

namespace App\Http\Controllers;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Services\Journey\FindCustomersFeature;
use App\Services\Skills\SkillFinder;
use App\Support\Knowledge\LinkedContent;
use App\Support\Processes\IndustryLibrary;
use App\Support\Processes\ProcessShape;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The public process template library. The list (owner, 2026-12-11) shows every published template by stage, and the ones about one kind
 * of business by industry (owner, 2026-12-25 and 2026-12-26). Each template also has its own public page (owner, 2026-12-15: so the
 * processes can be found in search): its purpose, steps and sources can be read by anyone. Using one, which makes it the business's own
 * process, still happens inside a business. Only published templates are shown.
 */
class ProcessLibraryController extends Controller
{
    public function __invoke(SkillFinder $skills): View
    {
        $templates = ProcessTemplate::published()->orderBy('title')->get(['slug', 'title', 'function', 'maturity', 'stage']);

        [$byIndustry, $general] = $templates->partition(fn (ProcessTemplate $template): bool => IndustryLibrary::covers($template));

        $stages = collect(ProcessShape::STAGES)
            ->map(fn (array $stage, string $key): array => [
                'key' => $key,
                'name' => $stage['name'],
                'about' => $stage['about'],
                'templates' => $general->filter(fn (ProcessTemplate $template): bool => $template->stageKey() === $key)->values(),
            ])
            ->filter(fn (array $stage): bool => $stage['templates']->isNotEmpty())
            ->values();

        return view('process-library', [
            'stages' => $stages,
            'collections' => IndustryLibrary::group($byIndustry),
            'total' => $templates->count(),
            'bySkill' => $byIndustry->isNotEmpty() && $skills->open()->isNotEmpty(),
            'findCustomers' => app(FindCustomersFeature::class)->available(),
            'team' => $this->team(),
        ]);
    }

    /** One published template, readable by anyone. A template in draft or review answers 404, like one that does not exist. */
    public function show(Request $request, ProcessTemplate $template): View
    {
        abort_unless($template->isPublished(), 404);
        $level = ProcessShape::level($request->query('level'));
        $stage = $template->stageKey();
        $byIndustry = IndustryLibrary::covers($template);

        $related = ProcessTemplate::published()->whereKeyNot($template->getKey())->orderBy('title')->get(['slug', 'title', 'function', 'maturity', 'stage'])
            ->filter(fn (ProcessTemplate $other): bool => $byIndustry ? $other->function === $template->function : ! IndustryLibrary::covers($other) && $other->stageKey() === $stage)
            // Another business in the same industry is the closest match, so those come first.
            ->when($byIndustry, fn ($others) => $others->sortByDesc(fn (ProcessTemplate $other): bool => IndustryLibrary::industryOf($other) === IndustryLibrary::industryOf($template)))
            ->take(6)
            ->values();

        return view('process-library-show', [
            'template' => $template,
            'level' => $level,
            'steps' => $template->stepsForLevel($level),
            'roleNames' => BusinessProcessController::roles(),
            'related' => $related,
            'linked' => app(LinkedContent::class)->process($template),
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
}
