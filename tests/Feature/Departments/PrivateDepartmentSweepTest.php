<?php

namespace Tests\Feature\Departments;

use App\Models\ProcessRunStep;
use App\Models\User;
use App\Services\Departments\DepartmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * Business Operating System R1: every signed-in page is opened by people outside a private department, and none may show its work. The pages
 * come from the route list, so a page added later is covered without an edit here. The same sweep with the department open proves the
 * pages would have shown it.
 */
class PrivateDepartmentSweepTest extends TestCase
{
    use BuildsPrivateDepartment;
    use RefreshDatabase;

    /** Pages known to show the department's work to someone who may see it; the sweep must find it there. */
    private const SHOWS_IT = [
        'dashboard', 'business.activity', 'business.goals', 'business.goals.show', 'business.journey.progress', 'business.processes',
        'business.processes.show', 'business.processes.run', 'business.processes.version', 'business.processes.insights',
        'business.departments.show',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /** @return array<string, string> route name => address, for every signed-in page whose parts this business can fill */
    private function pages(): array
    {
        $fill = ['team' => $this->team, 'process' => $this->process, 'run' => $this->otherRun, 'goal' => $this->goal, 'number' => 1, 'key' => 'people', 'template' => $this->process->sourceTemplate];
        $pages = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            /** @var LaravelRoute $route */
            $middleware = implode(' ', array_filter($route->gatherMiddleware(), 'is_string'));

            if (! in_array('GET', $route->methods(), true) || $route->getName() === null || ! str_contains($middleware, 'auth')
                || str_starts_with($route->uri(), 'admin') || str_starts_with($route->uri(), 'moderation') || array_diff($route->parameterNames(), array_keys($fill)) !== []) {
                continue;
            }

            $pages[$route->getName()] = route($route->getName(), array_intersect_key($fill, array_flip($route->parameterNames())));
        }

        return $pages;
    }

    /** @return list<string> the pages where this person was shown the marked work */
    private function found(User $person, string $word = 'Zebra'): array
    {
        $found = [];

        foreach ($this->pages() as $name => $url) {
            $response = $this->actingAs($person->fresh())->get($url);
            $this->assertLessThan(500, $response->getStatusCode(), $name.' failed for this person');

            if (str_contains((string) ($response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : $response->getContent()), $word)) {
                $found[] = $name;
            }
        }

        return $found;
    }

    public function test_nobody_outside_a_private_department_is_shown_its_work_on_any_page(): void
    {
        $this->buildPrivateDepartment();
        $this->assertGreaterThan(60, count($this->pages()), 'The sweep must reach the pages.');

        $this->assertArrayHasKey('business.decisions', $this->pages());
        ProcessRunStep::where('run_id', $this->otherRun->id)->update(['needs_approval' => true, 'sign_off_asked_at' => now(), 'sign_off_asked_by' => $this->manager->id]);
        $this->process->draft->update(['submitted_at' => now(), 'drafted_by' => $this->manager->id]);
        $this->assertSame([], $this->found($this->manager), 'a manager outside the department');
        $this->assertSame([], $this->found($this->member), 'a member outside the department');
        $this->assertContains('business.decisions', $this->found($this->owner), 'the owner is asked to decide it');
    }

    public function test_someone_outside_with_a_step_is_shown_their_run_and_nothing_of_the_others(): void
    {
        $this->buildPrivateDepartment();

        $this->assertSame([], $this->found($this->helper, 'Zebra secret run'));
        $this->assertSame([], $this->found($this->helper, 'Zebra goal'));
        $this->actingAs($this->helper)->get(route('business.processes.run', [$this->team, $this->run]))->assertOk()->assertSee('Zebra helped run');
        $this->actingAs($this->helper)->get(route('business.processes.run', [$this->team, $this->otherRun]))->assertNotFound();
    }

    public function test_the_sweep_finds_the_work_when_the_department_is_open_and_for_people_inside_a_private_one(): void
    {
        $this->buildPrivateDepartment(private: false);
        $this->assertSame([], array_diff(self::SHOWS_IT, $this->found($this->manager)), 'an open department hides nothing from a manager');

        app(DepartmentService::class)->save($this->team, 'people', ['private' => true]);
        $inside = array_diff(self::SHOWS_IT, ['business.processes.insights']); // for managers and above only, in or out of the department
        $this->assertSame([], array_diff($inside, $this->found($this->insider)), 'someone in the department');
        $this->assertSame([], array_diff(self::SHOWS_IT, $this->found($this->admin)), 'an administrator');
    }
}
