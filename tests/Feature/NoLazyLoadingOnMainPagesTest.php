<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * R73-P3: the busiest pages must not load a relationship once per row. With lazy loading forbidden, each page is opened with several rows of
 * everything it lists; one query per row would throw here instead of slowing the live site.
 */
class NoLazyLoadingOnMainPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        parent::tearDown();
    }

    public static function pages(): array
    {
        return [['/home'], ['/questions'], ['/solutions'], ['/businesses?all=1'], ['/people'], ['/notifications'], ['/topics']];
    }

    #[DataProvider('pages')]
    public function test_a_page_with_many_rows_does_not_load_a_relationship_per_row(string $path): void
    {
        $viewer = User::factory()->withPersonalTeam()->create();

        foreach (range(1, 4) as $i) {
            $author = User::factory()->withPersonalTeam()->create();
            Questions::withoutSyncingToSearch(fn () => Questions::create(['user_id' => $author->id, 'team_id' => $author->current_team_id, 'visibility' => 'team', 'question' => "Question $i about suppliers", 'description' => 'x']));
            Solutions::withoutSyncingToSearch(fn () => Solutions::create(['user_id' => $author->id, 'team_id' => $author->current_team_id, 'visibility' => 'team', 'solution_title' => "Solution $i", 'solution_description' => 'x', 'tags' => 'a']));
            $team = Team::forceCreate(['user_id' => $author->id, 'name' => "Business $i", 'personal_team' => false]);
            $team->profileOrNew()->forceFill(['visibility' => 'public', 'description' => 'Does useful things.'])->save();
        }

        Model::preventLazyLoading();

        $this->actingAs($viewer)->get($path)->assertSuccessful();
    }

    public function test_a_question_and_a_solution_with_several_people_around_them_load_without_a_query_per_row(): void
    {
        $author = User::factory()->withPersonalTeam()->create();
        $question = Questions::withoutSyncingToSearch(fn () => Questions::create(['user_id' => $author->id, 'team_id' => $author->current_team_id, 'visibility' => 'team', 'question' => 'How do we onboard suppliers?', 'description' => 'x']));
        $solution = Solutions::withoutSyncingToSearch(fn () => Solutions::create(['user_id' => $author->id, 'team_id' => $author->current_team_id, 'visibility' => 'team', 'solution_title' => 'Onboarding', 'solution_description' => 'x', 'tags' => 'a']));

        foreach (range(1, 4) as $i) {
            $commenter = User::factory()->withPersonalTeam()->create();
            foreach ([$question, $solution] as $item) {
                $comment = new Comment(['body' => "Reply $i"]);
                $comment->forceFill(['user_id' => $commenter->id, 'commentable_id' => $item->id, 'commentable_type' => $item->getMorphClass()])->save();
            }
        }

        Model::preventLazyLoading();

        $this->actingAs($author);
        $this->get(route('questions.view', ['qid' => $question->id]))->assertSuccessful();
        $this->get(route('solutions.view', ['id' => $solution->id]))->assertSuccessful();
    }
}
