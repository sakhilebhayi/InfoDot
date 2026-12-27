<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Jetstream\Http\Livewire\TeamMemberManager;
use Livewire\Livewire;
use Tests\TestCase;

class RemoveTeamMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_members_can_be_removed_from_teams()
    {
        $this->actingAs($user = User::factory()->withPersonalTeam()->create());

        $user->currentTeam->users()->attach(
            $otherUser = User::factory()->create(), ['role' => 'admin']
        );

        $component = Livewire::test(TeamMemberManager::class, ['team' => $user->currentTeam])
            ->set('teamMemberIdBeingRemoved', $otherUser->id)
            ->call('removeTeamMember');

        $this->assertCount(0, $user->currentTeam->fresh()->users);
    }

    public function test_only_owner_and_admins_can_remove_team_members()
    {
        $user = User::factory()->withPersonalTeam()->create();

        $user->currentTeam->users()->attach(
            $otherUser = User::factory()->create(), ['role' => 'member']
        );

        $this->actingAs($otherUser);

        $component = Livewire::test(TeamMemberManager::class, ['team' => $user->currentTeam])
            ->set('teamMemberIdBeingRemoved', $user->id)
            ->call('removeTeamMember')
            ->assertStatus(403);
    }

    public function test_a_member_can_be_removed_from_a_business_whose_owner_account_is_gone(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;
        $team->users()->attach($admin = User::factory()->create(), ['role' => 'admin']);
        $team->users()->attach($member = User::factory()->create(), ['role' => 'member']);
        User::whereKey($owner->id)->toBase()->delete();

        Livewire::actingAs($admin)->test(TeamMemberManager::class, ['team' => $team->fresh()])
            ->set('teamMemberIdBeingRemoved', $member->id)
            ->call('removeTeamMember')
            ->assertHasNoErrors();

        $this->assertSame([$admin->id], $team->fresh()->users->pluck('id')->all());
    }
}
