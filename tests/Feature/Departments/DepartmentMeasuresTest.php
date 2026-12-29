<?php

namespace Tests\Feature\Departments;

use App\Models\BusinessDepartment;
use App\Models\BusinessGoal;
use App\Models\BusinessProcess;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentMeasures;
use App\Services\Departments\DepartmentPage;
use App\Services\Departments\DepartmentService;
use App\Services\Platforms\CompanyCatalogue;
use App\Services\Workspace\PlatformActivityFeed;
use App\Support\Departments;
use App\Support\Processes\Rhythm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Business Operating System R4: what a department's page measures, and for whom. */
class DepartmentMeasuresTest extends TestCase
{
    use BuildsPrivateDepartment;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $hosts = ['ecosystem.trusted_domains' => ['example.test']];
        foreach (['assets', 'hr', 'finance'] as $platform) {
            $hosts['ecosystem.platforms.'.$platform.'.url'] = 'https://'.$platform.'.example.test';
            $hosts['ecosystem.platforms.'.$platform.'.active'] = true;
        }
        config($hosts);
    }

    /** @return array<string, array<string, mixed>> the measures by name, as this person is shown them */
    private function measures(User $who, string $key = 'people'): array
    {
        request()->attributes->remove(CompanyCatalogue::class);
        $department = BusinessDepartment::where('team_id', $this->team->id)->where('key', $key)->firstOrFail();

        return collect(app(DepartmentPage::class)->for($this->team, $who, $department)['measures'])->keyBy('name')->all();
    }

    private function holds(string $platform, string $mode = 'everyone'): void
    {
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => $platform, 'status' => 'active', 'source' => 'free', 'access_mode' => $mode]);
    }

    /** @param  list<array<string, mixed>>  $figures */
    private function reports(string $platform, array $figures, ?Team $team = null): void
    {
        app(PlatformActivityFeed::class)->receive($platform, $team ?? $this->team, [], [], true, $figures);
    }

    /** One step in a run of the department's process, due and done on these days (days from today). */
    private function step(ProcessRun $run, int $due, ?int $done, ?string $outcome = null): void
    {
        ProcessRunStep::create(['run_id' => $run->id, 'position' => 50 + ProcessRunStep::count(), 'title' => 'Extra', 'due_on' => Rhythm::today()->addDays($due)->toDateString(),
            'done_at' => $done === null ? null : Rhythm::today()->addDays($done)->setTime(23, 30), 'outcome' => $outcome]);
    }

    public function test_steps_done_on_time_counts_only_steps_that_were_due_in_the_period(): void
    {
        $this->buildPrivateDepartment(private: false);
        ProcessRunStep::query()->delete();
        $this->assertSame('No step was due', $this->measures($this->owner)['Steps done on time']['missing']);

        $this->step($this->run, -5, -5);
        $this->step($this->run, -6, -4);
        $this->assertNull($this->measures($this->owner)['Steps done on time']['now']);
        $this->assertSame('Not enough data', $this->measures($this->owner)['Steps done on time']['missing']);

        $this->step($this->run, -90, -91);
        $this->step($this->run, -7, null);
        // Not counted: due today, due later, did not apply, and older than the period before.
        $this->step($this->run, 0, null);
        $this->step($this->run, 3, -1);
        $this->step($this->run, -8, -20, ProcessRunStep::NOT_APPLICABLE);
        $this->step($this->run, -181, null);
        $measure = $this->measures($this->owner)['Steps done on time'];
        $this->assertSame('2 of 4', $measure['now']);
        $this->assertSame('Not compared', $measure['before']);

        foreach ([-91, -120, -180] as $due) {
            $this->step($this->run, $due, $due);
        }
        $this->assertSame('3 of 3 in the 90 days before', $this->measures($this->owner)['Steps done on time']['before']);

        $this->run->update(['status' => ProcessRun::CANCELLED]);
        $this->assertNull($this->measures($this->owner)['Steps done on time']['now']);
    }

    public function test_a_private_department_run_inside_this_one_is_not_in_the_count_of_someone_outside_it(): void
    {
        $this->buildPrivateDepartment();
        $departments = app(DepartmentService::class);
        $departments->save($this->team, 'administration');
        $departments->save($this->team, 'people', ['joined_to' => 'administration']);
        foreach ([-2, -3, -4] as $day) {
            $this->step($this->otherRun, $day, $day);
        }

        foreach ([$this->owner, $this->admin, $this->insider] as $who) {
            $seen = $this->measures($who, 'administration');
            $this->assertStringStartsWith('3 of ', (string) $seen['Steps done on time']['now']);
            $this->assertSame('0 of 1', $seen['Processes reviewed on time']['now']);
            $this->assertStringEndsWith(' of 1', (string) $seen['Goals keeping pace']['now']);
        }
        foreach ([$this->manager, $this->member] as $who) {
            $seen = $this->measures($who, 'administration');
            $this->assertSame('No step was due', $seen['Steps done on time']['missing']);
            $this->assertNull($seen['Steps done on time']['now']);
            $this->assertNull($seen['Processes reviewed on time']['now']);
            $this->assertNull($seen['Goals keeping pace']['now']);
        }
    }

    public function test_processes_and_goals_are_counted_as_they_stand(): void
    {
        $this->buildPrivateDepartment(private: false);
        $this->assertSame('0 of 1', $this->measures($this->owner)['Processes reviewed on time']['now']);
        $this->process->update(['next_review_on' => Rhythm::today()->addDay()]);
        $this->assertSame('1 of 1', $this->measures($this->owner)['Processes reviewed on time']['now']);
        $this->process->update(['next_review_on' => null]);
        $this->assertSame('None has a review date', $this->measures($this->owner)['Processes reviewed on time']['missing']);

        // From 9 to 1 with 5 entered: half of the way. Behind once more than half of the time has gone.
        $this->goal->forceFill(['created_at' => today()->subDays(40), 'due_on' => today()->addDays(60)->toDateString()])->save();
        $this->assertSame('1 of 1', $this->measures($this->owner)['Goals keeping pace']['now']);
        $this->goal->forceFill(['created_at' => today()->subDays(60), 'due_on' => today()->addDays(40)->toDateString()])->save();
        $this->assertSame('0 of 1', $this->measures($this->owner)['Goals keeping pace']['now']);
        $this->goal->entries()->delete();
        $seen = $this->measures($this->owner)['Goals keeping pace'];
        $this->assertSame([null, 'No figure yet'], [$seen['now'], $seen['missing']]);
        $this->assertStringContainsString('1 has no figure yet.', $seen['about']);

        DB::table('platform_features')->where('key', 'goals')->orWhere('key', 'journey_goals')->update(['state' => 'development']);
        $this->assertArrayNotHasKey('Goals keeping pace', $this->measures($this->owner));
    }

    public function test_a_platform_figure_goes_only_to_those_the_platform_reported_it_for(): void
    {
        $this->buildPrivateDepartment(private: false);
        $this->holds('hr');
        $this->assertSame('No report yet', $this->measures($this->owner)['Certificates to renew']['missing']);
        $this->assertArrayNotHasKey('Certificates to renew', $this->measures($this->insider));

        $this->travelTo(Carbon::parse('2027-03-01 09:00'));
        $this->reports('hr', [['label' => 'Certificates to renew', 'count' => 7, 'tone' => 'attention', 'url' => 'https://hr.example.test/employees', 'audience' => 'approvers']]);
        $this->travelTo(Carbon::parse('2027-03-08 09:00'));
        $this->reports('hr', [['label' => 'Certificates to renew', 'count' => 4, 'tone' => 'attention', 'url' => 'https://hr.example.test/employees', 'audience' => 'approvers']]);

        foreach ([$this->owner, $this->admin] as $who) {
            $seen = $this->measures($who)['Certificates to renew'];
            $this->assertSame(['4', '7 last week', false], [$seen['now'], $seen['before'], $seen['quiet']]);
            $this->assertStringContainsString('employees', (string) $seen['url']);
            // Dot.HR sent no leave figure in that report, so none is shown.
            $this->assertArrayNotHasKey('Leave requests waiting', $this->measures($who));
        }
        // The insider heads the department and still does not see what Dot.HR keeps for owners and administrators.
        foreach ([$this->insider, $this->manager, $this->member] as $who) {
            $this->assertArrayNotHasKey('Certificates to renew', $this->measures($who));
        }

        $this->travelTo(Carbon::parse('2027-03-10 09:00'));
        $this->assertTrue($this->measures($this->owner)['Certificates to renew']['quiet']);
        $this->actingAs($this->owner)->get(route('business.departments.show', [$this->team, 'people']))->assertOk()
            ->assertSee('Certificates to renew')->assertSee('Last reported 2 days ago')->assertSee('Across the whole business, from Dot.HR.');
        $this->actingAs($this->member)->get(route('business.departments.show', [$this->team, 'people']))->assertOk()->assertSee('How it is doing')->assertDontSee('Certificates to renew');
    }

    public function test_a_figure_everyone_may_read_still_needs_the_platform_and_never_crosses_businesses(): void
    {
        $this->buildPrivateDepartment(private: false);
        app(DepartmentService::class)->save($this->team, 'operations');
        // A platform a business may limit to selected people (Dot.Tasks is core, so everyone in the business has it).
        $this->holds('assets', PlatformEntitlement::SELECTED);
        $figure = fn (int $n) => [['label' => 'Work orders overdue', 'count' => $n, 'tone' => 'attention', 'url' => 'https://assets.example.test/maintenance']];
        $this->reports('assets', $figure(5));
        $other = Team::factory()->create(['user_id' => User::factory()->create()->id, 'personal_team' => false]);
        PlatformEntitlement::create(['team_id' => $other->id, 'platform_key' => 'assets', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        $this->reports('assets', $figure(88), $other);

        $this->assertArrayNotHasKey('Work orders overdue', $this->measures($this->member, 'operations'));

        PlatformEntitlement::where('team_id', $this->team->id)->update(['access_mode' => 'everyone']);
        $this->assertSame('5', $this->measures($this->member, 'operations')['Work orders overdue']['now']);

        // The business gives the platform up: its last figure goes with it.
        PlatformEntitlement::where('team_id', $this->team->id)->delete();
        $this->assertArrayNotHasKey('Work orders overdue', $this->measures($this->owner, 'operations'));
    }

    public function test_every_department_has_measures_and_each_figure_names_a_platform(): void
    {
        $catalogue = DepartmentMeasures::catalogue();
        $this->assertSame(array_keys(Departments::all()), array_keys($catalogue));

        foreach ($catalogue as $key => $department) {
            $this->assertCount(2, $department['figures'], $key);
            $this->assertGreaterThanOrEqual(2, count($department['suggested']), $key);
            foreach (array_keys($department['figures']) as $figure) {
                $this->assertMatchesRegularExpression('/^[a-z]+\|.{1,60}$/', $figure);
                $this->assertNotNull(config('ecosystem.platforms.'.explode('|', $figure)[0]), $figure);
            }
            foreach ($department['suggested'] as $slug => $s) {
                $this->assertMatchesRegularExpression('/^[a-z-]+$/', $slug);
                $this->assertContains($s['direction'], ['up', 'down']);
                $this->assertLessThanOrEqual(40, mb_strlen($s['unit']), $slug);
                $this->assertDoesNotMatchRegularExpression('/[–—]| - |\bfree\b|\bteams?\b/iu', $s['title'].' '.$s['unit'].' '.$s['how'], $slug);
            }
        }
    }

    public function test_a_measure_worth_having_is_set_as_a_goal_in_its_department(): void
    {
        $this->buildPrivateDepartment(private: false);
        app(DepartmentService::class)->save($this->team, 'finance');
        $page = route('business.departments.show', [$this->team, 'finance']);
        $create = route('business.goals.create', [$this->team, 'department' => 'finance', 'measure' => 'debtor-days']);

        // A department with nothing to count says so in one line and still offers what to measure.
        $this->actingAs($this->owner)->get($page)->assertOk()->assertSee('Nothing to measure yet.')->assertDontSee('No step was due')->assertSee('Get paid in fewer days')->assertSee($create);
        $this->actingAs($this->manager)->get($page)->assertOk()->assertDontSee('Get paid in fewer days');
        $this->actingAs($this->owner)->get($create)->assertOk()->assertSee('value="Get paid in fewer days"', false)->assertSee('What customers owe divided by credit sales')
            ->assertSee('For this goal a lower figure is better.')->assertSee('<option value="finance" selected', false);

        $goal = ['title' => 'Get paid in fewer days', 'starter' => '', 'unit' => 'days', 'start_value' => 45, 'target_value' => 30, 'due_on' => today()->addMonths(3)->toDateString()];
        $this->actingAs($this->owner)->post(route('business.goals.store', $this->team), $goal + ['department' => 'finance'])->assertSessionHasNoErrors();
        $this->assertSame('finance', BusinessGoal::where('title', $goal['title'])->sole()->department);
        // A goal set today has no figure, so it is not counted as behind.
        $this->assertNull($this->measures($this->owner, 'finance')['Goals keeping pace']['now']);

        // A department that is off, or is not one, is refused; anything unknown in the address is left out.
        foreach (['sales', 'nonsense'] as $key) {
            $this->actingAs($this->owner)->post(route('business.goals.store', $this->team), ['title' => 'Another'] + $goal + ['department' => $key])->assertSessionHasErrors('department');
        }
        $this->actingAs($this->owner)->get(route('business.goals.create', [$this->team, 'department' => 'sales', 'measure' => 'quotes-won']))->assertOk()->assertDontSee('Win more of the quotes');
        $this->actingAs($this->owner)->get(route('business.goals.create', $this->team).'?department[]=finance&measure[]=x')->assertOk();
    }

    public function test_with_departments_switched_off_the_goal_form_is_as_before(): void
    {
        $this->buildPrivateDepartment(private: false);
        DB::table('platform_features')->where('key', 'departments')->update(['state' => 'development']);
        $this->actingAs($this->owner)->get(route('business.goals.create', [$this->team, 'department' => 'people', 'measure' => 'people-leaving']))->assertOk()
            ->assertDontSee('g-department')->assertDontSee('Keep more of the people we hire');
        $this->actingAs($this->owner)->post(route('business.goals.store', $this->team), ['title' => 'Plain goal', 'unit' => 'days', 'start_value' => 3, 'target_value' => 1,
            'due_on' => today()->addMonth()->toDateString(), 'department' => 'people'])->assertSessionHasErrors('department');
        $this->assertSame(1, BusinessProcess::where('team_id', $this->team->id)->count());
    }
}
