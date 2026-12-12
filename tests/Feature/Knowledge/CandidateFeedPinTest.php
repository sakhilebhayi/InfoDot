<?php

namespace Tests\Feature\Knowledge;

use App\Services\Knowledge\AnswerService;
use App\Services\Knowledge\ModerationService;
use App\Services\Library\CandidateFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Knowledge\Concerns\MakesCommunity;
use Tests\Feature\Knowledge\Concerns\MakesTopics;
use Tests\TestCase;

/**
 * Refactoring Phase 4g: pins every field of a feed item for each kind, straight from CandidateFeed::page, so the
 * answer and solution facts can move into their own methods without one value changing.
 */
class CandidateFeedPinTest extends TestCase
{
    use MakesCommunity;
    use MakesTopics;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-27 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_an_accepted_answer_is_every_field_exactly(): void
    {
        $asker = $this->person('Asker');
        $answerer = $this->person('Answerer');
        $answer = app(AnswerService::class)->accept($this->answer($this->question($asker), $answerer), $asker);

        $this->assertSame([[
            'contribution_ref' => 'infodot:answer:'.$answer->id,
            'kind' => 'answer',
            'topics' => [],
            'url' => route('questions.view', ['qid' => $answer->question_id]).'#answer-'.$answer->id,
            'author_uuid' => $answerer->uuid,
            'created_at' => '2026-10-27T08:00:00Z',
            'edited_at' => null,
            'accepted_by_independent' => true,
            'accepted_at' => '2026-10-27T08:00:00Z',
            'verified_by_independent' => false,
            'verified_at' => null,
            'helpful_count' => 0,
            'tried_count' => 0,
            'reuse_count' => 0,
            'hidden' => false,
            'reversed' => false,
        ]], (new CandidateFeed)->page(null, 50)['items']);
    }

    public function test_a_verified_solution_at_version_two_is_every_field_exactly_and_counts_people_who_tried_it(): void
    {
        $writer = $this->person('Writer');
        $solution = $this->solution($writer);
        app(ModerationService::class)->verify($solution, $this->moderator('Checker'));
        Carbon::setTestNow('2026-10-27 09:30:00');
        DB::table('solutions')->where('id', $solution->id)->update(['version' => 2, 'updated_at' => now()]);
        DB::table('solution_confirmations')->insert(['solution_id' => $solution->id, 'user_id' => $this->person('Tried')->id, 'created_at' => now(), 'updated_at' => now()]);

        $item = (new CandidateFeed)->page(null, 50)['items'][0];

        $this->assertSame([
            'contribution_ref' => 'infodot:solution:'.$solution->id,
            'kind' => 'solution',
            'topics' => [],
            'url' => route('solutions.view', ['id' => $solution->id]),
            'author_uuid' => $writer->uuid,
            'created_at' => '2026-10-27T08:00:00Z',
            'edited_at' => '2026-10-27T09:30:00Z',
            'accepted_by_independent' => false,
            'accepted_at' => null,
            'verified_by_independent' => true,
            'verified_at' => '2026-10-27T08:00:00Z',
            'helpful_count' => 0,
            'tried_count' => 1,
            'reuse_count' => 0,
            'hidden' => false,
            'reversed' => false,
        ], $item);
    }

    public function test_an_answer_hidden_through_its_question_and_a_solution_verified_by_its_author(): void
    {
        $asker = $this->person('Asker');
        $answer = app(AnswerService::class)->accept($this->answer($this->question($asker), $this->person('Answerer')), $asker);
        DB::table('questions')->where('id', $answer->question_id)->update(['hidden_at' => now()]);

        $writer = $this->moderator('Writer');
        $solution = $this->solution($writer);
        DB::table('solutions')->where('id', $solution->id)->update(['verified_at' => now(), 'verified_by' => $writer->id, 'updated_at' => now()->addHour()]);

        $items = collect((new CandidateFeed)->page(null, 50)['items'])->keyBy('kind');

        $this->assertSame([true, false, true], [$items['answer']['hidden'], $items['answer']['reversed'], $items['answer']['accepted_by_independent']]);
        $this->assertSame([false, true, false, null], [$items['solution']['hidden'], $items['solution']['reversed'], $items['solution']['verified_by_independent'], $items['solution']['verified_at']]);
    }
}
