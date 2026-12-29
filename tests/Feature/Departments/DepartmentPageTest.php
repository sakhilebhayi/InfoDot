<?php

namespace Tests\Feature\Departments;

use App\Models\BusinessGoal;
use App\Models\ProcessRunStep;
use App\Models\User;
use App\Services\Departments\DepartmentPage;
use App\Services\Departments\DepartmentService;
use App\Services\Processes\ProcessService;
use App\Support\Departments;
use App\Support\Processes\Rhythm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Business Operating System R2: the list everyone reads and one department at work. */
class DepartmentPageTest extends TestCase
{
    use BuildsPrivateDepartment;
    use RefreshDatabase;

    private function open(string $key = 'people'): string
    {
        return route('business.departments.show', [$this->team, $key]);
    }

    /** @return array<string, mixed> what the page is given for this person */
    private function page(User $who, string $key = 'people'): array
    {
        return app(DepartmentPage::class)->for($this->team, $who, $this->department->newQuery()->where('team_id', $this->team->id)->where('key', $key)->firstOrFail());
    }

    public function test_a_private_department_opens_only_for_its_people_the_owner_and_administrators(): void
    {
        $this->buildPrivateDepartment();

        foreach ([$this->owner, $this->admin, $this->insider] as $who) {
            $this->actingAs($who)->get($this->open())->assertOk()->assertSee('Zebra hearing')->assertSee('Zebra helped run')->assertSee('Zebra secret run')
                ->assertSee('Zebra goal')->assertSee('Zebra first step')->assertSee($this->insider->name)->assertSee('Review due');
        }
        foreach ([$this->manager, $this->member, $this->helper, User::factory()->create()] as $who) {
            $this->actingAs($who)->get($this->open())->assertNotFound();
        }
    }

    public function test_an_open_department_is_read_by_everyone_in_the_business_and_changed_by_few(): void
    {
        $this->buildPrivateDepartment(private: false);

        foreach ([$this->manager, $this->member] as $who) {
            $this->actingAs($who)->get($this->open())->assertOk()->assertSee('Zebra hearing')->assertDontSee(route('business.departments.settings', [$this->team, 'people']));
        }
        $this->actingAs($this->owner)->get($this->open())->assertSee(route('business.departments.settings', [$this->team, 'people']));
        $this->actingAs(User::factory()->create())->get($this->open())->assertNotFound();
        $this->actingAs($this->member)->get($this->open('finance'))->assertNotFound();
    }

    public function test_nothing_opens_while_departments_are_switched_off(): void
    {
        $this->buildPrivateDepartment(private: false);
        DB::table('platform_features')->where('key', 'departments')->update(['state' => 'development']);
        $this->actingAs($this->owner)->get($this->open())->assertNotFound();
        $this->actingAs($this->member)->get(route('business.departments', $this->team))->assertNotFound();
    }

    public function test_the_list_names_a_private_department_and_tells_an_outsider_nothing_more(): void
    {
        $this->buildPrivateDepartment();
        $departments = app(DepartmentService::class);
        $departments->addPerson($departments->save($this->team, 'finance'), $this->member, head: true);
        $list = route('business.departments', $this->team);

        $this->actingAs($this->member)->get($list)->assertOk()->assertSee('People and HR')->assertSee('Private')->assertSee('You work here')
            ->assertSee($this->open('finance'))->assertDontSee($this->open())->assertDontSee($this->insider->name)->assertDontSee('Switch on');
        $this->actingAs($this->insider)->get($list)->assertSee($this->open())->assertSee($this->insider->name);
        $this->actingAs(User::factory()->create())->get($list)->assertNotFound();
    }

    public function test_a_draft_is_shown_only_to_its_writer_and_the_people_who_approve(): void
    {
        $this->buildPrivateDepartment(private: false);
        $draft = app(ProcessService::class)->create($this->team, $this->manager, ['name' => 'Quagga draft', 'steps' => [['title' => 'Start', 'approval' => false]]]);
        app(DepartmentService::class)->placeProcess($draft, $this->owner, 'people');

        foreach ([$this->owner, $this->manager] as $who) {
            $this->actingAs($who)->get($this->open())->assertOk()->assertSee('Quagga draft');
        }
        foreach ([$this->member, $this->insider] as $who) {
            $this->actingAs($who)->get($this->open())->assertOk()->assertDontSee('Quagga draft');
        }
    }

    public function test_a_department_shows_the_work_of_the_ones_run_inside_it_except_a_private_one(): void
    {
        $this->buildPrivateDepartment();
        $departments = app(DepartmentService::class);
        $departments->save($this->team, 'administration');
        $departments->save($this->team, 'people', ['joined_to' => 'administration']);

        $this->actingAs($this->insider)->get($this->open('administration'))->assertOk()->assertSee('Zebra hearing')->assertSee('Zebra goal');
        $this->actingAs($this->member)->get($this->open('administration'))->assertOk()->assertSee('People and HR')->assertDontSee('Zebra')->assertDontSee($this->open());

        // A department run inside a private one is closed with it, although it is not private itself.
        $departments->save($this->team, 'people', ['joined_to' => null]);
        $departments->save($this->team, 'administration', ['joined_to' => 'people']);
        $this->actingAs($this->member)->get($this->open('administration'))->assertNotFound();
        $this->actingAs($this->insider)->get($this->open('administration'))->assertOk();
    }

    public function test_someone_given_a_step_from_a_private_department_inside_sees_that_step_and_no_other(): void
    {
        $this->buildPrivateDepartment();
        app(DepartmentService::class)->save($this->team, 'administration');
        app(DepartmentService::class)->save($this->team, 'people', ['joined_to' => 'administration']);

        $this->actingAs($this->helper)->get($this->open('administration'))->assertOk()->assertSee('Zebra helped run')->assertDontSee('Zebra secret run')->assertDontSee('Zebra goal');
        $this->assertSame([$this->helper->id], $this->page($this->helper, 'administration')['steps']->pluck('assignee_id')->unique()->all());
    }

    public function test_what_needs_attention_is_late_due_today_held_up_or_waiting_for_a_decision(): void
    {
        $this->buildPrivateDepartment();
        ProcessRunStep::query()->update(['due_on' => Rhythm::today()->addWeek()]);
        $steps = ProcessRunStep::orderBy('id')->get();
        $this->assertSame(0, $this->page($this->owner)['stepsTotal']);

        $steps[0]->update(['due_on' => Rhythm::today()->subDay()]);
        $steps[1]->update(['due_on' => Rhythm::today()]);
        $steps[2]->update(['hold' => ProcessRunStep::BLOCKED]);
        $steps[3]->update(['sign_off_asked_at' => now()]);
        $this->assertSame(4, $this->page($this->owner)['stepsTotal']);
        $this->actingAs($this->owner)->get($this->open())->assertSee('Overdue since')->assertSee('Due today')->assertSee('Blocked')->assertSee('Waiting for sign-off');

        $steps[0]->update(['done_at' => now()]);
        $this->assertSame(3, $this->page($this->owner)['stepsTotal']);
    }

    public function test_the_library_offers_what_the_department_does_not_have_to_people_who_write_processes(): void
    {
        $this->buildPrivateDepartment(private: false);
        $ready = $this->page($this->manager)['ready']->pluck('slug');

        $this->assertNotContains('handling-a-disciplinary-matter-fairly', $ready);
        $this->assertSame(array_values(array_diff(Departments::all()['people']['processes'], ['handling-a-disciplinary-matter-fairly'])), $ready->all());
        $this->assertCount(0, $this->page($this->member)['ready']);
    }

    public function test_a_closed_goal_and_another_departments_goal_are_left_out(): void
    {
        $this->buildPrivateDepartment();
        $this->assertSame([$this->goal->id], $this->page($this->owner)['goals']->pluck('id')->all());
        $this->goal->update(['status' => BusinessGoal::CLOSED]);
        $this->assertCount(0, $this->page($this->owner)['goals']);
    }

    public function test_the_page_does_not_ask_the_database_more_as_the_work_grows(): void
    {
        $this->buildPrivateDepartment();
        $queries = function (): int {
            $this->actingAs($this->insider->fresh())->get($this->open())->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->insider->fresh())->get($this->open())->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $few = $queries();
        $service = app(ProcessService::class);

        foreach (range(1, 4) as $n) {
            $service->startRun($this->process->fresh(), $this->owner, 'More '.$n, [$this->helper->id])->steps()->update(['due_on' => today()->subDay()]);
            $process = $service->create($this->team, $this->owner, ['name' => 'Extra '.$n, 'steps' => [['title' => 'Start', 'approval' => false]]]);
            $service->approve($process->draft, $this->owner);
            app(DepartmentService::class)->placeProcess($process->fresh(), $this->owner, 'people');
        }

        $this->assertLessThanOrEqual($few + 1, $queries());
    }

    public function test_every_department_names_platforms_that_exist(): void
    {
        foreach (Departments::all() as $key => $department) {
            $this->assertNotEmpty($department['platforms'], $key);
            foreach ($department['platforms'] as $platform) {
                $this->assertNotNull(config('ecosystem.platforms.'.$platform), $key.' names '.$platform);
            }
        }
    }
}
