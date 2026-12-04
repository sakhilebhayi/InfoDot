<?php

namespace Tests\Feature;

use App\Actions\Jetstream\AddTeamMember;
use App\Actions\Jetstream\RemoveTeamMember;
use App\Actions\Jetstream\UpdateTeamMemberRole;
use App\Models\Team;
use App\Models\TeamLicence;
use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Owner decision 2026-12-04: only the owner makes, demotes or removes administrators. */
class AdminOwnerOnlyTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    private User $admin;

    private User $otherAdmin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        TeamLicence::create(['team_id' => $this->team->id, 'purchased_seats' => 6, 'payment_status' => 'active']);
        foreach (['admin' => 'admin', 'otherAdmin' => 'admin', 'member' => 'member'] as $property => $role) {
            $this->{$property} = User::factory()->create();
            $this->team->users()->attach($this->{$property}, ['role' => $role]);
        }
    }

    public function test_an_administrator_cannot_remove_another_administrator_but_the_owner_can(): void
    {
        try {
            app(RemoveTeamMember::class)->remove($this->admin, $this->team, $this->otherAdmin);
            $this->fail('An administrator removed another administrator.');
        } catch (AuthorizationException) {
        }
        $this->assertTrue($this->otherAdmin->fresh()->belongsToTeam($this->team));

        app(RemoveTeamMember::class)->remove($this->owner, $this->team, $this->otherAdmin);
        $this->assertFalse($this->otherAdmin->fresh()->belongsToTeam($this->team));
    }

    public function test_an_administrator_can_still_remove_a_member_and_anyone_can_leave(): void
    {
        app(RemoveTeamMember::class)->remove($this->admin, $this->team, $this->member);
        $this->assertFalse($this->member->fresh()->belongsToTeam($this->team));

        app(RemoveTeamMember::class)->remove($this->otherAdmin, $this->team, $this->otherAdmin);
        $this->assertFalse($this->otherAdmin->fresh()->belongsToTeam($this->team));
    }

    public function test_an_administrator_cannot_demote_an_administrator_or_make_one(): void
    {
        $this->expectException(AuthorizationException::class);
        app(UpdateTeamMemberRole::class)->update($this->admin, $this->team, $this->otherAdmin->id, 'member');
    }

    public function test_an_administrator_cannot_promote_a_member_to_administrator(): void
    {
        try {
            app(UpdateTeamMemberRole::class)->update($this->admin, $this->team, $this->member->id, 'admin');
            $this->fail('An administrator made another administrator.');
        } catch (ValidationException) {
        }
        $this->assertSame('member', $this->member->fresh()->teamRole($this->team)->key ?? 'member');

        app(UpdateTeamMemberRole::class)->update($this->admin, $this->team, $this->member->id, 'manager');
        $this->assertTrue($this->member->fresh()->hasTeamRole($this->team->fresh(), 'manager'));
    }

    public function test_the_owner_can_make_and_demote_administrators(): void
    {
        app(UpdateTeamMemberRole::class)->update($this->owner, $this->team, $this->member->id, 'admin');
        $this->assertTrue($this->member->fresh()->hasTeamRole($this->team->fresh(), 'admin'));

        app(UpdateTeamMemberRole::class)->update($this->owner, $this->team, $this->otherAdmin->id, 'member');
        $this->assertFalse($this->otherAdmin->fresh()->hasTeamRole($this->team->fresh(), 'admin'));
    }

    public function test_an_administrator_cannot_add_someone_as_an_administrator(): void
    {
        $newcomer = User::factory()->create();

        $this->expectException(ValidationException::class);
        app(AddTeamMember::class)->add($this->admin, $this->team, $newcomer->email, 'admin');
    }

    public function test_the_rules_in_one_place(): void
    {
        $this->assertSame(TeamRoles::ASSIGNABLE, TeamRoles::assignableBy($this->owner, $this->team));
        $this->assertSame(['manager', 'member'], TeamRoles::assignableBy($this->admin, $this->team));
        $this->assertFalse(TeamRoles::canChange($this->admin, $this->team, $this->owner));
    }
}
