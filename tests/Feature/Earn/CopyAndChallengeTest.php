<?php

namespace Tests\Feature\Earn;

use App\Models\BusinessModel;
use App\Models\BusinessPack;
use App\Models\BusinessVerification;
use App\Models\ChallengeEnrolment;
use App\Models\PlatformFeature;
use App\Models\Team;
use App\Models\User;
use App\Services\Earn\FirstIncomeChallenge;
use App\Support\BusinessTools;
use App\Support\Processes\Rhythm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** R-76 P5: Copy a business that works, and the 30-day first-income challenge. */
class CopyAndChallengeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        PlatformFeature::query()->where('platform_key', 'infodot')->whereIn('key', ['copy_a_business', 'first_income_challenge'])->update(['state' => PlatformFeature::AVAILABLE]);
        $this->owner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->team = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Kasi Bakes', 'personal_team' => false]);
        $this->person = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
    }

    private function verify(): void
    {
        BusinessVerification::forceCreate(['team_id' => $this->team->id, 'status' => 'verified', 'category' => 'registered_company', 'registered_name' => 'Kasi Bakes',
            'registration_country' => 'South Africa', 'applicant_role' => 'Owner', 'declared_at' => now(), 'verified_at' => now(), 'expires_at' => now()->addYear()]);
    }

    private function words(): array
    {
        return ['headline' => 'A home bakery selling to two school tuck shops', 'what_they_sell' => 'Vetkoek, muffins and scones to two tuck shops, five days a week.',
            'startup_costs' => 'About R1 800: a second-hand oven tray set, flour and oil for the first week.', 'where_they_buy' => 'A wholesaler in town, paid in cash weekly.',
            'first_month' => 'About R3 200 in sales and R1 900 in costs, as we counted it.', 'lessons' => 'Ask for payment weekly, not monthly.', 'consent' => '1'];
    }

    public function test_the_empty_page_offers_the_reviewed_packs_until_a_business_shares(): void
    {
        // Packs closed: the page says only that nothing has been shared.
        $this->get(route('earn.models'))->assertOk()->assertSee('No business has shared its model yet.')->assertDontSee('Businesses you can start now');

        PlatformFeature::query()->where('platform_key', 'infodot')->where('key', 'business_packs')->update(['state' => PlatformFeature::AVAILABLE]);
        $pack = BusinessPack::query()->orderBy('id')->firstOrFail();
        $pack->forceFill(['status' => BusinessPack::PUBLISHED, 'published_at' => now()])->save();

        $this->get(route('earn.models'))->assertOk()
            ->assertSee('Businesses you can start now')
            ->assertSee($pack->title)
            ->assertSee('not a business\'s own story', false)
            ->assertSee(route('earn.pack', $pack), false);

        // Once a real business has shared, its story is the page and the packs step aside.
        $this->verify();
        $this->actingAs($this->owner)->post(route('earn.share.submit', $this->team), $this->words())->assertRedirect();
        BusinessModel::firstOrFail()->forceFill(['status' => 'published', 'published_at' => now()])->save();
        auth()->guard('web')->logout();

        $this->get(route('earn.models'))->assertOk()->assertSee('A home bakery')->assertDontSee('Businesses you can start now');
    }

    public function test_only_a_verified_business_owner_can_share_and_it_waits_for_review(): void
    {
        $this->actingAs($this->owner)->post(route('earn.share.submit', $this->team), $this->words())->assertSessionHasErrors('model');
        $this->verify();
        $this->actingAs($this->owner)->post(route('earn.share.submit', $this->team), array_diff_key($this->words(), ['consent' => 1]))->assertSessionHasErrors('consent');
        $this->actingAs($this->owner)->post(route('earn.share.submit', $this->team), $this->words())->assertRedirect();

        $model = BusinessModel::firstOrFail();
        $this->assertSame('in_review', $model->status);
        $this->get(route('earn.model', $model->id))->assertNotFound();
        $this->get(route('earn.models'))->assertOk()->assertDontSee('A home bakery');
    }

    public function test_a_reviewer_publishes_and_anyone_can_read_and_start_one_like_it(): void
    {
        $this->verify();
        $this->actingAs($this->owner)->post(route('earn.share.submit', $this->team), $this->words());
        $model = BusinessModel::firstOrFail();

        $this->actingAs($this->person)->post(route('earn.models.publish', $model->id))->assertNotFound();
        $reviewer = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $reviewer->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($reviewer)->get(route('earn.models.review'))->assertOk()->assertSee('A home bakery');
        $this->actingAs($reviewer)->post(route('earn.models.publish', $model->id))->assertRedirect();

        $this->app['auth']->forgetGuards();
        $this->get(route('earn.model', $model->id))->assertOk()->assertSee('as they reported them')->assertSee('Kasi Bakes');
        $this->actingAs($this->person)->post(route('earn.model.copy', $model->id), ['town' => 'Polokwane'])->assertRedirect();
        $this->assertDatabaseHas('business_model_copies', ['business_model_id' => $model->id, 'user_id' => $this->person->id, 'town' => 'Polokwane']);

        $this->actingAs($this->owner)->post(route('earn.share.withdraw', $this->team))->assertRedirect();
        $this->get(route('earn.model', $model->id))->assertNotFound();
    }

    public function test_the_copy_a_business_pages_count_the_stories_and_lead_to_starting_one(): void
    {
        // Nothing shared yet: the page says what a business shares, and a verified owner is asked to share.
        $this->get(route('earn.models'))->assertOk()->assertSee('Copy a business that works')->assertSee('What a business shares')
            ->assertSee('What they would do differently')->assertDontSee('Run a verified business?');
        $this->verify();
        $this->actingAs($this->owner)->get(route('earn.models'))->assertOk()->assertSee('Run a verified business?')->assertSee('Share how Kasi Bakes started')
            ->assertSee('href="'.route('earn.share', $this->team).'"', false);

        $this->actingAs($this->owner)->post(route('earn.share.submit', $this->team), $this->words())->assertRedirect();
        $model = BusinessModel::firstOrFail();
        $model->forceFill(['status' => 'published', 'published_at' => now(), 'reviewed_at' => now()])->save();
        $this->app['auth']->forgetGuards();

        // One story: the headline counts it and the card opens it.
        $this->get(route('earn.models'))->assertOk()->assertSee('1 verified business shows how it started')->assertSee('class="ix-platecard ix-platecard--model"', false)
            ->assertSee('Read how they started')->assertSee('Kasi Bakes')->assertDontSee('started one like it')->assertDontSee('No business has shared its model yet.');

        // The story page, signed out: every part that was written, and a way in.
        $this->get(route('earn.model', $model->id))->assertOk()->assertSee('All shared businesses')->assertSee('class="ix-packfacts"', false)
            ->assertSee('What it cost to start')->assertSee('Ask for payment weekly, not monthly.')->assertSee('Start one like this')
            ->assertSee('Sign in to say you are starting one like it.')->assertDontSee('name="town"', false);

        // Signed in: the form, then the noted state and the count on both pages.
        $this->actingAs($this->person)->get(route('earn.model', $model->id))->assertOk()->assertSee('name="town"', false)->assertSee('I want to start one like this');
        $this->actingAs($this->person)->post(route('earn.model.copy', $model->id), ['town' => 'Polokwane'])->assertRedirect();
        $this->actingAs($this->person)->get(route('earn.model', $model->id))->assertOk()->assertSee('You are starting one like it')->assertSee('<b>1</b> person', false)->assertDontSee('name="town"', false);
        $this->actingAs($this->person)->get(route('earn.models'))->assertOk()->assertSee('<b>1</b> started one like it', false);
    }

    public function test_the_share_page_asks_six_short_answers_and_says_where_the_story_stands(): void
    {
        // Not verified: the reason, and no form.
        $this->actingAs($this->owner)->get(route('earn.share', $this->team))->assertOk()->assertSee('Share how Kasi Bakes started')
            ->assertSee('Only verified businesses can share their model')->assertDontSee('Send for review');

        $this->verify();
        $html = $this->actingAs($this->owner)->get(route('earn.share', $this->team))->assertOk()
            ->assertSee('Not sent yet')->assertSee('Start with one line')->assertSee('What you sell')->assertSee('Your first month')
            ->assertSee('Send for review')->assertDontSee('Withdraw it')->getContent();
        $this->assertSame(6, substr_count($html, 'class="ix-fq__no"'));

        // A missing answer is named next to its field, and what was typed is kept.
        $this->actingAs($this->owner)->from(route('earn.share', $this->team))->post(route('earn.share.submit', $this->team), ['startup_costs' => ''] + $this->words())->assertSessionHasErrors('startup_costs');
        $this->actingAs($this->owner)->get(route('earn.share', $this->team))->assertSee('aria-invalid="true"', false)->assertSee('A home bakery selling to two school tuck shops');

        $this->actingAs($this->owner)->post(route('earn.share.submit', $this->team), $this->words())->assertRedirect();
        $this->actingAs($this->owner)->get(route('earn.share', $this->team))->assertSee('Waiting for review')->assertSee('Change what you shared')->assertSee('Withdraw it')->assertDontSee('See it as others do');

        BusinessModel::firstOrFail()->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $this->actingAs($this->owner)->get(route('earn.share', $this->team))->assertSee('Published')->assertSee('See it as others do')->assertSee('takes it off the page until a reviewer has read it again');

        $this->actingAs($this->owner)->post(route('earn.share.withdraw', $this->team))->assertRedirect();
        $this->actingAs($this->owner)->get(route('earn.share', $this->team))->assertSee('Withdrawn')->assertSee('Ask for payment weekly, not monthly.')->assertDontSee('Withdraw it');
    }

    public function test_the_challenge_opens_one_day_at_a_time_and_counts_a_streak(): void
    {
        $this->get(route('earn.challenge'))->assertOk()->assertSee('Sign in to join');
        $this->actingAs($this->person)->post(route('earn.challenge.start'), ['content_consent' => '0'])->assertRedirect();
        $e = ChallengeEnrolment::firstOrFail();
        $this->assertFalse($e->content_consent);

        $this->actingAs($this->person)->post(route('earn.challenge.tick'), ['day' => 2, 'done' => 1]);
        $this->assertSame([], $e->fresh()->done, 'day 2 is not open on day 1');

        $this->actingAs($this->person)->post(route('earn.challenge.tick'), ['day' => 1, 'done' => 1]);
        $this->travel(1)->days();
        $this->actingAs($this->person)->post(route('earn.challenge.tick'), ['day' => 2, 'done' => 1]);
        $this->actingAs($this->person)->get(route('earn.challenge'))->assertSee('Day 2 of 30')->assertSee('2 days in a row');
    }

    public function test_the_challenge_page_shows_the_30_tasks_before_joining_and_where_the_person_stands_after(): void
    {
        // Before joining: all 30 tasks by name, and no task's note.
        $html = $this->get(route('earn.challenge'))->assertOk()
            ->assertSee('30 small tasks, one a day, towards your first paid work')
            ->assertSee('Sign in to join')->assertSee('Create an account')
            ->assertSee('First rand earned')->assertSee('Nothing here promises income')
            ->assertDontSee('Leave the challenge')
            ->getContent();
        $this->assertSame(30, substr_count($html, 'class="ix-daylist__no"'));
        $this->actingAs($this->person)->get(route('earn.challenge'))->assertOk()->assertSee('Start day 1')->assertSee('faceless story');

        // Day 4, with day 1 done and days 2 and 3 missed.
        $this->actingAs($this->person)->post(route('earn.challenge.start'));
        $this->actingAs($this->person)->post(route('earn.challenge.tick'), ['day' => 1, 'done' => 1])->assertRedirect(route('earn.challenge').'#day-1');
        $this->travel(3)->days();
        $html = $this->actingAs($this->person)->get(route('earn.challenge'))->assertOk()
            ->assertSee('Day 4 of 30')
            ->assertSee('<b>1</b> of 30 tasks', false)
            ->assertSee('<b>2</b> tasks', false)
            ->assertSee('Catch up from day 2')
            ->assertSee('Mark day 4 done')
            ->assertSee('Opens on '.Rhythm::today()->addDay()->format('D j M'))
            ->assertSee('Not yet')
            ->assertDontSee('Tell three people. Use the first-customer script', false)
            ->getContent();
        $this->assertSame(4, substr_count($html, 'name="done"'), 'only the open days can be ticked');
        $this->assertSame(1, substr_count($html, 'aria-current="true"'));

        // Caught up: the button points at today, then at tomorrow.
        foreach ([2, 3] as $day) {
            $this->actingAs($this->person)->post(route('earn.challenge.tick'), ['day' => $day, 'done' => 1]);
        }
        $this->actingAs($this->person)->get(route('earn.challenge'))->assertSee('Do today&#039;s task', false)->assertSee('Nothing');
        $this->actingAs($this->person)->post(route('earn.challenge.tick'), ['day' => 4, 'done' => 1]);
        $this->actingAs($this->person)->get(route('earn.challenge'))->assertSee('Day 5 opens tomorrow')->assertSee("See tomorrow's task", false)->assertSee('4 days in a row');
    }

    public function test_day_30_records_only_that_the_person_was_paid_and_leaving_deletes_progress(): void
    {
        $this->actingAs($this->person)->post(route('earn.challenge.start'));
        $this->travel(29)->days();
        $this->actingAs($this->person)->post(route('earn.challenge.tick'), ['day' => 30, 'done' => 1])->assertSessionHas('status', 'Your first rand. Well done.');
        $this->assertNotNull(ChallengeEnrolment::firstOrFail()->first_income_at);
        $this->assertStringContainsString('"challenge"', $this->actingAs($this->person)->get(route('earn.export'))->streamedContent());

        $this->actingAs($this->person)->post(route('earn.challenge.leave'))->assertRedirect();
        $this->assertSame(0, ChallengeEnrolment::count());
    }

    public function test_both_parts_are_404_while_closed_and_join_the_earn_journey_when_open(): void
    {
        $this->assertContains('earn', array_column(BusinessTools::journey(), 'key'));
        PlatformFeature::query()->whereIn('key', ['copy_a_business', 'first_income_challenge'])->update(['state' => PlatformFeature::DEVELOPMENT]);
        $this->get(route('earn.models'))->assertNotFound();
        $this->get(route('earn.challenge'))->assertNotFound();
        $this->assertNotContains('earn', array_column(BusinessTools::journey(), 'key'));
    }

    public function test_the_challenge_moves_to_the_next_day_at_midnight_in_south_africa(): void
    {
        $challenge = app(FirstIncomeChallenge::class);
        $this->travelTo('2026-12-28 21:30:00');
        $enrolment = $challenge->start(User::factory()->create(), false);
        $this->assertSame([1, '2026-12-28'], [$challenge->today($enrolment), $enrolment->fresh()->started_on->toDateString()]);

        $this->travelTo('2026-12-28 22:49:00');
        $this->assertSame(2, $challenge->today($enrolment->fresh()));
        $this->assertSame('2026-12-29', Rhythm::today()->toDateString());
    }
}
