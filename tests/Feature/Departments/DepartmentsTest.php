<?php

namespace Tests\Feature\Departments;

use App\Actions\Jetstream\RemoveTeamMember;
use App\Models\BusinessDepartment;
use App\Models\BusinessDepartmentPerson;
use App\Models\BusinessProcess;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Brains\BrainContext;
use App\Services\Brains\BrainsKnowledge;
use App\Services\Connect\TokenIssuer;
use App\Services\Departments\DepartmentAccess;
use App\Services\Departments\DepartmentService;
use App\Services\Journey\BusinessGoals;
use App\Services\Journey\JourneyDesk;
use App\Services\Knowledge\InAppNotices;
use App\Services\Platforms\PlatformAccess;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessDocuments;
use App\Services\Processes\ProcessService;
use App\Support\Departments;
use App\Support\IndustryPacks;
use App\Support\Processes\CreativeIndustries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Business Operating System R1: the list of departments, the rules for changing them, and privacy wherever work is read without a page. */
class DepartmentsTest extends TestCase
{
    use BuildsPrivateDepartment;
    use RefreshDatabase;

    private function service(): DepartmentService
    {
        return app(DepartmentService::class);
    }

    private function access(): DepartmentAccess
    {
        return app(DepartmentAccess::class);
    }

    public function test_every_general_library_process_has_exactly_one_department(): void
    {
        $this->buildPrivateDepartment();
        $listed = collect(Departments::all())->pluck('processes')->flatten()->concat(collect(IndustryPacks::all())->flatMap(fn (array $pack) => array_keys($pack['processes'])));
        $general = ProcessTemplate::where('function', '!=', CreativeIndustries::AREA)->pluck('slug');

        $this->assertCount(13, Departments::all());
        $this->assertSame([], $listed->duplicates()->values()->all());
        $this->assertSame([], $general->diff($listed)->values()->all(), 'processes with no department');
        $this->assertSame([], $listed->diff($general)->values()->all(), 'listed processes that do not exist');
    }

    public function test_a_process_from_the_library_is_placed_and_one_of_the_businesss_own_waits_to_be(): void
    {
        $this->buildPrivateDepartment();
        $this->assertSame('people', $this->process->department);

        $own = app(ProcessService::class)->create($this->team, $this->owner, ['name' => 'Our own way', 'steps' => [['title' => 'Start', 'approval' => false]]]);
        $this->assertNull($own->fresh()->department);

        $this->service()->placeProcess($own, $this->owner, 'operations');
        $this->assertSame('operations', $own->fresh()->department);
        $this->assertTrue($own->events()->where('action', 'department_changed')->exists());
    }

    public function test_the_migration_places_what_was_copied_from_the_library_before(): void
    {
        $this->buildPrivateDepartment();
        BusinessProcess::query()->update(['department' => null]);
        $own = app(ProcessService::class)->create($this->team, $this->owner, ['name' => 'Our own way', 'steps' => [['title' => 'Start', 'approval' => false]]]);
        $migration = require database_path('migrations/2027_01_02_100000_create_business_departments_tables.php');
        $migration->down();
        $migration->up();

        $this->assertSame('people', $this->process->fresh()->department);
        $this->assertNull($own->fresh()->department);
        $this->assertSame('development', DB::table('platform_features')->where('key', 'departments')->value('state'));
    }

    public function test_a_manager_outside_cannot_act_on_private_work_by_its_address(): void
    {
        $this->buildPrivateDepartment();
        $this->actingAs($this->manager);
        $step = $this->otherRun->steps()->firstOrFail();
        $address = fn (string $name, array $more = []) => route($name, [$this->team, ...$more]);

        $this->post($address('business.processes.runs.start', [$this->process]))->assertForbidden();
        $this->post($address('business.processes.draft.start', [$this->process]))->assertForbidden();
        $this->post($address('business.processes.draft.save', [$this->process]), ['name' => 'Mine now'])->assertForbidden();
        $this->post($address('business.processes.run.cancel', [$this->otherRun]))->assertForbidden();
        $this->post($address('business.processes.step.done', [$this->otherRun, $step]))->assertForbidden();
        $this->post($address('business.processes.step.assign', [$this->otherRun, $step]), ['assignee_id' => $this->manager->id])->assertForbidden();
        $this->post($address('business.processes.step.hold', [$this->otherRun, $step]), ['hold' => 'blocked', 'reason' => 'Because'])->assertForbidden();
        $this->post($address('business.processes.step.not-applicable', [$this->otherRun, $step]), ['reason' => 'Because'])->assertForbidden();
        $this->post($address('business.goals.record', [$this->goal]), ['value' => 3, 'recorded_on' => today()->toDateString()])->assertNotFound();
        $this->assertNull($step->fresh()->done_at);
    }

    public function test_being_in_a_department_shows_the_work_and_grants_nothing_else(): void
    {
        $this->buildPrivateDepartment();
        $access = app(ProcessAccess::class);

        $this->assertTrue($access->canView($this->insider, $this->process));
        $this->assertFalse($access->canStartRun($this->insider, $this->process));
        $this->assertFalse($access->approves($this->insider, $this->team));

        $this->service()->addPerson($this->department, $this->manager);
        $this->assertTrue(app(ProcessAccess::class)->canStartRun($this->manager, $this->process->fresh()), 'a manager in the department keeps a manager\'s rights');
    }

    public function test_someone_given_a_step_works_it_and_loses_sight_of_it_when_the_run_ends(): void
    {
        $this->buildPrivateDepartment();
        $step = $this->run->steps()->where('assignee_id', $this->helper->id)->firstOrFail();

        $this->actingAs($this->helper)->post(route('business.processes.step.done', [$this->team, $this->run, $step]))->assertRedirect();
        $this->assertNotNull($step->fresh()->done_at);

        app(ProcessService::class)->cancelRun($this->run->fresh(), $this->owner);
        $this->get(route('business.processes.run', [$this->team, $this->run]))->assertNotFound();
        $this->get(route('business.processes.show', [$this->team, $this->process]))->assertNotFound();
    }

    public function test_the_process_owner_and_the_goal_owner_always_see_their_own(): void
    {
        $this->buildPrivateDepartment();
        $this->process->update(['owner_id' => $this->manager->id]);
        $this->goal->update(['owner_id' => $this->member->id]);

        $this->assertTrue($this->access()->seesAll($this->manager, $this->process->fresh()));
        $this->assertTrue($this->access()->seesGoal($this->member, $this->goal->fresh()));
        $this->assertFalse($this->access()->seesGoal($this->manager, $this->goal->fresh()));
    }

    public function test_turning_the_feature_off_never_opens_a_private_department(): void
    {
        $this->buildPrivateDepartment();
        DB::table('platform_features')->where('key', 'departments')->update(['state' => 'development']);

        $this->actingAs($this->manager)->get(route('business.processes.show', [$this->team, $this->process]))->assertNotFound();
    }

    public function test_switching_a_private_department_off_keeps_it_private(): void
    {
        $this->buildPrivateDepartment();
        $this->service()->save($this->team, 'people', ['enabled' => false]);

        $this->assertSame(['people'], $this->access()->hidden($this->manager, $this->team));
    }

    public function test_a_department_run_inside_another_needs_both_to_allow_it(): void
    {
        $this->buildPrivateDepartment();
        $service = $this->service();
        $admin = $service->save($this->team, 'administration');
        $service->save($this->team, 'people', ['joined_to' => 'administration']);
        $service->addPerson($admin, $this->member);

        $this->assertSame(['people'], $this->access()->hidden($this->member, $this->team), 'joining an open department does not open a private one');
        $this->assertSame([], $this->access()->hidden($this->insider, $this->team));

        $service->save($this->team, 'administration', ['private' => true]);
        $service->save($this->team, 'people', ['private' => false]);
        $this->assertEqualsCanonicalizing(['administration', 'people'], $this->access()->hidden($this->insider, $this->team), 'joining a private department makes the work private');
        $this->assertSame([], $this->access()->hidden($this->member, $this->team));
        $this->assertTrue($this->access()->isPrivate($this->team, 'people'));
    }

    public function test_departments_join_one_level_deep_and_never_a_missing_or_closed_one(): void
    {
        $this->buildPrivateDepartment();
        $service = $this->service();
        $service->save($this->team, 'administration');
        $service->save($this->team, 'it', ['joined_to' => 'administration']);
        $refused = function (string $key, array $changes): void {
            try {
                $this->service()->save($this->team, $key, $changes);
                $this->fail($key.' should have been refused: '.json_encode($changes));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        };

        $refused('people', ['joined_to' => 'people']);
        $refused('people', ['joined_to' => 'it']);
        $refused('people', ['joined_to' => 'legal']);
        $refused('administration', ['joined_to' => 'people']);
        $refused('administration', ['enabled' => false]);
        $service->save($this->team, 'legal', ['enabled' => false]);
        $refused('people', ['joined_to' => 'legal']);
    }

    public function test_a_department_has_one_head_people_may_be_in_several_and_outsiders_in_none(): void
    {
        $this->buildPrivateDepartment();
        $service = $this->service();
        $service->addPerson($this->department, $this->manager, head: true);
        $this->assertSame([$this->manager->id], $this->department->people()->where('is_head', true)->pluck('user_id')->all());
        $this->assertSame(2, $this->department->people()->count());

        $service->addPerson($service->save($this->team, 'legal'), $this->manager);
        $this->assertSame(2, BusinessDepartmentPerson::where('user_id', $this->manager->id)->count());

        $this->expectException(ValidationException::class);
        $service->addPerson($this->department, User::factory()->create());
    }

    public function test_someone_who_leaves_and_returns_is_not_back_in_a_private_department(): void
    {
        $this->buildPrivateDepartment();
        $elsewhere = Team::factory()->create(['user_id' => $this->insider->id, 'personal_team' => false]);
        $this->service()->addPerson($this->service()->save($elsewhere, 'people'), $this->insider);

        $this->actingAs($this->owner);
        app(RemoveTeamMember::class)->remove($this->owner, $this->team, $this->insider);
        $this->team->users()->attach($this->insider, ['role' => 'member']);

        $this->assertSame(['people'], $this->access()->hidden($this->insider->fresh(), $this->team->fresh()));
        $this->assertSame(1, BusinessDepartmentPerson::where('user_id', $this->insider->id)->count(), 'their place in another business stays');
    }

    public function test_one_businesss_departments_never_touch_another(): void
    {
        $this->buildPrivateDepartment();
        $other = Team::factory()->create(['user_id' => User::factory()->create()->id, 'personal_team' => false]);
        $other->users()->attach($this->manager, ['role' => 'manager']);

        $this->assertSame([], $this->access()->hidden($this->manager, $other));
        $this->service()->save($other, 'people', ['private' => false]);
        $this->assertTrue(BusinessDepartment::where('team_id', $this->team->id)->where('key', 'people')->firstOrFail()->private);
    }

    public function test_the_journey_desk_leaves_out_a_process_the_reader_may_not_see(): void
    {
        $this->buildPrivateDepartment();
        $slugs = fn (User $u) => collect(app(JourneyDesk::class)->levelItems($this->team, $u))->flatMap(fn ($l) => $l['items'])->map(fn ($i) => $i['template']->slug);

        $this->assertFalse($slugs($this->manager)->contains('handling-a-disciplinary-matter-fairly'));
        $this->assertTrue($slugs($this->insider)->contains('handling-a-disciplinary-matter-fairly'));

        $this->actingAs($this->manager)->post(route('business.journey.start', [$this->team, $this->process->sourceTemplate]))->assertSessionHasErrors('process');
        $this->assertSame(1, BusinessProcess::where('source_template_id', $this->process->source_template_id)->count());
    }

    public function test_a_goal_leaves_out_facts_about_a_process_the_reader_may_not_see(): void
    {
        $this->buildPrivateDepartment();
        $this->service()->placeGoal($this->goal, null);

        $this->assertSame([], app(BusinessGoals::class)->facts($this->goal->fresh(), $this->manager));
        $this->assertCount(1, app(BusinessGoals::class)->facts($this->goal->fresh(), $this->insider));
    }

    public function test_the_assistant_is_told_only_what_the_person_may_see(): void
    {
        $this->buildPrivateDepartment();
        $said = fn (User $u) => json_encode(app(BrainContext::class)->for($this->team->fresh(), $u));
        $title = (string) $this->process->sourceTemplate->title;

        $this->assertStringNotContainsString('Zebra goal', $said($this->manager));
        $this->assertStringNotContainsString($title, $said($this->manager));
        $this->assertStringContainsString('Zebra goal', $said($this->insider));
        $this->assertStringContainsString($title, $said($this->insider));
    }

    public function test_the_shared_assistant_index_drops_a_private_departments_procedures_and_takes_them_back_when_it_opens(): void
    {
        $this->buildPrivateDepartment(private: false);
        config(['connect.companions.brain.enabled' => true, 'connect.companions.brain.url' => 'https://brains.example.test', 'connect.companions.brain.pilot_companies' => [$this->team->uuid]]);
        Http::fake();
        $last = fn () => DB::table('brains_outbox')->where('ref', 'process:'.$this->process->uuid)->latest('id')->value('op');
        app(BrainsKnowledge::class)->process($this->process);
        $this->assertSame('upsert', $last());
        DB::table('brains_outbox')->update(['sent_at' => now()]);

        $this->service()->save($this->team, 'people', ['private' => true]);
        $this->assertSame('remove', $last());
        $this->service()->save($this->team, 'people', ['private' => false]);
        $this->assertSame('upsert', $last());

        $this->service()->save($this->team, 'legal', ['private' => true]);
        $this->service()->placeProcess($this->process->fresh(), $this->owner, 'legal');
        $this->assertSame('remove', $last(), 'moved into a private department');
    }

    public function test_a_private_departments_procedure_is_not_copied_to_the_shared_files(): void
    {
        $this->buildPrivateDepartment();
        $documents = \Mockery::mock(ProcessDocuments::class, [app(TokenIssuer::class), app(PlatformAccess::class), $this->access()])->makePartial();
        $documents->shouldReceive('isOnFor')->andReturn(true);
        $version = $this->process->currentVersion;

        $this->assertFalse($documents->queue($version, $this->owner));
        $this->service()->save($this->team, 'people', ['private' => false]);
        $this->assertTrue($documents->queue($version->fresh(), $this->owner));
    }

    public function test_an_old_notice_about_private_work_says_nothing_once_the_reader_may_not_see_it(): void
    {
        $this->buildPrivateDepartment(private: false);
        $notices = app(InAppNotices::class);
        $notices->record(UserNotice::PROCESS_APPROVED, $this->manager, 'process', $this->process->id, 'pa:1');
        $notice = UserNotice::where('user_id', $this->manager->id)->where('kind', UserNotice::PROCESS_APPROVED)->firstOrFail();
        $this->actingAs($this->manager);
        $this->assertStringContainsString('Zebra', $notices->describe($notice)['text']);

        $this->service()->save($this->team, 'people', ['private' => true]);
        $this->assertStringNotContainsString('Zebra', app(InAppNotices::class)->describe($notice->fresh())['text']);
    }
}
