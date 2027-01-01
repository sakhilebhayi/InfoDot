<?php

namespace Tests\Feature\Journey;

use App\Mail\JourneyMail;
use App\Models\JourneyEmail;
use App\Models\SavedSolution;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\Topic;
use App\Models\User;
use App\Services\Growth\OnboardingFunnel;
use App\Services\Journey\JourneyKnowledge;
use App\Services\Journey\JourneyMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Knowledge\Concerns\MakesCommunity;
use Tests\TestCase;

class JourneyKnowledgeTest extends TestCase
{
    use MakesCommunity;
    use RefreshDatabase;

    private function owner(array $profile = []): User
    {
        $user = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => false]);
        $user->forceFill(['current_team_id' => $team->id])->save();
        if ($profile !== []) {
            TeamProfile::forceCreate(['team_id' => $team->id] + $profile);
        }

        return $user->fresh();
    }

    private function tag(string $slug, $solution): void
    {
        DB::table('solution_topic')->insert(['solution_id' => $solution->id, 'topic_id' => Topic::where('slug', $slug)->value('id')]);
    }

    /** Earlier guidance emails already sent long ago, so the education email is the only one due. */
    private function alreadyGuided(User $user): void
    {
        foreach (['profile' => ['profile_24h', 'profile_120h']] as $sequence => $steps) {
            foreach ($steps as $step) {
                JourneyEmail::create(['user_id' => $user->id, 'sequence' => $sequence, 'step' => $step, 'status' => 'sent', 'sent_at' => now()->subDays(8)]);
            }
        }
    }

    public function test_the_fourteen_categories_exist_as_topics(): void
    {
        $this->assertSame(14, Topic::whereIn('slug', array_keys(config('journey.knowledge')))->count());
    }

    public function test_categories_follow_the_challenges_named_then_the_stage(): void
    {
        $user = $this->owner(['stage' => 'running', 'offering' => 'services', 'challenges' => ['finances']]);
        $rows = JourneyKnowledge::for($user);

        $this->assertCount(14, $rows);
        $this->assertSame('financial-management', $rows[0]['slug']);
        $this->assertStringContainsString('managing finances', $rows[0]['why']);
        $this->assertSame('Suits your stage', collect($rows)->firstWhere('slug', 'pricing-products-and-services')['why']);
        $this->assertNull(collect($rows)->firstWhere('slug', 'finding-a-business-idea')['why']);
    }

    public function test_a_person_with_no_answers_still_sees_every_category_in_order(): void
    {
        $user = User::factory()->create();
        $slugs = array_column(JourneyKnowledge::for($user), 'slug');

        $this->assertSame(array_keys(config('journey.knowledge')), $slugs);
    }

    public function test_the_page_says_plainly_when_a_category_is_empty(): void
    {
        $user = $this->owner();

        $this->actingAs($user)->get(route('journey.knowledge'))->assertOk()->assertSee('Business knowledge')->assertSee('No solutions here yet')->assertSee('not professional advice');
    }

    public function test_saving_is_private_toggles_and_done_is_the_persons_own_mark(): void
    {
        $author = $this->person('Author');
        $solution = $this->solution($author);
        $reader = $this->owner();

        $this->actingAs($reader)->post(route('solutions.save', $solution->id))->assertRedirect();
        $this->assertDatabaseHas('saved_solutions', ['user_id' => $reader->id, 'solution_id' => $solution->id, 'status' => 'saved']);

        $this->get(route('solutions.view', $solution->id))->assertOk()->assertSee('Saved: remove from my list');

        $this->post(route('solutions.save.done', $solution->id))->assertRedirect();
        $this->assertSame('done', SavedSolution::first()->status);
        $this->assertNotNull(SavedSolution::first()->done_at);

        $this->get(route('journey.knowledge'))->assertOk()->assertSee('data-saved', false)->assertSee('Done: move back');

        $this->actingAs($author)->get(route('journey.knowledge'))->assertOk()->assertDontSee('data-saved', false);

        $this->actingAs($reader)->post(route('solutions.save', $solution->id));
        $this->assertSame(0, SavedSolution::count());
    }

    public function test_opening_a_solution_saves_nothing_and_a_hidden_one_cannot_be_saved(): void
    {
        $author = $this->person('Author');
        $public = $this->solution($author);
        $private = $this->solution($author, 'team', 'Company only note');
        $stranger = $this->owner();

        $this->actingAs($stranger)->get(route('solutions.view', $public->id))->assertOk();
        $this->assertSame(0, SavedSolution::count());

        $this->post(route('solutions.save', $private->id))->assertNotFound();
        $this->assertSame(0, SavedSolution::count());
    }

    public function test_done_needs_a_saved_row(): void
    {
        $solution = $this->solution($this->person('Author'));

        $this->actingAs($this->owner())->post(route('solutions.save.done', $solution->id))->assertNotFound();
    }

    public function test_the_education_email_names_a_real_category_with_real_solutions_and_stops_once_saved(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        Mail::fake();
        config(['journey_mail.enabled' => true, 'journey_mail.sequences.education.enabled' => true]);

        $user = $this->owner(['stage' => 'running', 'offering' => 'services', 'challenges' => ['finances']]);
        $user->forceFill(['email_verified_at' => now()->subDays(12), 'created_at' => now()->subDays(12), 'last_active_at' => now()->subDays(2)])->save();
        $this->alreadyGuided($user);
        $solution = $this->solution($this->person('Author'));

        // Nothing to read in the category yet, so nothing is promised.
        $this->assertSame([], collect(app(JourneyMailer::class)->run())->where('sequence', 'education')->all());

        $this->tag('financial-management', $solution);
        $sent = collect(app(JourneyMailer::class)->run())->where('user', $user->id)->first();
        $this->assertSame('education_financial-management', $sent['step']);
        Mail::assertSent(JourneyMail::class, fn (JourneyMail $m) => str_contains(implode(' ', $m->copy['lines']), 'not professional advice') && $m->unsubscribeUrl !== null);
    }

    public function test_the_education_email_is_not_sent_to_someone_who_saved_a_solution(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        Mail::fake();
        config(['journey_mail.enabled' => true, 'journey_mail.sequences.education.enabled' => true]);

        $user = $this->owner(['stage' => 'running', 'offering' => 'services', 'challenges' => ['finances']]);
        $user->forceFill(['email_verified_at' => now()->subDays(12), 'created_at' => now()->subDays(12), 'last_active_at' => now()->subDays(2)])->save();
        $this->alreadyGuided($user);
        $solution = $this->solution($this->person('Author'));
        $this->tag('financial-management', $solution);
        SavedSolution::create(['user_id' => $user->id, 'solution_id' => $solution->id]);

        $this->assertSame([], collect(app(JourneyMailer::class)->run())->where('sequence', 'education')->all());
    }

    public function test_the_funnel_ranks_where_most_people_stop(): void
    {
        $funnel = app(OnboardingFunnel::class);
        $rows = [
            ['label' => 'Email verified', 'parent' => 'Account created', 'lost' => 40, 'of_parent' => 60.0],
            ['label' => 'Business created', 'parent' => 'Email verified', 'lost' => 5, 'of_parent' => 90.0],
            ['label' => 'Signed in', 'parent' => 'Account created', 'lost' => 0, 'of_parent' => 100.0],
            ['label' => 'Account created', 'parent' => null, 'lost' => null, 'of_parent' => null],
        ];

        $ranked = $funnel->biggestDropOffs($rows);
        $this->assertSame(['Email verified', 'Business created'], array_column($ranked, 'label'));
        $this->assertSame(40, $ranked[0]['lost']);
    }
}
