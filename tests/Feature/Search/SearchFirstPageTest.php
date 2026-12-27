<?php

namespace Tests\Feature\Search;

use App\Models\User;
use App\Services\Knowledge\SimilarContent;
use App\Services\Ux\UxSignals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Refactoring Phase 4c: the search results page counts a search and offers close matches only on the first page of a
 * search that has words in it. Pinned before that condition, written twice in PagesController, gets one name.
 */
class SearchFirstPageTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, string> $query */
    private function search(array $query): TestResponse
    {
        return $this->get(route('solution_search_results', $query));
    }

    public function test_a_word_search_is_counted_on_its_first_page_only(): void
    {
        $signals = $this->spy(UxSignals::class);

        $this->search(['search' => 'invoices'])->assertOk();
        $this->search(['search' => 'invoices', 'qpage' => '2'])->assertOk();
        $this->search(['search' => 'invoices', 'spage' => '2'])->assertOk();

        $signals->shouldHaveReceived('record')->with('search.empty', '/solution-results', 'failure')->once();
        $signals->shouldNotHaveReceived('record', ['search.run', '/solution-results', 'success']);
    }

    public function test_no_words_or_a_topic_alone_is_not_counted(): void
    {
        $signals = $this->spy(UxSignals::class);

        $this->search(['search' => '   '])->assertOk();
        $this->search([])->assertOk();
        $this->search(['topic' => 'no-such-topic'])->assertOk();

        $signals->shouldNotHaveReceived('record', ['search.empty', '/solution-results', 'failure']);
        $signals->shouldNotHaveReceived('record', ['search.run', '/solution-results', 'success']);
    }

    public function test_close_matches_are_looked_for_only_for_a_signed_in_person_on_the_first_page(): void
    {
        config(['search.related_fallback_below' => 3]);
        $this->mock(SimilarContent::class, fn (MockInterface $m) => $m->shouldReceive('find')->once()->with(\Mockery::type(User::class), 'question', 'invoices')->andReturn([]));

        $this->search(['search' => 'invoices'])->assertOk();
        $person = User::factory()->create();
        $this->actingAs($person)->get(route('solution_search_results', ['search' => 'invoices', 'qpage' => '2']))->assertOk();
        $this->actingAs($person)->get(route('solution_search_results', ['search' => 'invoices']))->assertOk();
    }

    public function test_a_slow_search_is_logged_with_its_length_not_its_words(): void
    {
        config(['search.log_slow_ms' => 0]);
        Log::spy();

        $this->search(['search' => 'invoices', 'topic' => ''])->assertOk();

        Log::shouldHaveReceived('info')->with('Slow search', \Mockery::on(fn ($c) => $c['terms'] === 8 && $c['topic'] === false && is_int($c['ms'])))->once();
    }
}
