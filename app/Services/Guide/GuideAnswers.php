<?php

namespace App\Services\Guide;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\AccessDecision;
use App\Services\Platforms\PlatformAccess;
use App\Services\Processes\ProcessAccess;
use App\Services\Results\StepHelp;
use App\Support\BusinessTools;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Business Guide G1 (owner decision 2026-12-23: answer from InfoDot's own knowledge, no language model). A question is matched against
 * what InfoDot already holds and can vouch for: the page catalogue (GuidePages), the help articles, the platforms the Business Tools
 * page shows, and the published process templates. Every answer is assembled from those records, so the guide can only name a page,
 * platform or process that exists, and only offers what this person may open in the business they are working in. When nothing
 * matches well enough it says so and points to the help centre and to the contact page.
 *
 * Dot.Brains takes over the wording in G5; the knowledge it is given will be this same set.
 */
class GuideAnswers
{
    /** Words too common to say anything about what a person wants. */
    private const STOP = ['a', 'an', 'and', 'are', 'as', 'at', 'be', 'can', 'do', 'does', 'for', 'from', 'get', 'go', 'how', 'i', 'in', 'is', 'it', 'me', 'my',
        'of', 'on', 'or', 'our', 'the', 'there', 'this', 'to', 'up', 'we', 'what', 'where', 'which', 'who', 'why', 'with', 'you', 'your', 'find', 'want', 'need',
        'help', 'please', 'show', 'see', 'use', 'using', 'make', 'new', 'some', 'any', 'into', 'about', 'should', 'would', 'could', 'will', 'just', 'one', 'have', 'has',
        // Verbs that say what to do, not what with: "create an invoice" is about invoices.
        'create', 'add', 'update', 'change', 'edit', 'view', 'manage', 'another', 'access', 'look', 'know', 'able', 'check', 'set', 'go', 'put', 'keep', 'all', 'am', 'im', 'cant', 'cannot', 'dont', 'but', 'business', 'businesses', 'infodot'];

    /** A few everyday words for what InfoDot names differently. Both sides are stemmed, so only the base word is listed. */
    private const SYNONYMS = [
        'funding' => ['grant', 'loan', 'investor'],
        'money' => ['finance', 'payment', 'invoice'],
        'staff' => ['employee', 'people', 'hiring'],
        'worker' => ['employee'],
        'todo' => ['task', 'step'],
        'customer' => ['client'],
        'client' => ['customer'],
    ];

    /** Share of the best answer's score another answer needs to be shown beside it. */
    private const SHARE_OF_BEST = 0.65;

    /** Least score for an answer to be offered: one question word in its name or its search words, or two in its description. */
    private const FLOOR = 2;

    public function __construct(private GuidePages $pages, private PlatformAccess $platforms, private ProcessAccess $processes, private StepHelp $stepHelp) {}

    /**
     * @return array{found: bool, results: list<array{kind: string, title: string, text: string, url: string, action: string, here?: bool}>, help: array{centre: string, contact: string}}
     */
    public function answer(User $user, ?Team $team, string $question, ?string $currentUrl = null): array
    {
        // Guided onboarding G5: stuck on the step in front of them, a person gets help with that step rather than a search.
        $results = $this->stepHelp->for($user, $question, $currentUrl);
        if ($results !== []) {
            return ['found' => true, 'results' => $results, 'help' => ['centre' => route('help'), 'contact' => route('contact')]];
        }

        $terms = $this->expand($this->terms($question));
        $scored = [];

        if ($terms !== []) {
            foreach ($this->pages->for($user, $team) as $page) {
                // A page's search words were written for this guide, so they count like its name; the exact-name bonus still reads the name alone.
                $score = $this->score($terms, $page['title'], $page['words'], $page['purpose'], 3);
                if ($score >= self::FLOOR) {
                    $here = $currentUrl !== null && rtrim($currentUrl, '/') === rtrim($page['url'], '/');
                    $scored[] = [$score + 1, [
                        'kind' => 'page', 'title' => $page['title'], 'url' => $page['url'], 'here' => $here,
                        'text' => $page['purpose'].($page['menu'] !== [] && ! $here ? ' In the menu: '.implode(', then ', $page['menu']).'.' : ''),
                        'action' => $here ? 'You are on this page' : 'Open '.$page['title'],
                    ]];
                }
            }
            foreach ($this->platformsFor($user, $team) as $platform) {
                $score = $this->score($terms, $platform['name'].' '.$platform['key'].' '.$platform['keywords'], '', $platform['words']);
                if ($score >= self::FLOOR) {
                    $scored[] = [$score, $platform['result']];
                }
            }
            foreach ($this->helpArticles() as $article) {
                $score = $this->score($terms, (string) $article['title'], (string) ($article['words'] ?? ''), ($article['summary'] ?? '').' '.implode(' ', (array) ($article['steps'] ?? [])));
                if ($score >= self::FLOOR) {
                    $scored[] = [$score, [
                        'kind' => 'help', 'title' => (string) $article['title'], 'text' => (string) ($article['summary'] ?? ''),
                        'url' => route('help', ['q' => (string) $article['title']]), 'action' => 'Read the steps',
                    ]];
                }
            }
            foreach ($this->processTemplates() as $template) {
                $score = $this->score($terms, $template->title, $template->function.' '.$template->trigger, (string) $template->summary);
                if ($score >= self::FLOOR) {
                    $member = $team !== null && ! $team->personal_team && $this->processes->isMember($user, $team);
                    $scored[] = [$score, [
                        'kind' => 'process', 'title' => $template->title, 'text' => (string) $template->summary,
                        'url' => $member ? route('business.processes.template', [$team, $template]) : route('process-library.show', $template),
                        'action' => $member ? 'See the process and adopt it' : 'Read the process',
                    ]];
                }
            }
        }

        usort($scored, fn (array $a, array $b): int => $b[0] <=> $a[0]);
        // An answer far weaker than the best is noise beside it: "Where are my points?" is about the Points page, not a fraud process
        // that mentions payment points.
        $cut = $scored === [] ? 0 : (int) ceil($scored[0][0] * self::SHARE_OF_BEST);
        $results = [];
        $seen = [];
        foreach ($scored as [$score, $result]) {
            if ($score < $cut) {
                break;
            }
            if (isset($seen[$result['url']])) {
                continue;
            }
            $seen[$result['url']] = true;
            $results[] = $result;
            if (count($results) === 4) {
                break;
            }
        }

        return [
            'found' => $results !== [],
            'results' => $results,
            'help' => ['centre' => route('help'), 'contact' => route('contact')],
        ];
    }

    /**
     * The meaningful words of a question, each reduced to a simple stem so "invoices" finds "invoice".
     *
     * @return list<string>
     */
    public function terms(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($text))) ?: [];
        $terms = [];
        foreach ($words as $word) {
            if (mb_strlen($word) < 2 || in_array($word, self::STOP, true)) {
                continue;
            }
            $terms[$this->stem($word)] = true;
        }

        return array_keys($terms);
    }

    /**
     * @param  list<string>  $terms
     * @return list<string>
     */
    private function expand(array $terms): array
    {
        foreach (self::SYNONYMS as $word => $others) {
            if (in_array($this->stem($word), $terms, true)) {
                foreach ($others as $other) {
                    $terms[] = $this->stem($other);
                }
            }
        }

        return array_values(array_unique($terms));
    }

    /** A light stem: invoice, invoices and invoicing all become "invoic". The same function runs on both sides, so it only has to be consistent. */
    private function stem(string $word): string
    {
        foreach (['ies' => 'y', 'ing' => '', 'es' => '', 's' => '', 'ed' => ''] as $end => $with) {
            if (mb_strlen($word) > strlen($end) + 2 && str_ends_with($word, $end)) {
                $word = substr($word, 0, -strlen($end)).$with;
                break;
            }
        }

        return mb_strlen($word) > 3 && str_ends_with($word, 'e') ? substr($word, 0, -1) : $word;
    }

    /**
     * For each question word: three when it is in the name, two in the search words, one in the rest of the text; two more when the
     * question holds every word of the name.
     *
     * @param  list<string>  $terms
     */
    private function score(array $terms, string $title, string $keywords, string $body, int $keywordWeight = 2): int
    {
        $titleWords = array_flip($this->terms($title));
        $keyWords = array_flip($this->terms($keywords));
        $bodyWords = array_flip($this->terms($body));
        $score = 0;
        foreach ($terms as $term) {
            $score += isset($titleWords[$term]) ? 3 : (isset($keyWords[$term]) ? $keywordWeight : (isset($bodyWords[$term]) ? 1 : 0));
        }

        // Every word of the name is in the question: the person has named this very thing.
        if ($score > 0 && $titleWords !== [] && array_diff(array_keys($titleWords), $terms) === []) {
            $score += 2;
        }

        return $score;
    }

    /**
     * The platforms the Business Tools page shows, each with what it is for and whether this person may open it for this business.
     *
     * @return list<array{key: string, name: string, keywords: string, words: string, result: array{kind: string, title: string, text: string, url: string, action: string}}>
     */
    private function platformsFor(User $user, ?Team $team): array
    {
        $copy = (array) config('business_tools.tools', []);
        $out = [];
        foreach (BusinessTools::catalogue() as $key => $entry) {
            if (! BusinessTools::shown($key)) {
                continue;
            }
            $tool = (array) ($copy[$key] ?? []);
            $name = (string) $entry['name'];
            $decision = $this->platforms->decideFor($user, $team, $key);
            $open = $decision->allowed;
            $out[] = [
                'key' => $key,
                'name' => $name,
                'keywords' => implode(' ', (array) ($entry['capabilities'] ?? [])).' '.($tool['role'] ?? ''),
                'words' => implode(' ', array_filter([$entry['tagline'] ?? '', $entry['description'] ?? '', $tool['problem'] ?? ''])),
                'result' => [
                    'kind' => 'platform', 'title' => $name,
                    'text' => trim(rtrim((string) ($entry['tagline'] ?? ''), '. ').'. '.($open ? '' : $this->closedReason($decision->reason))),
                    'url' => $open ? route('platform.launch', ['platform' => $key]) : route('platforms.show', ['platform' => $key]),
                    'action' => $open ? 'Open '.$name : 'See how to get '.$name,
                ],
            ];
        }

        return $out;
    }

    private function closedReason(?string $reason): string
    {
        return match ($reason) {
            AccessDecision::NOT_A_MEMBER, AccessDecision::NO_PERSONAL_ACCESS, AccessDecision::NOT_PERMITTED_FOR_YOU => 'Your business has it, but you do not have access yet: ask the person who manages the company.',
            AccessDecision::NOT_LAUNCHED, AccessDecision::TEMPORARILY_UNAVAILABLE => 'It is not open at the moment.',
            default => 'Your business has not switched it on yet. The platform page explains how.',
        };
    }

    /** @return array<string, array<string, mixed>> */
    private function helpArticles(): array
    {
        return (array) ((array) require base_path('database/data/help_articles.php'))['articles'];
    }

    /** @return Collection<int, ProcessTemplate> */
    private function processTemplates(): Collection
    {
        return ProcessTemplate::query()->published()->get(['id', 'slug', 'title', 'summary', 'function', 'trigger']);
    }
}
