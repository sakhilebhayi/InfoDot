<?php

namespace Tests\Feature\Earn;

use App\Models\BusinessModel;
use App\Models\BusinessPack;
use App\Models\BusinessVerification;
use App\Models\ChallengeEnrolment;
use App\Models\PlatformFeature;
use App\Models\Team;
use App\Models\User;
use App\Support\BusinessTools;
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
}
