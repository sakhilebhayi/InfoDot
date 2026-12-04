<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TeamLicence;
use App\Models\TeamProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Audit round 2 (2026-12-04): two gaps found by reading the code, closed and pinned. */
class AuditRound2SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $visibility): Team
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => 'Karoo Boreholes']);
        TeamLicence::create(['team_id' => $team->id, 'purchased_seats' => 2, 'payment_status' => 'active']);
        $team->profile()->updateOrCreate([], ['visibility' => $visibility, 'description' => 'We drill boreholes.']);

        return $team;
    }

    public function test_a_members_only_business_is_not_shown_to_an_unconfirmed_sign_up(): void
    {
        $team = $this->company(TeamProfile::MEMBERS);

        $this->assertTrue($team->isVisibleTo(User::factory()->create()));
        $this->assertFalse($team->isVisibleTo(User::factory()->unverified()->create()));
        $this->assertFalse($team->isVisibleTo(null));
    }

    public function test_the_company_s_own_people_still_see_a_members_only_page_before_confirming(): void
    {
        $team = $this->company(TeamProfile::MEMBERS);
        $member = User::factory()->unverified()->create();
        $team->users()->attach($member, ['role' => 'member']);

        $this->assertTrue($team->isVisibleTo($member));
    }

    public function test_an_invitation_cannot_be_accepted_by_another_account(): void
    {
        $team = $this->company(TeamProfile::PUBLIC);
        $invited = User::factory()->create(['email' => 'invited@example.org']);
        $invitation = $team->teamInvitations()->create(['email' => 'invited@example.org', 'role' => 'member']);
        $stranger = User::factory()->create();

        $url = URL::signedRoute('team-invitations.accept', ['invitation' => $invitation]);
        $this->actingAs($stranger)->post(URL::signedRoute('team-invitations.join', ['invitation' => $invitation]))->assertRedirect();

        $this->assertFalse($invited->fresh()->belongsToTeam($team));
        $this->assertFalse($stranger->fresh()->belongsToTeam($team));
    }

    public function test_an_invitation_is_not_accepted_for_an_unconfirmed_address(): void
    {
        $team = $this->company(TeamProfile::PUBLIC);
        $squatter = User::factory()->unverified()->create(['email' => 'invited@example.org']);
        $invitation = $team->teamInvitations()->create(['email' => 'invited@example.org', 'role' => 'member']);

        $url = URL::signedRoute('team-invitations.accept', ['invitation' => $invitation]);
        $this->actingAs($squatter)->post(URL::signedRoute('team-invitations.join', ['invitation' => $invitation]))->assertRedirect();

        $this->assertFalse($squatter->fresh()->belongsToTeam($team));
    }

    public function test_the_right_confirmed_account_still_accepts(): void
    {
        $team = $this->company(TeamProfile::PUBLIC);
        $invited = User::factory()->create(['email' => 'invited@example.org']);
        $invitation = $team->teamInvitations()->create(['email' => 'invited@example.org', 'role' => 'member']);

        $url = URL::signedRoute('team-invitations.accept', ['invitation' => $invitation]);
        $this->actingAs($invited)->get($url)->assertOk();
        $this->assertFalse($invited->fresh()->belongsToTeam($team), 'opening the link must not join');
        $this->actingAs($invited)->post(URL::signedRoute('team-invitations.join', ['invitation' => $invitation]))->assertRedirect();

        $this->assertTrue($invited->fresh()->belongsToTeam($team));
    }
}
