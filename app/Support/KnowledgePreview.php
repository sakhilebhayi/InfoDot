<?php

namespace App\Support;

use App\Models\Answer;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Steps;
use App\Models\Topic;
use App\Models\User;
use App\Services\Demo\DemoRegistry;
use App\Support\Knowledge\PublicTopics;
use App\Support\Knowledge\TopicMarkup;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * The door to a question or solution. Reading one needs an account; finding one does not: a signed-out visitor (or a
 * search engine) who follows a link to something shared with everyone is given a preview, the title and the same few
 * words a search result shows, and the way in. Everything else is as it always was: a company's own item, a hidden or
 * withdrawn one and a number that does not exist all send a signed-out visitor to sign in, so the answer never says
 * whether it is there.
 *
 * Two exceptions. Owner, 2026-12-13 ("Yes, official only"): a solution the official InfoDot account has shared with
 * everyone is read in full, its whole text and its steps. Owner, 2026-12-13 ("make both public"): every question shared
 * with everyone is read in full, with all its published answers, and carries the markup search engines read
 * (KnowledgeMarkup). The comments and the files stay for members on both.
 */
final class KnowledgePreview
{
    /** How much of the text a preview shows: the same as a search result. */
    public const EXCERPT = 150;

    /**
     * What to answer before the page itself is built, or null when the signed-in reader goes on to the full page.
     * $item is what the visibility scopes found for this request (null when nothing they may see has that number).
     */
    public static function door(?User $reader, Questions|Solutions|null $item): View|RedirectResponse|null
    {
        if ($reader !== null) {
            // Both pages sat behind "verified": a signed-in person who has not confirmed their email is still asked to.
            return $reader->hasVerifiedEmail() ? null : redirect()->route('verification.notice');
        }

        if ($item === null) {
            return redirect()->guest(route('login'));
        }

        // After signing in from the preview, the person lands on the page they came to read.
        session()->put('url.intended', url()->current());

        return view('knowledge.preview', self::describe($item));
    }

    /** @return array<string, mixed> */
    private static function describe(Questions|Solutions $item): array
    {
        $isSolution = $item instanceof Solutions;
        $text = trim((string) preg_replace('/\s+/', ' ', (string) ($isSolution ? $item->solution_description : $item->description)));

        if ($isSolution) {
            $steps = Steps::where('solution_id', $item->id)->count();
            $holds = $steps > 0 ? 'This solution has '.$steps.' '.Str::plural('step', $steps).'.' : null;
        } else {
            $replies = $item->answers()->count() + $item->comments()->count();
            $holds = $replies > 0 ? 'This question has '.$replies.' '.Str::plural('reply', $replies).'.' : 'This question is waiting for an answer.';
        }

        // A former member's items have no author: those are never the official library.
        $official = $item->user()->first()?->isOfficialAccount() === true;
        // A question shared with everyone is read in full; a solution only when it is the official library's.
        $full = $isSolution ? $official : true;

        // Published answers only (never a flagged or removed one), the accepted answer first, then oldest first.
        $answers = $isSolution
            ? collect()
            : Answer::where('question_id', $item->id)->where('status', Answer::PUBLISHED)->with('user:id,name,email')
                ->orderByRaw('accepted_at is null')->orderBy('id')->get(['id', 'user_id', 'body', 'accepted_at', 'created_at', 'updated_at']);

        $url = $isSolution ? route('solutions.view', ['id' => $item->id]) : route('questions.view', ['qid' => $item->id]);
        $demo = app(DemoRegistry::class)->has($item);

        // Where it sits (owner, 2026-12-15): home, topics, its first topic, then this page; and, for a question, what the library
        // names beside it. A demonstration item is never linked into the public library.
        $topics = $item->topics->sortBy(['sort_order', 'id'])->values();
        $title = $isSolution ? $item->solution_title : $item->question;
        $trail = [['InfoDot', url('/')], ['Topics', route('topics')]];
        $firstTopic = $topics->first();
        if ($firstTopic instanceof Topic) {
            $trail[] = [$firstTopic->name, $firstTopic->url()];
        }
        $trail[] = [$title, $url];
        $besides = ! $isSolution && ! $demo ? app(PublicTopics::class)->besides($item) : ['questions' => collect(), 'solutions' => collect(), 'processes' => collect()];

        return [
            'item' => $item,
            'full' => $full,
            'official' => $official,
            'text' => $full ? (string) ($isSolution ? $item->solution_description : $item->description) : '',
            'steps' => $full && $isSolution
                ? Steps::where('solution_id', $item->id)->orderBy('id')->get(['solution_heading', 'solution_body'])
                : collect(),
            'answers' => $answers,
            'kind' => $isSolution ? 'solution' : 'question',
            'title' => $title,
            'topics' => $topics,
            'trail' => $trail,
            'breadcrumbs' => $demo ? null : TopicMarkup::breadcrumbs($trail),
            'besides' => $besides,
            // A question with an answer is described by its best answer: that is what a searcher came for.
            'excerpt' => Str::limit($answers->isNotEmpty() ? KnowledgeMarkup::summary((string) $answers->first()->body) : $text, self::EXCERPT),
            // Google's QAPage markup: a question with at least one answer, never a demonstration.
            'markup' => ! $isSolution && ! $demo && $answers->isNotEmpty() ? KnowledgeMarkup::qaPage($item, $answers, $url) : null,
            'holds' => $holds,
            'solved' => ! $isSolution && (int) $item->status === 1,
            'verified' => $isSolution && $item->isVerified(),
            'url' => $url,
            // A demonstration item (R-49) is shown to people, never offered to a search engine or passed on.
            'demo' => $demo,
        ];
    }
}
