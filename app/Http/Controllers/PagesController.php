<?php

namespace App\Http\Controllers;

use App\Models\Associates;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Topic;
use App\Models\User;
use App\Services\Knowledge\AchievementService;
use App\Services\Knowledge\SimilarContent;
use App\Services\Knowledge\TopicBadges;
use App\Services\Points\PointsClient;
use App\Services\Ux\UxSignals;
use App\Support\BusinessTools;
use App\Support\Input;
use App\Support\Knowledge\ContributionStats;
use App\Support\Knowledge\ModerationStatus;
use App\Support\KnowledgeCentre;
use Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Jetstream\Jetstream;

/**
 * The plain pages (about, FAQs, features, business tools, the legal pages), the search results page and a person's public profile.
 */
class PagesController extends Controller
{
    public function about(Request $request)
    {
        return view('about');
    }

    public function faqs(Request $request)
    {
        return view('faqs');
    }

    public function complains(Request $request)
    {
        return view('complains');
    }

    public function features(Request $request)
    {
        return view('features');
    }

    /** R-56: the public Business Tools page, built from the platform catalogue and the marketing layer in config/business_tools.php. */
    public function businessTools(Request $request)
    {
        return view('business-tools', ['page' => BusinessTools::page()]);
    }

    /**
     * Legal pages read their content from a Markdown source file (resources/markdown/*.md), the
     * same convention Jetstream's own termsAndPrivacyPolicy feature uses (see
     * vendor/laravel/jetstream/src/Http/Controllers/Livewire/TermsOfServiceController.php).
     * Keeping content in Markdown rather than inline Blade HTML is what makes it centrally
     * maintainable: editing the wording is a one-file content change, no markup to touch, and the
     * same file can be copied to another platform's resources/markdown/ directory unchanged.
     */
    public function terms(Request $request)
    {
        return view('terms', [
            'terms' => Str::markdown(file_get_contents(Jetstream::localizedMarkdownPath('terms.md'))),
        ]);
    }

    public function policy(Request $request)
    {
        return view('policy', [
            'policy' => Str::markdown(file_get_contents(Jetstream::localizedMarkdownPath('policy.md'))),
        ]);
    }

    public function cookies(Request $request)
    {
        return view('cookies', [
            'cookies' => Str::markdown(file_get_contents(Jetstream::localizedMarkdownPath('cookies.md'))),
        ]);
    }

    /** R-21: the vulnerability disclosure policy that security.txt's Policy line points at. */
    public function security(Request $request)
    {
        return view('security', [
            'security' => Str::markdown(file_get_contents(Jetstream::localizedMarkdownPath('security.md'))),
        ]);
    }

    public function solution_search_results()
    {
        // A search is words, not a document: anything past 200 characters is dropped rather than searched.
        $search_term = Str::limit(Input::text(request()->query('search', '')), 200, '');
        $driver = \DB::connection()->getDriverName();
        $startedAt = microtime(true);

        // ?topic=slug narrows the results to one topic. With no words, everything the visitor may see is listed (under
        // the topic, if one is chosen). No words means no word filter on every driver: on MySQL, MATCH ... AGAINST('')
        // matches no row, which left "Browse public answers" empty over the whole library.
        $topicSlug = trim(Input::text(request()->query('topic', '')));
        $topic = $topicSlug !== '' ? Topic::where('slug', $topicSlug)->first() : null;
        $textSearch = trim($search_term) !== '';

        // ?stage=starting|running|growing lists the researched library for one stage of a business.
        $stage = (string) request()->query('stage', '');
        $stage = array_key_exists($stage, KnowledgeCentre::STAGES) ? $stage : '';

        // Nothing typed, chosen or paged: the knowledge centre, not an unfiltered list (owner brief 2026-12-13, s7).
        if (! $textSearch && $topicSlug === '' && $stage === '' && request()->query('qpage') === null && request()->query('spage') === null) {
            return view('search_results', [
                'centre' => app(KnowledgeCentre::class)->data(),
                'searchTerm' => '',
                'topicSlug' => '',
                'stage' => '',
            ]);
        }

        $solutions = Solutions::query();
        $questions = Questions::query();

        if ($textSearch && ($driver === 'sqlite' || ($driver === 'mysql' && ! config('search.fulltext')))) {
            $solutions->where(function ($query) use ($search_term) {
                $query->where('solution_title', 'like', "%{$search_term}%")
                    ->orWhere('solution_description', 'like', "%{$search_term}%")
                    ->orWhere('tags', 'like', "%{$search_term}%");
            });

            $questions->where(function ($query) use ($search_term) {
                $query->where('question', 'like', "%{$search_term}%")
                    ->orWhere('description', 'like', "%{$search_term}%");
            });
        } elseif ($textSearch && $driver === 'pgsql') {
            // No FULLTEXT index exists on Postgres (the migrations only create one when the driver is
            // mysql — see create_solutions_table.php / create_questions_table.php), and MySQL's
            // MATCH()...AGAINST() syntax used below isn't valid Postgres SQL at all. ILIKE is Postgres's
            // native case-insensitive LIKE, so this mirrors the sqlite branch above.
            $solutions->where(function ($query) use ($search_term) {
                $query->where('solution_title', 'ilike', "%{$search_term}%")
                    ->orWhere('solution_description', 'ilike', "%{$search_term}%")
                    ->orWhere('tags', 'ilike', "%{$search_term}%");
            });

            $questions->where(function ($query) use ($search_term) {
                $query->where('question', 'ilike', "%{$search_term}%")
                    ->orWhere('description', 'ilike', "%{$search_term}%");
            });
        } elseif ($textSearch) {
            // mysql — a real FULLTEXT index backs these columns for this driver only.
            $solutions->whereRaw('MATCH (solution_title, solution_description, tags) AGAINST (?)', [$search_term]);
            $questions->whereRaw('MATCH (question, description) AGAINST (?)', [$search_term]);
        }

        if ($topicSlug !== '') {
            // A topic that does not exist matches nothing, rather than quietly ignoring the filter.
            $topic ? $solutions->inTopic($topic) : $solutions->whereRaw('0 = 1');
            $topic ? $questions->inTopic($topic) : $questions->whereRaw('0 = 1');
        }

        if ($stage !== '') {
            $questions->whereNotNull('questions.seed_key')->where('questions.library->audience', $stage);
            $solutions->whereRaw('0 = 1');
        }

        $results = [
            'questions' => $questions->with('user:id,name')->withCount(['comments', 'answers'])->orderBy('id', 'DESC')->paginate(10, ['*'], 'qpage')->withQueryString(),
            'solutions' => $solutions->with('user:id,name')->orderBy('id', 'DESC')->paginate(10, ['*'], 'spage')->withQueryString(),
        ];

        // Only the first page of a search with words in it is counted, and only there are close matches offered.
        $firstPageOfWords = $textSearch && trim($search_term) !== '' && request()->query('qpage') === null && request()->query('spage') === null;

        // R-12: a search that finds nothing is a friction signal. Only the fact is counted: never the words searched for.
        if ($firstPageOfWords) {
            $found = $results['questions']->total() + $results['solutions']->total();
            app(UxSignals::class)->record($found === 0 ? 'search.empty' : 'search.run', '/solution-results', $found === 0 ? 'failure' : 'success');
        }

        // Few hits by exact words: offer close matches by meaning (the same scorer the composers use), so a problem
        // described differently from the original wording is still found (R-16 phase 6).
        $related = [];
        $viewer = Auth::user();
        if ($viewer instanceof User && $firstPageOfWords
            && ($results['questions']->total() + $results['solutions']->total()) < (int) config('search.related_fallback_below')) {
            $related = app(SimilarContent::class)->find($viewer, 'question', $search_term);
        }

        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);
        if ($elapsedMs >= (int) config('search.log_slow_ms')) {
            \Log::info('Slow search', ['ms' => $elapsedMs, 'terms' => mb_strlen($search_term), 'topic' => $topicSlug !== '']);
        }

        return view('search_results', [
            'results' => $results,
            'related' => $related,
            'searchTerm' => $search_term,
            'topicSlug' => $topicSlug,
            'topicChoices' => Topic::active()->ordered()->get(),
            'activeTopic' => $topic,
            'stage' => $stage,
        ]);

    }

    public function show($id)
    {
        // Only yourself and people who share a company with you. Anyone else is
        // answered as if the profile did not exist.
        $get_profile = User::where('id', $id)->firstOrFail();
        $viewer = Auth::user();
        abort_unless($viewer instanceof User && $get_profile->profileOpenTo($viewer), 404);
        $association = Associates::where('user_id', Auth::id())->where('associate_id', $id)->whereNull('deleted_at')->first();

        $isOwner = Auth::id() === $get_profile->id;

        return view('profile.show', [
            'user' => $get_profile,
            'association' => $association,
            'stats' => ContributionStats::for($get_profile, $isOwner),
            // Milestones are not points: their own data, their own section. Others only see them when the owner shares them.
            'achievements' => app(AchievementService::class)->profileFor($get_profile, $isOwner),
            // Specialist badges: public unless the person hid them (the owner always sees their own).
            'badges' => app(TopicBadges::class)->forProfile($get_profile, $isOwner),
            // Points are the owner's own business: nobody else's profile view asks the ledger for them.
            'points' => $isOwner ? app(PointsClient::class)->summary((string) $get_profile->uuid) : null,
            'pointsConfigured' => $isOwner && app(PointsClient::class)->enabled(),
            // Moderation of someone's content is their own business: only the owner's view asks.
            'moderation' => $isOwner ? ModerationStatus::for($get_profile) : collect(),
        ]);
    }

    public function edit()
    {
        return view('profile.edit');
    }
}
