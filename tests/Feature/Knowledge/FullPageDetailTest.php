<?php

namespace Tests\Feature\Knowledge;

use App\Models\Questions;
use App\Models\Solutions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner 2026-12-15: a question and a solution are read across the full page, not in a 1280px column with a 68ch cap. */
class FullPageDetailTest extends TestCase
{
    use RefreshDatabase;

    private function author(): User
    {
        $author = User::factory()->withPersonalTeam()->create();
        $this->assertInstanceOf(User::class, $author);

        return $author;
    }

    public function test_a_question_page_uses_the_full_page_layout(): void
    {
        $author = $this->author();
        $question = new Questions;
        $question->forceFill([
            'user_id' => $author->id, 'team_id' => $author->current_team_id, 'visibility' => Questions::VISIBILITY_PUBLIC,
            'question' => 'How do I register for VAT?', 'description' => 'Turnover passed the threshold this year.',
        ])->save();

        $this->actingAs($author)->get(route('questions.view', $question->id))
            ->assertOk()
            ->assertSee('class="ix-detail ix-detail--full"', false);
    }

    public function test_a_solution_page_uses_the_full_page_layout(): void
    {
        $author = $this->author();
        $solution = Solutions::withoutSyncingToSearch(fn () => Solutions::create([
            'user_id' => $author->id, 'team_id' => $author->current_team_id, 'solution_title' => 'Doing the till cash-up',
            'solution_description' => 'Count, record, bank.', 'tags' => 'till, cash', 'duration' => 1, 'duration_type' => 'hours', 'steps' => 3,
        ]));

        $this->actingAs($author)->get(route('solutions.view', $solution->id))
            ->assertOk()
            ->assertSee('class="ix-detail ix-detail--full"', false);
    }

    public function test_the_full_page_layout_lifts_the_page_and_text_caps(): void
    {
        $css = (string) file_get_contents(resource_path('css/infodot/13-detail-pages.css'));

        $this->assertStringContainsString('body:has(.ix-detail--full) :is(.ix-band__inner, .ix-subnav__inner, .ix-page, .ix-foot)', $css);
        $this->assertMatchesRegularExpression('/\.ix-detail--full :is\(\.ix-prose, \.ix-answerform, \.ix-thread\) \{\s*max-width: none;/', $css);
    }
}
