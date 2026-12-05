<?php

namespace Tests\Feature\Journey;

use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Journey\Journey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class JourneyTest extends TestCase
{
    use RefreshDatabase;

    private function owner(bool $verified = true): User
    {
        $user = User::factory()->create(['email_verified_at' => $verified ? Carbon::now() : null]);
        $personal = Team::factory()->create(['user_id' => $user->id, 'personal_team' => true]);
        $user->forceFill(['current_team_id' => $personal->id])->save();

        return $user->fresh();
    }

    private function business(User $owner): Team
    {
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => 'Karoo Boreholes']);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return $team;
    }

    private function states(User $user): array
    {
        return collect(Journey::for($user->fresh())['stages'])->pluck('state', 'key')->all();
    }

    public function test_a_newcomer_is_asked_to_create_a_company_and_nothing_is_ticked(): void
    {
        $user = $this->owner();
        $j = Journey::for($user);

        $this->assertSame('profile', $j['next']['stage']);
        $this->assertSame(route('onboarding.business'), $j['next']['url']);
        $s = $this->states($user);
        $this->assertSame('done', $s['account']);
        $this->assertSame('current', $s['profile']);
        $this->assertSame('untracked', $s['revenue']);
        $this->assertSame('untracked', $s['growth']);
    }

    public function test_opening_a_page_completes_nothing(): void
    {
        $user = $this->owner();
        $this->business($user);
        $this->actingAs($user)->get(route('journey.discovery'))->assertOk();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $this->assertSame('current', $this->states($user)['profile']);
    }

    public function test_discovery_needs_stage_offering_and_a_challenge_or_aim(): void
    {
        $user = $this->owner();
        $team = $this->business($user);
        TeamProfile::forceCreate(['team_id' => $team->id, 'description' => 'Boreholes', 'contact_email' => 'a@b.co', 'stage' => 'idea']);

        $this->actingAs($user)->post(route('journey.discovery.update'), ['stage' => 'idea'])->assertRedirect(route('dashboard'));
        $this->assertNotSame('done', $this->states($user)['discovery']);

        $this->actingAs($user)->post(route('journey.discovery.update'), ['stage' => 'idea', 'offering' => 'services', 'challenges' => ['customers', 'finances']])->assertRedirect();
        $this->assertSame('done', $this->states($user)['discovery']);
        $this->assertDatabaseHas('onboarding_events', ['user_id' => $user->id, 'step' => 'discovery_completed']);
    }

    public function test_bad_answers_are_refused(): void
    {
        $user = $this->owner();
        $this->business($user);

        $this->actingAs($user)->post(route('journey.discovery.update'), ['stage' => 'nonsense'])->assertSessionHasErrors('stage');
        $this->actingAs($user)->post(route('journey.discovery.update'), ['challenges' => ['a', 'b', 'c', 'd', 'e', 'f']])->assertSessionHasErrors('challenges');
    }

    public function test_planning_applies_only_to_businesses_not_yet_running(): void
    {
        $user = $this->owner();
        $team = $this->business($user);
        $this->assertSame('upcoming', $this->states($user)['planning']);

        TeamProfile::forceCreate(['team_id' => $team->id, 'stage' => 'running']);
        $this->assertSame('skipped', $this->states($user)['planning']);

        TeamProfile::where('team_id', $team->id)->update(['stage' => 'idea']);
        $this->assertNotSame('skipped', $this->states($user)['planning']);
    }

    public function test_tools_stage_follows_a_platform_actually_held(): void
    {
        $user = $this->owner();
        $team = $this->business($user);
        $this->assertNotSame('done', $this->states($user)['tools']);

        PlatformEntitlement::create(['team_id' => $team->id, 'platform_key' => 'tasks', 'status' => 'active', 'source' => 'free']);
        $this->assertSame('done', $this->states($user)['tools']);
    }

    public function test_home_shows_the_journey_and_one_next_step(): void
    {
        $user = $this->owner();
        $this->business($user);

        $r = $this->actingAs($user)->get(route('dashboard'));
        $r->assertOk()->assertSee('data-journey', false)->assertSee('Your next step');
        $r->assertSee('Not tracked yet');
    }

    public function test_discovery_is_for_the_signed_in_only(): void
    {
        $this->get(route('journey.discovery'))->assertRedirect();
    }

    public function test_a_solo_owner_finishes_operations_by_using_a_tool_without_inviting_anyone(): void
    {
        $user = $this->owner();
        $team = $this->business($user);
        PlatformEntitlement::create(['team_id' => $team->id, 'platform_key' => 'tasks', 'status' => 'active', 'source' => 'free']);
        $this->assertNotSame('done', $this->states($user)['operations']);

        $user->forceFill(['platform_opened_at' => now()])->save();

        $this->assertSame('done', $this->states($user)['operations']);
        $this->assertFalse($team->users()->exists() || $team->teamInvitations()->exists());
    }

    public function test_customers_is_done_when_the_page_is_public_and_takes_enquiries_not_when_someone_writes(): void
    {
        $user = $this->owner();
        $team = $this->business($user);
        TeamProfile::forceCreate(['team_id' => $team->id, 'visibility' => TeamProfile::PUBLIC, 'accepts_enquiries' => false]);
        $this->assertNotSame('done', $this->states($user)['customers']);

        TeamProfile::where('team_id', $team->id)->update(['accepts_enquiries' => true]);
        $this->assertSame('done', $this->states($user)['customers']);

        TeamProfile::where('team_id', $team->id)->update(['visibility' => 'private']);
        $this->assertNotSame('done', $this->states($user)['customers']);
    }

    public function test_the_profile_stage_does_not_demand_a_logo(): void
    {
        $user = $this->owner();
        $team = $this->business($user);
        $team->forceFill(['industry' => 'construction'])->save();
        TeamProfile::forceCreate(['team_id' => $team->id, 'description' => 'Boreholes across the Karoo', 'contact_email' => 'a@b.co']);

        $this->assertFalse($team->logo()->exists());
        $this->assertSame('done', $this->states($user)['profile']);
    }

    public function test_the_end_of_the_journey_still_points_somewhere(): void
    {
        $user = $this->owner();
        $team = $this->business($user);
        $team->forceFill(['industry' => 'construction'])->save();
        TeamProfile::forceCreate(['team_id' => $team->id, 'description' => 'Boreholes', 'contact_email' => 'a@b.co', 'stage' => 'running', 'offering' => 'services', 'challenges' => ['customers'], 'visibility' => TeamProfile::PUBLIC, 'accepts_enquiries' => true]);
        PlatformEntitlement::create(['team_id' => $team->id, 'platform_key' => 'tasks', 'status' => 'active', 'source' => 'free']);
        $user->forceFill(['platform_opened_at' => now()])->save();

        $this->assertNull(Journey::for($user->fresh())['next']);
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()->assertSee('data-journey-all-done', false)->assertSee(route('journey.growth'), false);
    }
}
