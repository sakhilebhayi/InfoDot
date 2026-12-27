<?php

namespace Tests\Feature\Controllers;

use App\Models\OnboardingEvent;
use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\User;
use App\Services\Onboarding\FirstFourPlatforms;
use App\Services\Platforms\EntitlementRefused;
use App\Services\Platforms\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Refactoring Phase 5b: pins Onboarding\RecommendationsController (the page without a company, saving aims, and the
 * exact status line from switching on the first-four platforms, including refusals).
 */
class RecommendationsControllerPinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // The local environment may point platforms at development hosts; the offer must not depend on that.
        foreach (array_keys(config('ecosystem.platforms')) as $key) {
            config(['ecosystem.platforms.'.$key.'.url' => 'https://'.$key.'.infodot.co.za']);
        }
    }

    private function person(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => true]);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user->fresh();
    }

    private function company(string $name = 'Northwind Freight'): Team
    {
        $owner = $this->person();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => $name]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return $team;
    }

    /** @return array<string, string> key => name */
    private function offered(Team $team): array
    {
        return app(FirstFourPlatforms::class)->for($team->owner->fresh(), $team->fresh())->pluck('name', 'key')->all();
    }

    public function test_show_without_a_company_redirects_to_business_setup(): void
    {
        $this->actingAs($this->person())->get(route('onboarding.recommendations'))->assertRedirect(route('onboarding.business'));
        $this->assertSame(0, OnboardingEvent::where('step', 'platforms_recommended')->count());
    }

    public function test_show_for_a_company_records_the_recommendation_event(): void
    {
        $team = $this->company();

        $this->actingAs($team->owner)->get(route('onboarding.recommendations'))->assertOk()->assertViewHas('team', fn (Team $t) => $t->is($team));
        $this->assertSame(1, OnboardingEvent::where('step', 'platforms_recommended')->count());
    }

    public function test_update_without_a_company_is_not_found(): void
    {
        $this->actingAs($this->person())->post(route('onboarding.recommendations.update'), ['objectives' => ['manage_money']])->assertNotFound();
    }

    public function test_update_saves_unique_aims_records_the_event_and_flashes(): void
    {
        $team = $this->company();

        $this->actingAs($team->owner)->post(route('onboarding.recommendations.update'), ['objectives' => ['manage_money', 'manage_people', 'manage_money']])
            ->assertRedirect(route('onboarding.recommendations'))
            ->assertSessionHas('status', 'Your aims are saved.');

        $this->assertSame(['manage_money', 'manage_people'], $team->profile()->first()->objectives);
        $this->assertSame(1, OnboardingEvent::where('step', 'objectives_set')->count());
    }

    public function test_update_with_no_aims_clears_them_and_records_no_event(): void
    {
        $team = $this->company();
        $team->profileOrNew()->forceFill(['objectives' => ['manage_money']])->save();

        $this->actingAs($team->owner)->post(route('onboarding.recommendations.update'), [])
            ->assertRedirect(route('onboarding.recommendations'))
            ->assertSessionHas('status', 'Your aims are saved.');

        $this->assertNull($team->profile()->first()->objectives);
        $this->assertSame(0, OnboardingEvent::where('step', 'objectives_set')->count());
    }

    public function test_update_refuses_unknown_aims_and_more_than_the_maximum(): void
    {
        $team = $this->company();

        $this->actingAs($team->owner)->post(route('onboarding.recommendations.update'), ['objectives' => ['rule_the_world']])
            ->assertSessionHasErrors(['objectives.0']);
        $this->actingAs($team->owner)->post(route('onboarding.recommendations.update'), ['objectives' => array_slice(array_keys(config('onboarding.objectives')), 0, 6)])
            ->assertSessionHasErrors(['objectives']);
        $this->assertNull($team->profile()->first()?->objectives);
    }

    public function test_update_by_a_plain_member_is_not_found(): void
    {
        $team = $this->company();
        $member = $this->person();
        $team->users()->attach($member, ['role' => 'member']);
        $member->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($member)->post(route('onboarding.recommendations.update'), ['objectives' => ['manage_money']])->assertNotFound();
    }

    public function test_activate_flashes_the_names_switched_on_and_records_the_event_once(): void
    {
        $team = $this->company();
        $offered = $this->offered($team);
        [$first, $second] = array_keys($offered);

        $this->actingAs($team->owner)->post(route('onboarding.platforms.activate'), ['company' => $team->uuid, 'platforms' => [$first, $second, $first]])
            ->assertRedirect(route('onboarding.recommendations'))
            ->assertSessionHas('status', 'Switched on: '.$offered[$first].', '.$offered[$second].'.');
        $this->assertSame(1, OnboardingEvent::where('step', 'platform_activated')->count(), 'the funnel keeps one event per person, company and step');
    }

    public function test_activate_lists_keys_not_on_the_list_after_nothing_was_switched_on(): void
    {
        $team = $this->company();

        $this->actingAs($team->owner)->post(route('onboarding.platforms.activate'), ['company' => $team->uuid, 'platforms' => ['made-up', 'also-fake']])
            ->assertRedirect(route('onboarding.recommendations'))
            ->assertSessionHas('status', 'Nothing was switched on. made-up is not on the list. also-fake is not on the list.');
    }

    public function test_activate_reports_a_refusal_by_platform_name_and_carries_on_with_the_rest(): void
    {
        $team = $this->company();
        $offered = $this->offered($team);
        [$first, $second] = array_keys($offered);

        $this->mock(Entitlements::class, function ($mock) use ($first) {
            $mock->shouldReceive('activate')->andReturnUsing(function (Team $t, string $key) use ($first) {
                if ($key === $first) {
                    throw new EntitlementRefused('That one has a price.');
                }

                return new PlatformEntitlement;
            });
        });

        $this->actingAs($team->owner)->post(route('onboarding.platforms.activate'), ['company' => $team->uuid, 'platforms' => [$first, $second]])
            ->assertSessionHas('status', 'Switched on: '.$offered[$second].'. '.$offered[$first].': That one has a price.');
        $this->assertSame(1, OnboardingEvent::where('step', 'platform_activated')->count());
    }

    public function test_activate_validation_needs_a_company_and_at_least_one_platform(): void
    {
        $team = $this->company();

        $this->actingAs($team->owner)->post(route('onboarding.platforms.activate'), ['platforms' => ['x']])->assertSessionHasErrors(['company']);
        $this->actingAs($team->owner)->post(route('onboarding.platforms.activate'), ['company' => $team->uuid, 'platforms' => []])->assertSessionHasErrors(['platforms']);
    }

    public function test_activate_for_a_company_that_is_no_longer_current_is_a_conflict_with_the_message(): void
    {
        $team = $this->company();

        $this->actingAs($team->owner)->postJson(route('onboarding.platforms.activate'), ['company' => 'not-this-company', 'platforms' => ['x']])
            ->assertStatus(409)
            ->assertJson(['message' => 'You have switched company since this page was opened. Go back and try again.']);
    }

    public function test_activate_without_a_company_is_not_found(): void
    {
        $this->actingAs($this->person())->post(route('onboarding.platforms.activate'), ['company' => 'x', 'platforms' => ['x']])->assertNotFound();
    }
}
