<?php

namespace Tests\Feature\Knowledge;

use App\Models\Questions;
use App\Models\Topic;
use App\Models\User;
use App\Support\KnowledgeCentre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "Browse public answers" with nothing typed is the business knowledge centre (owner brief 2026-12-13, section 7):
 * the researched library by stage, by subject, newest and most read. "Most read" rests on a view count that keeps
 * nothing about the reader (owner 2026-12-15, "Add a view count").
 */
class KnowledgeCentreTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $author = User::factory()->withPersonalTeam()->create();
        $this->assertInstanceOf(User::class, $author);
        $this->author = $author;
        KnowledgeCentre::forget();
    }

    /** @param  array<string, mixed>  $extra */
    private function question(string $text, ?string $stage = 'starting', array $extra = []): Questions
    {
        $question = new Questions;
        $question->forceFill(array_merge([
            'user_id' => $this->author->id, 'team_id' => $this->author->current_team_id,
            'visibility' => Questions::VISIBILITY_PUBLIC, 'question' => $text, 'description' => $text.' Described.',
            'seed_key' => $stage === null ? null : Str::slug($text),
            'library' => $stage === null ? null : ['audience' => $stage, 'level' => 'beginner', 'last_reviewed' => '2026-12-15'],
        ], $extra))->save();

        return $question;
    }

    public function test_nothing_typed_shows_the_knowledge_centre_with_the_library_only(): void
    {
        $this->question('How do I register a company?', 'starting');
        $this->question('How do I price my services?', 'running');
        $this->question('How do I open a second branch?', 'growing');
        $this->question('A community question, not researched', null);
        $this->question('A hidden library question', 'starting', ['hidden_at' => now()]);
        $this->question('A company-only library question', 'starting', ['visibility' => Questions::VISIBILITY_COMPANY]);

        $response = $this->get(route('solution_search_results'))->assertOk();

        $response->assertSee('Answers for your business')
            ->assertSee('What would you like to know about your business?')
            ->assertSee('How do I register a company?')
            ->assertSee('How do I price my services?')
            ->assertSee('How do I open a second branch?')
            ->assertSee('Checked 15 Dec 2026')
            ->assertDontSee('A hidden library question')
            ->assertDontSee('A company-only library question')
            ->assertDontSee('Most read');
        // The search box above the page suggests recent public questions of its own.
        $this->assertStringNotContainsString('A community question, not researched', Str::after((string) $response->getContent(), '<main'));

        $centre = $response->viewData('centre');
        $this->assertSame(3, $centre['total']);
        $this->assertSame([1, 1, 1], array_column($centre['stages'], 'total'));
    }

    public function test_signed_in_people_see_the_same_centre(): void
    {
        $this->question('How do I register a company?', 'starting');

        $this->actingAs($this->author)->get(route('solution_search_results'))->assertOk()
            ->assertSee('Answers for your business')
            ->assertSee('How do I register a company?');
    }

    public function test_subjects_count_only_the_library(): void
    {
        $topic = Topic::create(['slug' => 'kc-money', 'name' => 'Kc money', 'active' => true, 'sort_order' => 990]);
        $empty = Topic::create(['slug' => 'kc-empty', 'name' => 'Kc empty subject', 'active' => true, 'sort_order' => 991]);
        $this->question('How do I read a cash flow statement?', 'running')->topics()->attach($topic->id);
        $this->question('Community money question', null)->topics()->attach($topic->id);
        $this->question('Another community one', null)->topics()->attach($empty->id);

        $topics = $this->get(route('solution_search_results'))->assertOk()->assertDontSee('Kc empty subject')->viewData('centre')['topics'];

        $this->assertSame(1, (int) $topics->firstWhere('slug', 'kc-money')->library_count);
    }

    public function test_a_stage_lists_only_that_stages_library_questions(): void
    {
        $this->question('How do I register a company?', 'starting');
        $this->question('How do I price my services?', 'running');
        $this->question('A community question about starting', null);

        $response = $this->get(route('solution_search_results', ['stage' => 'starting']))->assertOk();

        $this->assertSame(['How do I register a company?'], collect($response->viewData('results')['questions']->items())->pluck('question')->all());
        $this->assertSame(0, $response->viewData('results')['solutions']->total());
        $response->assertSee('starting a business');
    }

    public function test_an_unknown_stage_is_ignored(): void
    {
        $this->get(route('solution_search_results', ['stage' => 'retiring']))->assertOk()->assertSee('Answers for your business');
    }

    public function test_words_still_give_the_results_ledger(): void
    {
        $this->question('How do I register a company?', 'starting');

        $response = $this->get(route('solution_search_results', ['search' => 'company']))->assertOk();

        $response->assertViewMissing('centre');
        $this->assertNotNull($response->viewData('results'));
    }

    public function test_opening_a_public_question_counts_one_view_per_session_and_keeps_its_last_changed(): void
    {
        $question = $this->question('How do I register a company?');
        $changed = Carbon::parse('2026-12-01 10:00:00');
        Questions::withoutGlobalScopes()->whereKey($question->id)->toBase()->update(['updated_at' => $changed]);

        $this->get(route('questions.view', ['qid' => $question->id]))->assertOk();
        $this->get(route('questions.view', ['qid' => $question->id]))->assertOk();

        $fresh = Questions::withoutGlobalScopes()->findOrFail($question->id);
        $this->assertSame(1, (int) $fresh->views);
        $this->assertTrue($fresh->updated_at->equalTo($changed));
    }

    public function test_crawlers_and_private_questions_are_not_counted(): void
    {
        $public = $this->question('How do I register a company?');
        $private = $this->question('Our own internal question', null, ['visibility' => Questions::VISIBILITY_COMPANY]);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get(route('questions.view', ['qid' => $public->id]));
        $this->actingAs($this->author)->get(route('questions.view', ['qid' => $private->id]))->assertOk();

        $this->assertSame(0, (int) Questions::withoutGlobalScopes()->findOrFail($public->id)->views);
        $this->assertSame(0, (int) Questions::withoutGlobalScopes()->findOrFail($private->id)->views);
    }

    public function test_most_read_appears_only_once_reading_is_counted_and_is_ranked_by_views(): void
    {
        foreach (range(1, 5) as $n) {
            $this->question("Library question {$n}", 'running', ['views' => $n]);
        }

        $this->assertTrue($this->get(route('solution_search_results'))->viewData('centre')['mostRead']->isEmpty(), 'below the floor: hidden');

        Questions::withoutGlobalScopes()->where('question', 'Library question 3')->toBase()->update(['views' => KnowledgeCentre::MOST_READ_FLOOR + 5]);
        KnowledgeCentre::forget();

        $response = $this->get(route('solution_search_results'))->assertOk()->assertSee('Most read');
        $this->assertSame('Library question 3', $response->viewData('centre')['mostRead']->first()->question);
    }
}
