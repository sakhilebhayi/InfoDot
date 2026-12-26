<?php

namespace Tests\Feature\Departments;

use App\Actions\Jetstream\RemoveTeamMember;
use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentService;
use App\Support\Departments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Business Operating System R9: one business at each of the five sizes, used through its own pages by the people in it: the owner, an administrator, a manager, a
 * member and a bookkeeper from outside who looks after the books of two businesses. InfoDot has no role for a bookkeeper, so theirs is a member
 * who is put in the Finance department and in nothing else.
 */
class WholeBusinessTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private Team $other;

    private User $owner;

    private User $admin;

    private User $manager;

    private User $member;

    private User $bookkeeper;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        DB::table('platform_features')->where('platform_key', 'infodot')->update(['state' => 'available']);
        [$this->team, $this->owner] = $this->company('Northwind Timber', 'Olive Owner');
        [$this->other, $this->stranger] = $this->company('Southgate Paint', 'Sam Stranger');
        foreach (['admin' => 'admin', 'manager' => 'manager', 'member' => 'member', 'bookkeeper' => 'member'] as $who => $role) {
            $this->{$who} = User::factory()->create(['name' => ucfirst($who).' Person', 'current_team_id' => $this->team->id]);
            $this->team->users()->attach($this->{$who}, ['role' => $role]);
        }
        $this->other->users()->attach($this->bookkeeper, ['role' => 'member']);
    }

    /** @return array{Team, User} */
    private function company(string $name, string $owner): array
    {
        $person = User::factory()->create(['name' => $owner]);
        $team = Team::factory()->create(['user_id' => $person->id, 'personal_team' => false, 'name' => $name]);
        $person->forceFill(['current_team_id' => $team->id])->save();

        return [$team, $person];
    }

    /** @return array<string, array{int, int, int}> employees, departments that stand on their own, departments run inside another */
    public static function sizes(): array
    {
        return [
            'one person' => [0, 5, 6],
            '1 to 10' => [6, 6, 6],
            '11 to 50' => [30, 7, 5],
            '51 to 250' => [120, 11, 0],
            'over 250' => [400, 13, 0],
        ];
    }

    /** As a new request would: nothing worked out for the last person is kept. */
    private function as(User $user): static
    {
        $this->app->forgetScopedInstances();
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }

        return $this->actingAs($user->fresh());
    }

    private function department(User $user, string $key, ?Team $team = null): TestResponse
    {
        return $this->as($user)->get(route('business.departments.show', [$team ?? $this->team, $key]));
    }

    /** The owner switches the departments on, puts the bookkeeper in Finance and keeps Finance private. */
    private function setUpDepartments(int $employees): void
    {
        $this->as($this->owner)->post(route('business.departments.start', $this->team), ['employees' => $employees])->assertRedirect()->assertSessionHasNoErrors();
        $this->as($this->owner)->post(route('business.departments.person', [$this->team, 'finance']), ['user_id' => $this->bookkeeper->id, 'head' => 1])->assertRedirect()->assertSessionHasNoErrors();
        app(DepartmentService::class)->save($this->team, 'finance', ['private' => true]);
    }

    #[DataProvider('sizes')]
    public function test_the_departments_fit_the_size_and_every_one_opens(int $employees, int $alone, int $inside): void
    {
        $this->setUpDepartments($employees);
        $departments = DB::table('business_departments')->where('team_id', $this->team->id)->where('enabled', true)->get();
        $this->assertSame([$alone, $inside], [$departments->whereNull('joined_to')->count(), $departments->whereNotNull('joined_to')->count()]);

        foreach ($departments as $d) {
            $this->department($this->owner, $d->key)->assertOk();
            $this->department($this->admin, $d->key)->assertOk();
            $this->department($this->manager, $d->key)->assertStatus($d->key === 'finance' ? 404 : 200);
            $this->department($this->member, $d->key)->assertStatus($d->key === 'finance' ? 404 : 200);
            $this->department($this->bookkeeper, $d->key)->assertOk();
            $this->department($this->stranger, $d->key)->assertNotFound();
        }

        foreach (array_diff(array_keys(Departments::all()), $departments->pluck('key')->all()) as $off) {
            $this->department($this->owner, $off)->assertNotFound();
        }
    }

    /** @return array<string, array{int}> */
    public static function employees(): array
    {
        return array_map(fn (array $size): array => [$size[0]], self::sizes());
    }

    #[DataProvider('employees')]
    public function test_a_piece_of_work_goes_from_the_draft_to_the_sign_off(int $employees): void
    {
        $this->setUpDepartments($employees);

        // The manager writes how it is done and asks for approval; the owner finds it in the list of decisions and approves it.
        $this->as($this->manager)->post(route('business.processes.store', $this->team), ['name' => 'Packing an order', 'steps' => [
            ['title' => 'Pick and pack it', 'approval' => '0'], ['title' => 'Check it before it goes', 'approval' => '1'],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $process = BusinessProcess::firstOrFail();
        $this->as($this->manager)->post(route('business.processes.draft.submit', [$this->team, $process]))->assertRedirect();
        $this->as($this->member)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertForbidden();
        $this->as($this->owner)->get(route('business.decisions', $this->team))->assertOk()->assertSee('Packing an order');
        $this->as($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();
        $this->as($this->owner)->post(route('business.departments.place', $this->team), ['process' => [$process->id => 'operations']])->assertRedirect()->assertSessionHasNoErrors();

        // The manager starts it for the member, who does their step and cannot do the owner's.
        $this->as($this->manager)->post(route('business.processes.runs.start', [$this->team, $process]), ['label' => 'Order 7', 'assignees' => [$this->member->id, null]])->assertRedirect()->assertSessionHasNoErrors();
        $run = ProcessRun::firstOrFail();
        [$pack, $check] = $run->steps()->get()->all();
        $this->as($this->member)->get(route('business.processes.mine', $this->team))->assertOk()->assertSee('Pick and pack it');
        $this->as($this->member)->post(route('business.processes.step.done', [$this->team, $run, $pack]))->assertRedirect();
        $this->as($this->member)->post(route('business.processes.step.done', [$this->team, $run, $check]))->assertForbidden();
        $this->as($this->member)->post(route('business.processes.step.sign-off', [$this->team, $run, $check]))->assertForbidden();
        $this->as($this->manager)->post(route('business.processes.step.sign-off', [$this->team, $run, $check]))->assertRedirect();
        $this->as($this->owner)->get(route('business.decisions', $this->team))->assertSee('Check it before it goes');
        $this->as($this->owner)->post(route('business.processes.step.done', [$this->team, $run, $check]))->assertRedirect();

        $this->assertSame(ProcessRun::DONE, $run->fresh()->status);
        $this->department($this->owner, 'operations')->assertSee('Packing an order');
    }

    #[DataProvider('employees')]
    public function test_the_bookkeeper_works_in_the_books_of_two_businesses_and_sees_only_that(int $employees): void
    {
        $this->setUpDepartments($employees);
        app(DepartmentService::class)->save($this->team, 'executive', ['private' => true]);
        $books = $this->placed($this->team, $this->owner, 'Zebra month end', 'finance');
        $plans = $this->placed($this->team, $this->owner, 'Giraffe sale of the business', 'executive');
        $elsewhere = $this->placed($this->other, $this->stranger, 'Okapi month end', 'finance');

        $this->department($this->bookkeeper, 'finance')->assertOk()->assertSee('Zebra month end')->assertDontSee('Okapi');
        $this->department($this->bookkeeper, 'executive')->assertNotFound();
        $this->as($this->bookkeeper)->get(route('business.processes', $this->team))->assertOk()->assertSee('Zebra month end')->assertDontSee('Giraffe')->assertDontSee('Okapi');
        $this->as($this->bookkeeper)->get(route('business.processes.show', [$this->team, $plans]))->assertNotFound();
        $this->as($this->bookkeeper)->get(route('business.processes', $this->other))->assertOk()->assertSee('Okapi month end')->assertDontSee('Zebra');

        // Being in Finance lets them see it. It lets them start, change or approve nothing.
        $this->as($this->bookkeeper)->post(route('business.processes.runs.start', [$this->team, $books]))->assertForbidden();
        $this->as($this->bookkeeper)->post(route('business.departments.person', [$this->team, 'finance']), ['user_id' => $this->member->id])->assertNotFound();

        // The manager is not in Finance: the books are not there for them, by page or by address.
        $this->as($this->manager)->get(route('business.processes', $this->team))->assertOk()->assertDontSee('Zebra');
        $this->as($this->manager)->get(route('business.processes.show', [$this->team, $books]))->assertNotFound();
        $this->as($this->stranger)->get(route('business.processes.show', [$this->team, $books]))->assertNotFound();

        // When the work ends, so does the sight of it.
        $this->as($this->owner);
        app(RemoveTeamMember::class)->remove($this->owner->fresh(), $this->team->fresh(), $this->bookkeeper->fresh());
        $this->department($this->bookkeeper, 'finance')->assertNotFound();
        $this->as($this->bookkeeper)->get(route('business.processes', $this->other))->assertOk()->assertSee('Okapi month end');
        $this->assertNotNull($elsewhere->fresh());
    }

    public function test_the_largest_business_costs_no_more_to_open_than_the_smallest_and_a_little(): void
    {
        $cost = function (int $employees): array {
            DB::table('business_departments')->where('team_id', $this->team->id)->delete();
            $this->setUpDepartments($employees);
            $pages = [];
            foreach (['dashboard' => [], 'business.departments' => [$this->team], 'business.decisions' => [$this->team]] as $name => $with) {
                $this->as($this->owner)->get(route($name, $with))->assertOk();
                $this->as($this->owner);
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->get(route($name, $with))->assertOk();
                DB::disableQueryLog();
                $pages[$name] = count(DB::getQueryLog());
            }

            return $pages;
        };
        $small = $cost(0);

        foreach ($cost(400) as $page => $queries) {
            $this->assertLessThanOrEqual($small[$page] + 2, $queries, $page);
        }
    }

    private function placed(Team $team, User $owner, string $name, string $department): BusinessProcess
    {
        $this->as($owner)->post(route('business.processes.store', $team), ['name' => $name, 'steps' => [['title' => 'Do it', 'approval' => '0']]])->assertRedirect()->assertSessionHasNoErrors();
        $process = BusinessProcess::where('team_id', $team->id)->latest('id')->firstOrFail();
        $this->as($owner)->post(route('business.processes.draft.approve', [$team, $process]))->assertRedirect();
        $process->refresh()->forceFill(['department' => $department])->save();

        return $process;
    }
}
