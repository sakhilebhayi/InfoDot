<?php

namespace App\Services\Guide;

use App\Models\Team;
use App\Models\User;
use App\Services\Results\StepHelp;
use Illuminate\Support\Str;

/**
 * Business Guide G2: three or four questions to start from, chosen by the page the person is on. A question that leads to one of
 * InfoDot's pages names that page (a GuidePages key) and is offered only when this person may open it, so a member is never invited
 * to edit a business page only managers can edit. The rest lead to platforms, processes or help articles, which every person gets
 * an answer about. GuidePanelTest asks every question as an owner, a member and a person with no company and expects an answer.
 */
class GuideSuggestions
{
    /** Each question and the page it leads to, or null when it leads to a platform, process or help article. */
    private const QUESTIONS = [
        'Where do I create an invoice?' => null,
        'How do I add another employee?' => 'company-settings',
        'Where can I see my outstanding steps?' => 'my-steps',
        'How do I ask a question?' => 'seek',
        'How do I hire an employee?' => null,
        'Where do I find process templates?' => 'process-templates',
        'How do I register a business?' => null,
        'Where do I set goals?' => 'goals',
        'How do I update my business page?' => 'business-page',
        'Where do I see the platforms we have?' => 'platforms',
        'Where do I find solutions?' => 'solutions',
        'Where are my points?' => 'points',
        'Where are my collections?' => 'collections',
        'Where do I keep documents?' => null,
        'How do I manage projects?' => null,
        'How do I change my password?' => 'settings',
        'Where do I choose my notifications?' => 'notice-settings',
        'I cannot sign in' => null,
    ];

    /** Route name patterns, first match wins, and the questions offered there, best first. */
    private const BY_PAGE = [
        'business.processes*' => ['Where can I see my outstanding steps?', 'How do I hire an employee?', 'Where do I find process templates?'],
        'business.journey*' => ['Where do I find process templates?', 'How do I register a business?', 'Where do I set goals?'],
        'business.*' => ['How do I update my business page?', 'How do I add another employee?', 'Where do I create an invoice?'],
        'teams.*' => ['How do I add another employee?', 'How do I update my business page?', 'Where do I see the platforms we have?'],
        'questions*' => ['How do I ask a question?', 'Where do I find solutions?', 'Where are my points?'],
        'solutions*' => ['How do I ask a question?', 'Where are my collections?', 'Where do I find solutions?'],
        'ecosystem.*' => ['Where do I create an invoice?', 'Where do I keep documents?', 'How do I manage projects?'],
        'platforms.*' => ['Where do I create an invoice?', 'Where do I keep documents?', 'How do I manage projects?'],
        'profile.*' => ['How do I change my password?', 'Where do I choose my notifications?', 'I cannot sign in'],
    ];

    /** Used to fill up to four when the page's own questions are fewer, or not open to this person. */
    private const DEFAULT = ['Where do I create an invoice?', 'How do I add another employee?', 'Where can I see my outstanding steps?', 'How do I ask a question?', 'How do I hire an employee?', 'Where do I keep documents?'];

    public function __construct(private GuidePages $pages, private StepHelp $stepHelp) {}

    /** @return list<string> */
    public function for(User $user, ?Team $team, ?string $routeName): array
    {
        $open = $this->pages->for($user, $team);
        $offered = fn (string $question): bool => (self::QUESTIONS[$question] ?? null) === null || isset($open[self::QUESTIONS[$question]]);

        $picked = $this->stepHelp->offered($routeName) ? [StepHelp::QUESTION] : [];
        foreach (array_merge($this->forPage($routeName), self::DEFAULT) as $question) {
            if (! in_array($question, $picked, true) && $offered($question)) {
                $picked[] = $question;
            }
            if (count($picked) === 4) {
                break;
            }
        }

        return $picked;
    }

    /** @return list<string> */
    private function forPage(?string $routeName): array
    {
        foreach (self::BY_PAGE as $pattern => $questions) {
            if ($routeName !== null && Str::is($pattern, $routeName)) {
                return $questions;
            }
        }

        return [];
    }

    /**
     * Every question, with the page it needs (null for none).
     *
     * @return array<string, string|null>
     */
    public static function all(): array
    {
        return self::QUESTIONS;
    }
}
