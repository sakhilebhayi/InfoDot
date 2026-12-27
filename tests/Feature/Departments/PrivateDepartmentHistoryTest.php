<?php

namespace Tests\Feature\Departments;

use App\Models\BusinessMilestone;
use App\Models\ProcessRun;
use App\Services\Journey\BusinessGoals;
use App\Services\Processes\ProcessService;
use App\Services\Results\Results;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Guided onboarding G5: what a private department did, reached and said about its results is told only to those who see the department. */
class PrivateDepartmentHistoryTest extends TestCase
{
    use BuildsPrivateDepartment;
    use RefreshDatabase;

    public function test_history_and_milestones_keep_a_private_department_private(): void
    {
        $this->buildPrivateDepartment();
        foreach ($this->otherRun->steps as $step) {
            app(ProcessService::class)->tick($step, $this->owner, null);
        }
        $this->assertSame(ProcessRun::DONE, $this->otherRun->fresh()->status);
        app(Results::class)->sayRun($this->otherRun->fresh(), $this->owner, 'worked', null, null);
        app(BusinessGoals::class)->close($this->goal->fresh(), $this->owner, true, null);
        $this->assertSame(['goal', 'process', 'result'], BusinessMilestone::whereIn('kind', ['goal', 'process', 'result'])->orderBy('kind')->pluck('kind')->all());

        foreach (['business.activity', 'business.journey.progress'] as $page) {
            $this->actingAs($this->insider)->get(route($page, $this->team))->assertOk()->assertSee('Zebra');
            $this->actingAs($this->manager)->get(route($page, $this->team))->assertOk()->assertDontSee('Zebra');
            $this->actingAs($this->member)->get(route($page, $this->team))->assertOk()->assertDontSee('Zebra');
        }
        $this->actingAs($this->manager)->post(route('business.processes.run.worked', [$this->team, $this->otherRun]), ['result' => 'failed'])->assertForbidden();
    }
}
