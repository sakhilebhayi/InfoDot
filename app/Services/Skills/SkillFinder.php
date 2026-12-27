<?php

namespace App\Services\Skills;

use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Solutions;
use App\Support\Knowledge\PublicTopics;
use App\Support\Processes\IndustryLibrary;
use App\Support\Processes\SkillCatalogue;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * From what a person can do to a business they can build (owner brief 2026-12-26, skills to business). A business is shown only when its
 * starting process is published and its guide is public, so nothing about one that is still being read by a professional can be seen here.
 * Trades are described in the skills catalogue. Every other business in the industry library is found by the title of its process and the
 * tags of its guide, so nothing new is claimed about it.
 *
 * @phpstan-type Business array{name: string, industry: string, summary: string, start: ProcessTemplate, run: ?ProcessTemplate, guide: Solutions, restricted: ?string, can: list<string>, equipment: list<string>, problems: list<string>}
 */
class SkillFinder
{
    private const MOST_BUSINESSES = 5;

    private const MOST_QUESTIONS = 6;

    /** Words that say little in a question ("write off", "lucky draw"), in the form SkillCatalogue::terms() gives. */
    private const VAGUE = ['hous', 'hom', 'offic', 'shop', 'play', 'cut', 'draw', 'writ', 'tak', 'keep', 'giv', 'get', 'slow'];

    public function __construct(private readonly PublicTopics $public) {}

    /** @return Collection<string, Business> every business a visitor can open, by the slug of its starting process */
    public function open(): Collection
    {
        $templates = ProcessTemplate::published()->whereIn('function', IndustryLibrary::areas())->orderBy('title')
            ->get(['id', 'slug', 'title', 'summary', 'function', 'based_on'])->keyBy('slug');
        $guides = $this->public->solutions()->whereIn('solutions.seed_key', $templates->map(fn (ProcessTemplate $t): string => self::guideKey($t))->unique()->values())
            ->get(['solutions.id', 'solutions.solution_title', 'solutions.seed_key', 'solutions.tags'])->keyBy('seed_key');
        $trades = collect(SkillCatalogue::all());
        $running = $trades->pluck('run')->flip();

        return $templates->reject(fn (ProcessTemplate $t): bool => $running->has($t->slug))
            ->map(function (ProcessTemplate $start) use ($templates, $guides, $trades): ?array {
                $trade = $trades->firstWhere('start', $start->slug);
                $guide = $guides->get($trade['guide'] ?? self::guideKey($start));

                return $guide === null ? null : [
                    'name' => $trade['name'] ?? $start->title,
                    'industry' => (string) IndustryLibrary::industryOf($start),
                    'summary' => (string) $start->summary,
                    'start' => $start,
                    'run' => $templates->get($trade['run'] ?? ''),
                    'guide' => $guide,
                    'restricted' => $trade['restricted'] ?? null,
                    'can' => $trade['can'] ?? array_values(array_filter(array_map('trim', explode(',', (string) $guide->tags)))),
                    'equipment' => $trade['equipment'] ?? [],
                    'problems' => $trade['problems'] ?? [],
                ];
            })
            ->filter();
    }

    /**
     * @param  Collection<string, Business>  $open
     * @return Collection<int, Business> the businesses that fit what the person said, the best match first
     */
    public function find(string $words, Collection $open): Collection
    {
        return collect(SkillCatalogue::rank($words, $open->all()))->take(self::MOST_BUSINESSES)->map(fn (string $slug): array => $open[$slug])->values();
    }

    /**
     * Public questions about the same thing. Many skills have an answer about starting before they have a full path, so those come first.
     *
     * @return Collection<int, Questions>
     */
    public function questions(string $words): Collection
    {
        $asked = array_slice(array_values(array_filter(array_diff(SkillCatalogue::terms($words), self::VAGUE), fn (string $term): bool => strlen($term) >= 3)), 0, 8);
        if ($asked === []) {
            return collect();
        }

        $questions = $this->public->questions()
            ->where(function ($query) use ($asked): void {
                foreach ($asked as $term) {
                    $query->orWhere('questions.question', 'like', '%'.$term.'%');
                }
            })
            ->orderBy('questions.id')->get(['questions.id', 'questions.question'])->keyBy('id');

        // The database finds "car" in "scarf": only whole words count.
        $weights = [];
        foreach ($questions as $id => $question) {
            foreach (SkillCatalogue::matched($asked, (string) $question->question) as $word) {
                $weights[$word][$id] = Str::contains((string) $question->question, ['start a ', 'start an ', 'start my '], true) ? 3 : 2;
            }
        }

        return collect(SkillCatalogue::best($weights))->take(self::MOST_QUESTIONS)->map(fn (int $id): Questions => $questions[$id])->values();
    }

    private static function guideKey(ProcessTemplate $template): string
    {
        return basename((string) $template->based_on);
    }
}
