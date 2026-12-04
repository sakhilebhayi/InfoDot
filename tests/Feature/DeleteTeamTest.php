<?php

namespace Tests\Feature;

use App\Livewire\Teams\DeleteTeamForm;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DeleteTeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_teams_can_be_deleted()
    {
        $this->actingAs($user = User::factory()->withPersonalTeam()->create());

        $user->ownedTeams()->save($team = Team::factory()->make([
            'personal_team' => false,
        ]));

        $team->users()->attach(
            $otherUser = User::factory()->create(), ['role' => 'test-role']
        );

        $component = Livewire::test(DeleteTeamForm::class, ['team' => $team->fresh()])
            ->set('password', 'password')
            ->call('deleteTeam');

        $this->assertNull($team->fresh());
        $this->assertCount(0, $otherUser->fresh()->teams);
    }

    public function test_personal_teams_cant_be_deleted()
    {
        $this->actingAs($user = User::factory()->withPersonalTeam()->create());

        $component = Livewire::test(DeleteTeamForm::class, ['team' => $user->currentTeam])
            ->set('password', 'password')
            ->call('deleteTeam')
            ->assertHasErrors(['team']);

        $this->assertNotNull($user->currentTeam->fresh());
    }

    public function test_a_company_is_not_deleted_without_the_owners_password(): void
    {
        $this->actingAs($user = User::factory()->withPersonalTeam()->create());
        $user->ownedTeams()->save($team = Team::factory()->make(['personal_team' => false]));

        Livewire::test(DeleteTeamForm::class, ['team' => $team->fresh()])
            ->set('password', 'not-the-password')
            ->call('deleteTeam')
            ->assertHasErrors(['password']);

        Livewire::test(DeleteTeamForm::class, ['team' => $team->fresh()])
            ->call('deleteTeam')
            ->assertHasErrors(['password']);

        $this->assertNotNull($team->fresh());
    }
}
