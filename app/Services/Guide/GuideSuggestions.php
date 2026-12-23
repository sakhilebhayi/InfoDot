<?php

namespace App\Services\Guide;

use Illuminate\Support\Str;

/**
 * Business Guide G2: three or four questions to start from, chosen by the page the person is on. Each one is a question the guide
 * answers from what InfoDot holds (GuideSuggestionsTest asks every one and expects an answer), so a suggestion never leads nowhere.
 */
class GuideSuggestions
{
    /** Route name patterns, first match wins, and the questions offered there. */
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

    private const DEFAULT = ['Where do I create an invoice?', 'How do I add another employee?', 'Where can I see my outstanding steps?', 'How do I ask a question?'];

    /** @return list<string> */
    public function for(?string $routeName): array
    {
        foreach (self::BY_PAGE as $pattern => $questions) {
            if ($routeName !== null && Str::is($pattern, $routeName)) {
                return $questions;
            }
        }

        return self::DEFAULT;
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_values(array_unique(array_merge(self::DEFAULT, ...array_values(self::BY_PAGE))));
    }
}
