<?php

namespace App\Support;

use App\Models\Answer;
use App\Models\Questions;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What search engines read on a public question page (owner, 2026-12-13, "make both public"). Google's QAPage rules,
 * read 2026-12-13 (developers.google.com/search/docs/appearance/structured-data/qapage): one question per page that
 * people can answer, only once it has an answer, and every answer's whole text; the accepted answer is the one accepted
 * on the site, never the newest. FAQPage is not used: Google stopped showing it in 2026, and these pages take answers.
 */
final class KnowledgeMarkup
{
    /**
     * The QAPage block for a question and its published answers (accepted first), ready to sit inside a script tag:
     * every "<", ">", "&" and quote is escaped, so an answer can never close the tag.
     *
     * @param  Collection<int, Answer>  $answers
     */
    public static function qaPage(Questions $question, Collection $answers, string $url): string
    {
        $accepted = $answers->first(fn (Answer $answer) => $answer->accepted_at !== null);
        $suggested = $answers->reject(fn (Answer $answer) => $accepted !== null && $answer->is($accepted))->values();

        $entity = array_filter([
            '@type' => 'Question',
            'name' => (string) $question->question,
            'text' => trim((string) $question->description) !== '' ? (string) $question->description : null,
            'answerCount' => $answers->count(),
            'datePublished' => $question->created_at?->toAtomString(),
            'author' => self::author($question->user),
            'acceptedAnswer' => $accepted ? self::answer($accepted, $url) : null,
            'suggestedAnswer' => $suggested->isNotEmpty() ? $suggested->map(fn (Answer $answer) => self::answer($answer, $url))->all() : null,
        ], fn ($value) => $value !== null);

        return (string) json_encode(
            ['@context' => 'https://schema.org', '@type' => 'QAPage', 'mainEntity' => $entity],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    }

    /** An answer's opening words for a page description: a leading "In short" label line is dropped, spacing folded. */
    public static function summary(string $body): string
    {
        $body = (string) preg_replace('/\A\s*In short\s*\R/u', '', $body);

        return trim((string) preg_replace('/\s+/u', ' ', $body));
    }

    /** @return array<string, mixed> */
    private static function answer(Answer $answer, string $url): array
    {
        return array_filter([
            '@type' => 'Answer',
            'text' => (string) $answer->body,
            'url' => $url.'#answer-'.$answer->id,
            'datePublished' => $answer->created_at?->toAtomString(),
            'dateModified' => $answer->updated_at?->toAtomString(),
            'author' => self::author($answer->user),
        ], fn ($value) => $value !== null);
    }

    /** @return array<string, string>|null The official account is InfoDot itself; a former member has no author. */
    private static function author(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return $user->isOfficialAccount()
            ? ['@type' => 'Organization', 'name' => 'InfoDot', 'url' => route('welcome')]
            : ['@type' => 'Person', 'name' => (string) $user->name];
    }
}
