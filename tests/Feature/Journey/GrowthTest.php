<?php

namespace Tests\Feature\Journey;

use App\Models\Enquiry;
use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Journey\AcquisitionGuide;
use App\Services\Journey\BusinessFacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GrowthTest extends TestCase
{
    use RefreshDatabase;

    private function owner(array $profile = []): array
    {
        $user = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => false, 'name' => 'Karoo Boreholes']);
        $user->forceFill(['current_team_id' => $team->id])->save();
        TeamProfile::forceCreate(['team_id' => $team->id] + $profile);

        return [$user->fresh(), $team];
    }

    private function enquiry(Team $team, array $attrs = []): Enquiry
    {
        return Enquiry::forceCreate($attrs + ['uuid' => (string) Str::uuid(), 'team_id' => $team->id, 'subject' => 'Quote please', 'category' => 'general', 'status' => Enquiry::NEW]);
    }

    public function test_the_dashboard_counts_only_what_exists(): void
    {
        [$user, $team] = $this->owner(['visibility' => 'public', 'accepts_enquiries' => true, 'products_services' => 'Boreholes']);
        $this->enquiry($team);
        $this->enquiry($team, ['first_response_at' => now()]);

        $r = $this->actingAs($user)->get(route('journey.growth'))->assertOk();
        $r->assertSee('Enquiries received')->assertSee('2 (2 in the last 30 days)')->assertSee('Not shown here');
        $r->assertDontSee('Revenue this');
    }

    public function test_facts_and_recommendations_follow_the_enquiries(): void
    {
        [, $team] = $this->owner(['visibility' => 'public', 'accepts_enquiries' => true, 'products_services' => 'Boreholes']);
        $this->enquiry($team, ['created_at' => now()->subDays(3)]);

        $f = BusinessFacts::for($team);
        $this->assertSame(1, $f['enquiries']['waiting']);
        $this->assertSame(3, $f['enquiries']['oldest_waiting_days']);
        $keys = array_column(BusinessFacts::recommendations($team, $f), 'key');
        $this->assertSame('reply', $keys[0]);
    }

    public function test_a_replied_enquiry_is_not_waiting_and_an_appointment_request_is_not_counted_as_waiting(): void
    {
        [, $team] = $this->owner(['visibility' => 'public', 'accepts_enquiries' => true]);
        $this->enquiry($team, ['first_response_at' => now()]);
        $this->enquiry($team, ['category' => Enquiry::APPOINTMENT]);

        $this->assertSame(0, BusinessFacts::for($team)['enquiries']['waiting']);
    }

    public function test_a_private_page_and_missing_products_are_flagged_and_nothing_invented(): void
    {
        [, $team] = $this->owner(['visibility' => 'private']);

        $keys = array_column(BusinessFacts::recommendations($team, BusinessFacts::for($team)), 'key');
        $this->assertContains('public', $keys);
        $this->assertContains('products', $keys);
        $this->assertNotContains('reply', $keys);
        $this->assertLessThanOrEqual(4, count($keys));
    }

    public function test_pending_invitations_and_platforms_are_counted(): void
    {
        [, $team] = $this->owner(['visibility' => 'public', 'accepts_enquiries' => true, 'products_services' => 'x']);
        TeamInvitation::forceCreate(['team_id' => $team->id, 'email' => 'a@b.co', 'role' => 'editor']);
        PlatformEntitlement::create(['team_id' => $team->id, 'platform_key' => 'tasks', 'status' => 'active', 'source' => 'free']);

        $f = BusinessFacts::for($team);
        $this->assertSame(1, $f['pending_invites']);
        $this->assertSame(1, $f['platforms']);
        $this->assertSame(1, $f['people']);
    }

    public function test_the_guide_ticks_only_what_a_fact_proves(): void
    {
        [, $team] = $this->owner(['visibility' => 'public', 'accepts_enquiries' => true, 'products_services' => 'Boreholes']);
        $parts = collect(AcquisitionGuide::for($team, BusinessFacts::for($team)))->keyBy('key');

        $this->assertCount(5, $parts);
        $find = collect($parts['find']['items'])->keyBy('title');
        $this->assertTrue($find['Make your business page public']['done']);
        $this->assertTrue($find['Accept enquiries']['done']);
        $this->assertFalse($parts['convert']['items'][0]['done']);   // no enquiry yet
        $this->assertNull($find['Read about marketing and sales']['done']);
        $this->assertNull($parts['revenue']['items'][0]['done']);     // income cannot be measured here
    }

    public function test_the_guide_page_makes_no_promises_and_says_where_it_cannot_see(): void
    {
        [$user] = $this->owner(['visibility' => 'public']);

        $this->actingAs($user)->get(route('journey.customers'))->assertOk()
            ->assertSee('Nothing here promises customers or income')->assertSee('InfoDot does not see your sales or costs');
    }

    public function test_someone_without_a_business_is_sent_to_set_one_up_and_guests_to_sign_in(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('journey.growth'))->assertRedirect(route('onboarding.business'));
        $this->actingAs($user)->get(route('journey.customers'))->assertRedirect(route('onboarding.business'));
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(route('journey.growth'))->assertRedirect();
        $this->get(route('journey.customers'))->assertRedirect();
    }

    public function test_a_plain_member_never_sees_another_businesss_figures(): void
    {
        [, $team] = $this->owner(['visibility' => 'public']);
        $this->enquiry($team);
        $member = User::factory()->create();
        $team->users()->attach($member->id, ['role' => 'editor']);
        $member->forceFill(['current_team_id' => $team->id])->save();

        // A member who is not an owner or administrator manages no business, so they get no figures.
        $this->actingAs($member)->get(route('journey.growth'))->assertRedirect(route('onboarding.business'));
    }
}
