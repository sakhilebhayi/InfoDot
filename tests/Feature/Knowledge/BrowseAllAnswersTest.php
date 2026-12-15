<?php

namespace Tests\Feature\Knowledge;

use App\Models\Questions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * "Browse public answers" opens /solution-results with no words. It must list everything the visitor may see.
 * Live runs MySQL, where a word filter for nothing (MATCH ... AGAINST('')) matches no row, so the page said
 * "Nothing has been shared publicly yet" over 1,486 published questions. No words means no word filter, on every driver.
 */
class BrowseAllAnswersTest extends TestCase
{
    use RefreshDatabase;

    private function author(): User
    {
        $author = User::factory()->withPersonalTeam()->create();
        $this->assertInstanceOf(User::class, $author);

        return $author;
    }

    private function publicQuestion(User $author, string $text): Questions
    {
        $question = new Questions;
        $question->forceFill([
            'user_id' => $author->id, 'team_id' => $author->current_team_id, 'visibility' => Questions::VISIBILITY_PUBLIC,
            'question' => $text, 'description' => $text.' A longer description of the problem.',
        ])->save();

        return $question;
    }

    public function test_browsing_with_no_words_lists_public_questions_without_a_word_filter(): void
    {
        $author = $this->author();
        $this->publicQuestion($author, 'How do I register for VAT?');
        $this->publicQuestion($author, 'Who approves purchase orders?');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get(route('solution_search_results'));
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk()
            ->assertSee('How do I register for VAT?')
            ->assertSee('Who approves purchase orders?')
            ->assertDontSee('Nothing has been shared publicly yet');
        $this->assertSame(2, $response->viewData('results')['questions']->total());

        $wordFilters = collect($log)->filter(fn (array $q): bool => in_array('%%', $q['bindings'], true)
            || str_contains(strtolower($q['query']), 'against'));
        $this->assertCount(0, $wordFilters, 'no words must mean no word filter: on MySQL it matches nothing');
    }

    public function test_blank_words_count_as_no_words(): void
    {
        $author = $this->author();
        $this->publicQuestion($author, 'How do I register for VAT?');

        $response = $this->get(route('solution_search_results', ['search' => '   ']))->assertOk();

        $this->assertSame(1, $response->viewData('results')['questions']->total());
        $response->assertDontSee('Nothing has been shared publicly yet');
    }

    public function test_words_still_narrow_the_list(): void
    {
        $author = $this->author();
        $this->publicQuestion($author, 'How do I register for VAT?');
        $wanted = $this->publicQuestion($author, 'Who approves purchase orders?');

        $questions = $this->get(route('solution_search_results', ['search' => 'purchase']))->assertOk()->viewData('results')['questions'];

        $this->assertSame([$wanted->id], collect($questions->items())->pluck('id')->all());
    }
}
