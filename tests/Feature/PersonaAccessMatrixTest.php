<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TeamLicence;
use App\Models\TeamProfile;
use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Audit brief section 12: the seven kinds of visitor against one company's private pages, over real HTTP requests. The rule being pinned is the
 * one that matters most: possessing a login never opens another company's pages, and a lower role never reaches what needs a higher one.
 */
class PersonaAccessMatrixTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    /** @var array<string, ?User> */
    private array $who = [];

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->withPersonalTeam()->create();
        $this->team = Team::forceCreate(['user_id' => $owner->id, 'name' => 'Karoo Boreholes', 'personal_team' => false]);
        $this->team->profileOrNew()->forceFill(['visibility' => TeamProfile::PRIVATE, 'description' => 'We drill boreholes.'])->save();
        TeamLicence::create(['team_id' => $this->team->id, 'purchased_seats' => 5, 'payment_status' => 'active']);

        $this->who = ['owner' => $owner, 'administrator' => null, 'employee' => null, 'restricted' => null, 'stranger' => User::factory()->withPersonalTeam()->create(), 'guest' => null];
        foreach (['administrator' => 'admin', 'employee' => 'manager', 'restricted' => 'member'] as $label => $role) {
            $this->who[$label] = User::factory()->withPersonalTeam()->create();
            $this->team->users()->attach($this->who[$label], ['role' => $role]);
        }
    }

    private function as(string $label): static
    {
        $this->app['auth']->forgetGuards();

        return $this->who[$label] === null ? $this : $this->actingAs($this->who[$label]);
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function managementPages(): array
    {
        // [path, who may open it]. Booking and licence pages sit behind feature switches that are off in tests, so they are covered by their own tests.
        return [
            'company page editor' => ['/business/{uuid}/edit', ['owner', 'administrator']],
            'insights' => ['/business/{uuid}/insights', ['owner', 'administrator']],
            'verification' => ['/business/{uuid}/verification', ['owner', 'administrator']],
            'standing' => ['/business/{uuid}/standing', ['owner', 'administrator']],
            // The inbox is for the people in the company (a plain member sees what is assigned to them); nobody outside it.
            'inbox' => ['/business/{uuid}/inbox', ['owner', 'administrator', 'employee', 'restricted']],
        ];
    }

    /** @dataProvider managementPages */
    #[DataProvider('managementPages')]
    public function test_each_kind_of_visitor_reaches_only_the_pages_their_role_allows(string $path, array $allowed): void
    {
        $url = str_replace(['{uuid}', '{id}'], [$this->team->uuid, (string) $this->team->id], $path);

        foreach (array_keys($this->who) as $label) {
            $response = $this->as($label)->get($url);
            $status = $response->getStatusCode();

            if (in_array($label, $allowed, true)) {
                $this->assertContains($status, [200], "$label should open $path (got $status)");
            } else {
                $this->assertNotContains($status, [200], "$label must not open $path (got $status)");
                $this->assertTrue(in_array($status, [302, 403, 404], true), "$label got $status on $path");
            }
        }
    }

    public function test_a_private_company_page_is_hidden_from_everyone_but_its_people(): void
    {
        foreach (['owner', 'administrator', 'employee', 'restricted'] as $label) {
            $this->as($label)->get('/business/'.$this->team->uuid)->assertOk();
        }
        foreach (['stranger', 'guest'] as $label) {
            $this->as($label)->get('/business/'.$this->team->uuid)->assertNotFound();
        }
    }

    public function test_changing_a_role_or_removing_someone_needs_the_owner_or_an_administrator(): void
    {
        foreach (['employee', 'restricted', 'stranger', 'guest'] as $label) {
            $this->as($label);
            $this->assertFalse($this->who[$label]?->can('updateTeamMember', $this->team) ?? false, "$label must not manage people");
            $this->assertFalse($this->who[$label]?->can('removeTeamMember', $this->team) ?? false, "$label must not remove people");
            $this->assertFalse($this->who[$label]?->can('delete', $this->team) ?? false, "$label must not delete the company");
        }

        $this->assertTrue($this->who['administrator']->can('updateTeamMember', $this->team));
        $this->assertFalse($this->who['administrator']->can('delete', $this->team), 'only the owner deletes the company');
        $this->assertTrue($this->who['owner']->can('delete', $this->team));
    }

    public function test_someone_asking_for_more_access_cannot_grant_it_to_themselves(): void
    {
        $self = $this->who['restricted'];
        $this->as('restricted');

        $this->assertSame([], TeamRoles::assignableBy($self, $this->team));
        $this->assertFalse(TeamRoles::canChange($self, $this->team, $self));
    }

    public function test_a_guest_is_sent_to_sign_in_not_shown_company_data(): void
    {
        foreach (['/business/{uuid}/edit', '/business/{uuid}/booking', '/business/{uuid}/inbox'] as $path) {
            $url = str_replace(['{uuid}', '{id}'], [$this->team->uuid, (string) $this->team->id], $path);
            $this->as('guest')->get($url)->assertRedirect();
        }
    }
}
