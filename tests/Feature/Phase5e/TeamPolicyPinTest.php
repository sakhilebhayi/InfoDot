<?php

namespace Tests\Feature\Phase5e;

use App\Models\BookingProvider;
use App\Models\Team;
use App\Models\User;
use App\Policies\TeamPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Refactoring Phase 5e: pins TeamPolicy as it decides today: the exact true and false answer of every ability for a company's owner,
 * administrator, manager, member, legacy editor and an outsider, for the owner of a personal workspace, and every branch of
 * manageProviderSchedule.
 */
class TeamPolicyPinTest extends TestCase
{
    use RefreshDatabase;

    /** Abilities that take only the user and the team. */
    private const ABILITIES = [
        'view', 'update', 'updateProfile', 'manageBookings', 'addTeamMember', 'updateTeamMember', 'removeTeamMember', 'delete',
        'transferOwnership', 'viewLicence', 'changeLicence', 'managePlatforms', 'cancelPlatforms',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function makeCompany(): Team
    {
        $owner = User::factory()->create();

        return Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
    }

    private function joinAs(Team $team, string $role): User
    {
        $person = User::factory()->create();
        $team->users()->attach($person, ['role' => $role]);

        return $person->fresh();
    }

    /** @return array<string, bool> */
    private function answersFor(User $user, Team $team): array
    {
        $policy = new TeamPolicy;
        $answers = ['viewAny' => (bool) $policy->viewAny($user), 'create' => (bool) $policy->create($user)];

        foreach (self::ABILITIES as $ability) {
            $answers[$ability] = (bool) $policy->{$ability}($user, $team->fresh());
        }

        return $answers;
    }

    /** @param  list<string>  $allowed */
    private function only(array $allowed): array
    {
        $all = ['viewAny' => true, 'create' => true];
        foreach (self::ABILITIES as $ability) {
            $all[$ability] = in_array($ability, $allowed, true);
        }

        return $all;
    }

    private function makeProvider(Team $team, User $user, bool $active = true): BookingProvider
    {
        $provider = new BookingProvider;
        $provider->forceFill(['team_id' => $team->id, 'user_id' => $user->id, 'public_name' => 'Chair one', 'active' => $active])->save();

        return $provider->fresh();
    }

    public function test_the_gate_resolves_team_policy_for_teams(): void
    {
        $this->assertInstanceOf(TeamPolicy::class, Gate::getPolicyFor(Team::class));

        $team = $this->makeCompany();
        $this->assertTrue(Gate::forUser($team->owner)->allows('delete', $team));
        $this->assertFalse(Gate::forUser(User::factory()->create())->allows('view', $team));
    }

    public function test_company_owner_may_do_everything(): void
    {
        $team = $this->makeCompany();

        $this->assertSame($this->only(self::ABILITIES), $this->answersFor($team->owner, $team));
    }

    public function test_company_admin_matrix(): void
    {
        $team = $this->makeCompany();

        $this->assertSame($this->only([
            'view', 'updateProfile', 'manageBookings', 'addTeamMember', 'updateTeamMember', 'removeTeamMember', 'viewLicence', 'managePlatforms',
        ]), $this->answersFor($this->joinAs($team, 'admin'), $team));
    }

    public function test_company_manager_matrix(): void
    {
        $team = $this->makeCompany();

        $this->assertSame($this->only(['view', 'manageBookings', 'addTeamMember']), $this->answersFor($this->joinAs($team, 'manager'), $team));
    }

    public function test_company_member_matrix(): void
    {
        $team = $this->makeCompany();

        $this->assertSame($this->only(['view']), $this->answersFor($this->joinAs($team, 'member'), $team));
    }

    public function test_company_legacy_editor_is_treated_as_a_member(): void
    {
        $team = $this->makeCompany();

        $this->assertSame($this->only(['view']), $this->answersFor($this->joinAs($team, 'editor'), $team));
    }

    public function test_company_member_with_an_unknown_role_matrix(): void
    {
        $team = $this->makeCompany();

        $this->assertSame($this->only(['view']), $this->answersFor($this->joinAs($team, 'nonsense'), $team));
    }

    public function test_outsider_matrix(): void
    {
        $team = $this->makeCompany();

        $this->assertSame($this->only([]), $this->answersFor(User::factory()->create(), $team));
    }

    public function test_personal_workspace_owner_matrix(): void
    {
        $user = User::factory()->withPersonalTeam()->create();
        $team = $user->ownedTeams()->firstOrFail();
        $this->assertTrue((bool) $team->personal_team);

        $this->assertSame($this->only([
            'view', 'update', 'updateTeamMember', 'removeTeamMember', 'delete', 'viewLicence', 'changeLicence',
        ]), $this->answersFor($user, $team));
    }

    public function test_personal_workspace_outsider_matrix(): void
    {
        $team = User::factory()->withPersonalTeam()->create()->ownedTeams()->firstOrFail();

        $this->assertSame($this->only([]), $this->answersFor(User::factory()->create(), $team));
    }

    public function test_provider_schedule_for_the_people_who_manage_bookings(): void
    {
        $team = $this->makeCompany();
        $member = $this->joinAs($team, 'member');
        $provider = $this->makeProvider($team, $member);
        $policy = new TeamPolicy;

        $this->assertTrue($policy->manageProviderSchedule($team->owner, $team->fresh(), $provider));
        $this->assertTrue($policy->manageProviderSchedule($this->joinAs($team, 'admin'), $team->fresh(), $provider));
        $this->assertTrue($policy->manageProviderSchedule($this->joinAs($team, 'manager'), $team->fresh(), $provider));
        $this->assertFalse($policy->manageProviderSchedule($this->joinAs($team, 'member'), $team->fresh(), $provider));
        $this->assertFalse($policy->manageProviderSchedule($this->joinAs($team, 'editor'), $team->fresh(), $provider));
        $this->assertFalse($policy->manageProviderSchedule(User::factory()->create(), $team->fresh(), $provider));
    }

    public function test_provider_schedule_for_the_provider_themselves(): void
    {
        $team = $this->makeCompany();
        $member = $this->joinAs($team, 'member');
        $policy = new TeamPolicy;

        $this->assertTrue($policy->manageProviderSchedule($member, $team->fresh(), $this->makeProvider($team, $member)));

        $resting = $this->joinAs($team, 'member');
        $this->assertFalse($policy->manageProviderSchedule($resting, $team->fresh(), $this->makeProvider($team, $resting, false)));

        $stranger = User::factory()->create();
        $this->assertFalse($policy->manageProviderSchedule($stranger, $team->fresh(), $this->makeProvider($team, $stranger)));
    }

    public function test_provider_schedule_is_refused_for_another_team_and_a_personal_workspace(): void
    {
        $team = $this->makeCompany();
        $other = $this->makeCompany();
        $policy = new TeamPolicy;

        $foreign = $this->makeProvider($other, $other->owner);
        $this->assertFalse($policy->manageProviderSchedule($team->owner, $team->fresh(), $foreign));
        $this->assertFalse($policy->manageProviderSchedule($other->owner, $team->fresh(), $foreign));
        $this->assertTrue($policy->manageProviderSchedule($other->owner, $other->fresh(), $foreign));

        $user = User::factory()->withPersonalTeam()->create();
        $personal = $user->ownedTeams()->firstOrFail();
        $this->assertFalse($policy->manageProviderSchedule($user, $personal->fresh(), $this->makeProvider($personal, $user)));
    }
}
