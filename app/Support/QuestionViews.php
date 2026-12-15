<?php

namespace App\Support;

use App\Models\Questions;
use Illuminate\Http\Request;

/**
 * The knowledge centre's only analytics (owner 2026-12-15, "Add a view count"): how many times a public question's page
 * has been opened. One number on the question, nothing about the reader. Crawlers and link previews are not counted,
 * and a visitor who opens the same question again in the same session is counted once.
 */
class QuestionViews
{
    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget|python|headless|lighthouse/i';

    /** At most this many question ids are remembered per session; older ones fall off. */
    private const REMEMBER = 200;

    private const SESSION_KEY = 'knowledge.viewed_questions';

    public function count(?Questions $question, Request $request): void
    {
        if ($question === null
            || $question->visibility !== Questions::VISIBILITY_PUBLIC
            || $question->hidden_at !== null
            || ! $request->isMethod('GET')
            || preg_match(self::BOTS, (string) $request->userAgent()) === 1) {
            return;
        }

        if ($request->hasSession()) {
            /** @var list<int> $seen */
            $seen = (array) $request->session()->get(self::SESSION_KEY, []);
            if (in_array($question->id, $seen, true)) {
                return;
            }
            $seen[] = $question->id;
            $request->session()->put(self::SESSION_KEY, array_slice($seen, -self::REMEMBER));
        }

        // Through the base query builder, so the question's updated_at (its "last changed") does not move.
        Questions::withoutGlobalScopes()->whereKey($question->id)->toBase()->increment('views');
    }
}
