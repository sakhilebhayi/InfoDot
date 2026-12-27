<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Topic;
use App\Support\Knowledge\PublicTopics;
use App\Support\Knowledge\TopicStats;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Browse by topic. The counts on the index are public ones (published to everyone, not hidden), the same for every
 * visitor. A topic page lists what the signed-in person may see under it, by the usual visibility rules.
 *
 * Owner, 2026-12-15: the topic pages are open to everyone. A visitor who is not signed in (or has not confirmed their
 * email) is shown the public pages: only work shared with everyone (PublicTopics), page by page, with the markup
 * search engines read. A signed-in member is shown the pages exactly as before.
 */
class TopicsController extends Controller
{
    private const LIST_LIMIT = 50;

    /** Questions on one public topic page. */
    public const PUBLIC_PAGE_SIZE = 40;

    public function index(Request $request, PublicTopics $public): View
    {
        if (! $this->isMember($request)) {
            $rows = $public->listed();

            return view('topics.public-index', [
                'rows' => $rows,
                'questionTotal' => $public->questions()->count(),
            ]);
        }

        $counts = TopicStats::publicCounts();
        $topics = Topic::active()->ordered()->get();

        return view('topics.index', [
            'topics' => $topics,
            'counts' => $counts,
            'untagged' => [
                'questions' => Questions::withoutGlobalScopes()->openToAll()->untagged()->count(),
                'solutions' => Solutions::withoutGlobalScopes()->openToAll()->untagged()->count(),
            ],
        ]);
    }

    public function show(Request $request, Topic $topic, PublicTopics $public): View
    {
        if (! $this->isMember($request)) {
            return $this->showPublic($request, $topic, $public);
        }

        $counts = TopicStats::forTopic($topic->id);

        $questions = $topic->questions()
            ->with(['user', 'topics'])
            ->withCount(['comments', 'answers' => fn ($q) => $q->where('status', Answer::PUBLISHED)])
            ->latest('questions.created_at')->latest('questions.id')
            ->limit(self::LIST_LIMIT)->get();

        $solutions = $topic->solutions()
            ->with(['user', 'topics'])
            ->latest('solutions.created_at')->latest('solutions.id')
            ->limit(self::LIST_LIMIT)->get();

        return view('topics.show', [
            'topic' => $topic,
            'counts' => $counts,
            'questions' => $questions,
            'solutions' => $solutions,
            'questionTotal' => $topic->questions()->count(),
            'solutionTotal' => $topic->solutions()->count(),
        ]);
    }

    private function showPublic(Request $request, Topic $topic, PublicTopics $public): View
    {
        $questions = $public->questions($topic)
            ->orderBy('questions.question')->orderBy('questions.id')
            ->paginate(self::PUBLIC_PAGE_SIZE, ['questions.id', 'questions.question', 'questions.description', 'questions.status']);

        // A page past the end, or a topic with nothing anyone can open, is not a page.
        abort_if($questions->currentPage() > max(1, $questions->lastPage()), 404);

        $solutions = $public->solutions($topic)->orderBy('solutions.solution_title')
            ->get(['solutions.id', 'solutions.solution_title', 'solutions.solution_description', 'solutions.steps']);

        abort_if($questions->total() === 0 && $solutions->isEmpty(), 404);

        return view('topics.public-show', [
            'topic' => $topic,
            'summary' => PublicTopics::summary($topic),
            'questions' => $questions,
            'solutions' => $questions->onFirstPage() ? $solutions : collect(),
            'solutionTotal' => $solutions->count(),
            'others' => $public->listed()->reject(fn (array $row) => $row['topic']->is($topic))->take(12)->values(),
        ]);
    }

    /** A signed-in person who has confirmed their email: the member pages. Anyone else: the public ones. */
    private function isMember(Request $request): bool
    {
        return $request->user()?->hasVerifiedEmail() === true;
    }
}
