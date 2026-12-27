<?php

namespace Tests\Feature\Departments;

use App\Models\BusinessDepartment;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentService;
use App\Services\Processes\ProcessService;
use App\Support\Departments;
use App\Support\DepartmentSizes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Business Operating System R1: the pages where an owner or administrator sets up the departments. What everyone reads is in DepartmentPageTest. */
class DepartmentPagesTest extends TestCase
{
    use BuildsPrivateDepartment;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPrivateDepartment();
    }

    private function at(string $name, mixed ...$more): string
    {
        return route('business.departments'.$name, [$this->team, ...$more]);
    }

    private function row(string $key): ?BusinessDepartment
    {
        return BusinessDepartment::where('team_id', $this->team->id)->where('key', $key)->first();
    }

    public function test_only_the_owner_and_administrators_set_departments_up(): void
    {
        foreach ([$this->owner, $this->admin] as $who) {
            $this->actingAs($who)->get($this->at(''))->assertOk()->assertSee('People and HR')->assertSee($this->at('.settings', 'people'));
            $this->get($this->at('.settings', 'people'))->assertOk()->assertSee($this->insider->name)->assertSee('Zebra hearing');
        }

        foreach ([$this->manager, $this->member, $this->insider, User::factory()->create()] as $who) {
            $this->actingAs($who)->get($this->at('.settings', 'people'))->assertNotFound();
            $this->post($this->at('.enable', 'finance'))->assertNotFound();
            $this->post($this->at('.update', 'people'), ['name' => 'People'])->assertNotFound();
            $this->post($this->at('.disable', 'people'))->assertNotFound();
            $this->post($this->at('.person', 'people'), ['user_id' => $who->id])->assertNotFound();
            $this->delete($this->at('.person.remove', 'people', $this->insider->id))->assertNotFound();
            $this->post($this->at('.place'), ['process' => [$this->process->id => '']])->assertNotFound();
        }
        $this->assertTrue($this->row('people')->private);
        $this->assertSame('people', $this->process->fresh()->department);
    }

    public function test_the_pages_are_closed_while_departments_are_switched_off(): void
    {
        DB::table('platform_features')->where('key', 'departments')->update(['state' => 'development']);
        $this->actingAs($this->owner)->get($this->at(''))->assertNotFound();
        $this->get(route('business.processes', $this->team))->assertOk()->assertDontSee($this->at(''));
    }

    public function test_the_processes_area_links_to_departments_once_there_is_something_to_open(): void
    {
        $this->actingAs($this->owner)->get(route('business.processes', $this->team))->assertSee($this->at(''));
        $this->actingAs($this->member)->get(route('business.processes', $this->team))->assertSee($this->at(''));

        BusinessDepartment::where('team_id', $this->team->id)->firstOrFail()->update(['enabled' => false]);
        $this->actingAs($this->owner)->get(route('business.processes', $this->team))->assertSee($this->at(''));
        $this->actingAs($this->member)->get(route('business.processes', $this->team))->assertDontSee($this->at(''));
    }

    public function test_a_department_is_switched_on_named_made_private_and_switched_off(): void
    {
        $this->actingAs($this->owner)->post($this->at('.enable', 'finance'))->assertRedirect($this->at('.settings', 'finance'));
        $this->post($this->at('.update', 'finance'), ['name' => 'Money desk', 'private' => '1'])->assertRedirect();
        $this->get($this->at('.settings', 'finance'))->assertSee('Money desk')->assertSee('Private');
        $this->assertTrue($this->row('finance')->private);

        $this->post($this->at('.disable', 'finance'))->assertRedirect($this->at(''));
        $this->get($this->at(''))->assertSee('Its work is still private.');
        $this->get($this->at('.show', 'finance'))->assertNotFound();
        $this->post($this->at('.enable', 'nonsense'))->assertNotFound();
    }

    public function test_a_department_inside_another_can_be_switched_off_and_its_holder_cannot(): void
    {
        $this->actingAs($this->owner)->post($this->at('.enable', 'administration'));
        $this->post($this->at('.update', 'people'), ['private' => '1', 'joined_to' => 'administration'])->assertSessionHasNoErrors();
        $this->get($this->at('.settings', 'administration'))->assertSee('is run inside', false)->assertDontSee('Switch off this department');
        $this->post($this->at('.disable', 'administration'))->assertSessionHasErrors('department');

        $this->post($this->at('.disable', 'people'))->assertSessionHasNoErrors();
        $this->assertNull($this->row('people')->joined_to);
        $this->assertTrue($this->row('people')->private);
    }

    public function test_people_are_added_made_head_and_taken_out(): void
    {
        $this->actingAs($this->admin)->post($this->at('.person', 'people'), ['user_id' => $this->manager->id, 'head' => '1'])->assertRedirect();
        $this->assertSame([$this->manager->id], $this->row('people')->people()->where('is_head', true)->pluck('user_id')->all());
        $this->post($this->at('.person', 'people'), ['user_id' => $this->manager->id, 'head' => '0'])->assertRedirect();
        $this->assertSame(0, $this->row('people')->people()->where('is_head', true)->count());

        $this->delete($this->at('.person.remove', 'people', $this->manager->id))->assertRedirect();
        $this->assertSame([$this->insider->id], $this->row('people')->people()->pluck('user_id')->all());
        $this->post($this->at('.person', 'people'), ['user_id' => User::factory()->create()->id])->assertNotFound();
        $this->post($this->at('.person', 'people'), [])->assertSessionHasErrors('user_id');
    }

    public function test_work_is_placed_only_in_a_department_that_is_on_and_only_the_businesss_own(): void
    {
        $own = app(ProcessService::class)->create($this->team, $this->owner, ['name' => 'Our own way', 'steps' => [['title' => 'Start', 'approval' => false]]]);
        $other = Team::factory()->create(['user_id' => User::factory()->create()->id, 'personal_team' => false]);
        $theirs = app(ProcessService::class)->create($other, $other->owner, ['name' => 'Theirs', 'steps' => [['title' => 'Start', 'approval' => false]]]);

        $this->actingAs($this->owner)->get($this->at(''))->assertSee('Not placed yet')->assertSee('Our own way')->assertDontSee('Theirs');
        $this->post($this->at('.place'), ['process' => [$own->id => 'finance']])->assertSessionHasErrors('process.'.$own->id);
        $this->post($this->at('.place'), ['process' => [$own->id => 'people', $theirs->id => 'people'], 'goal' => [$this->goal->id => '']])->assertSessionHasNoErrors();

        $this->assertSame('people', $own->fresh()->department);
        $this->assertNull($theirs->fresh()->department);
        $this->assertNull($this->goal->fresh()->department);
    }

    public function test_one_business_cannot_change_anothers_departments(): void
    {
        $other = Team::factory()->create(['user_id' => User::factory()->create()->id, 'personal_team' => false]);
        app(DepartmentService::class)->save($other, 'people', ['private' => true]);

        $this->actingAs($this->owner)->post(route('business.departments.update', [$other, 'people']), ['name' => 'Mine'])->assertNotFound();
        $this->assertTrue(BusinessDepartment::where('team_id', $other->id)->firstOrFail()->private);
    }

    public function test_a_size_suggests_departments_that_can_all_be_switched_on(): void
    {
        $shown = [];

        foreach ([0, 1, 10, 11, 50, 51, 250, 251] as $employees) {
            $suggested = DepartmentSizes::suggest($employees);
            $alone = array_filter($suggested, fn (array $as) => $as['joined_to'] === null);
            $shown[$employees] = count($alone);
            $this->assertSame([], array_diff(array_keys($suggested), array_keys(Departments::all())));
            $this->assertSame([], array_diff(array_filter(array_column($suggested, 'joined_to')), array_keys($alone)), 'joined only to one that stands on its own');

            $team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
            $this->assertTrue(app(DepartmentService::class)->start($team, $employees));
            $this->assertSame(count($suggested), BusinessDepartment::where('team_id', $team->id)->where('enabled', true)->where('private', false)->count());
        }
        $this->assertSame([0 => 5, 1 => 6, 10 => 6, 11 => 7, 50 => 7, 51 => 11, 250 => 11, 251 => 13], $shown);
        $this->assertArrayNotHasKey('people', DepartmentSizes::suggest(0));
    }

    public function test_a_new_business_is_asked_its_size_and_switches_the_suggestion_on_once(): void
    {
        $team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->actingAs($this->owner)->get(route('business.departments', $team))->assertOk()->assertSee('How many people does the business employ?')->assertDontSee('Switch these on');
        $this->get(route('business.departments', [$team, 'employees' => 'lots']))->assertOk()->assertDontSee('Switch these on');
        $this->get(route('business.departments', [$team, 'employees' => 0]))->assertSee('for someone working alone')->assertSee('My work')->assertSee('Switch these on');
        $this->assertSame(0, BusinessDepartment::where('team_id', $team->id)->count(), 'looking changes nothing');

        $this->post(route('business.departments.start', $team), ['employees' => 0])->assertRedirect(route('business.departments', $team));
        $this->assertSame('My work', BusinessDepartment::where('team_id', $team->id)->where('key', 'operations')->firstOrFail()->label());
        $this->post(route('business.departments.start', $team), ['employees' => 300])->assertRedirect();
        $this->assertNull(BusinessDepartment::where('team_id', $team->id)->where('key', 'people')->first(), 'a business with departments is never overwritten');

        $this->actingAs($this->manager)->post($this->at('.start'), ['employees' => 5])->assertNotFound();
    }
}
