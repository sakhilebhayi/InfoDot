<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\NextSteps;
use App\Services\Processes\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Actionable workflows W5: an unfinished step can be waiting for information or blocked, with the reason. It stays unfinished, never counts
 * as done, shows on the run and the desk, and is cleared by taking it off hold or by finishing the step.
 */
class StepHoldTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private User $manager;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();

        foreach (['admin', 'manager', 'member'] as $role) {
            $this->{$role} = User::factory()->create(['current_team_id' => $this->team->id]);
            $this->team->users()->attach($this->{$role}, ['role' => $role]);
        }
    }

    private function openDesk(bool $open = true): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => $open ? 'available' : 'development']);
    }

    /** @return array{0: ProcessRun, 1: ProcessRunStep, 2: ProcessRunStep} a run with a member's step and an approval step */
    private function startedRun(): array
    {
        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), [
            'name' => 'Taking on a new client',
            'steps' => [
                ['title' => 'Send the welcome letter', 'role' => 'member', 'approval' => '0'],
                ['title' => 'Check the deposit arrived', 'role' => 'member', 'approval' => '1'],
            ],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();
        $run = app(ProcessService::class)->startRun($process->fresh(), $this->manager, null, [$this->member->id]);

        return [$run, $run->steps()->where('position', 1)->firstOrFail(), $run->steps()->where('position', 2)->firstOrFail()];
    }

    private function hold(User $by, ProcessRun $run, ProcessRunStep $step, string $hold, string $reason = 'The supplier has not sent the quote yet'): TestResponse
    {
        return $this->actingAs($by)->post(route('business.processes.step.hold', [$this->team, $run, $step]), ['hold' => $hold, 'reason' => $reason]);
    }

    public function test_holding_is_closed_until_the_journey_desk_is_open(): void
    {
        [$run, $first] = $this->startedRun();

        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertDontSee('Waiting or blocked?');
        $this->hold($this->member, $run, $first, ProcessRunStep::WAITING)->assertNotFound();
        $this->assertNull($first->fresh()->hold);
    }

    public function test_the_person_with_the_step_says_it_is_waiting_and_it_stays_unfinished(): void
    {
        $this->openDesk();
        [$run, $first] = $this->startedRun();

        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertSee('Waiting or blocked?');
        $this->hold($this->member, $run, $first, ProcessRunStep::WAITING)->assertRedirect()->assertSessionHas('status');

        $step = $first->fresh();
        $this->assertSame(ProcessRunStep::WAITING, $step->state());
        $this->assertTrue($step->isHeld());
        $this->assertFalse($step->isDone(), 'A hold never counts as done.');
        $this->assertSame($this->member->id, $step->held_by);
        $this->assertSame(ProcessRun::OPEN, $run->fresh()->status);
        $this->assertTrue(BusinessProcessEvent::where('action', 'step_waiting')->exists());

        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('Waiting for information')->assertSee('The supplier has not sent the quote yet')->assertSee('The information arrived');
    }

    public function test_a_hold_needs_a_known_kind_and_a_reason(): void
    {
        $this->openDesk();
        [$run, $first] = $this->startedRun();

        $this->hold($this->member, $run, $first, 'stuck')->assertSessionHasErrors('hold');
        $this->hold($this->member, $run, $first, ProcessRunStep::BLOCKED, '')->assertSessionHasErrors('reason');
        $this->hold($this->member, $run, $first, ProcessRunStep::BLOCKED, 'no')->assertSessionHasErrors('reason');
        $this->assertNull($first->fresh()->hold);
    }

    public function test_only_people_working_on_the_step_or_running_processes_may_hold_it(): void
    {
        $this->openDesk();
        [$run, $first, $second] = $this->startedRun();
        $outsider = User::factory()->create();
        $colleague = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($colleague, ['role' => 'member']);

        $this->hold($outsider, $run, $first, ProcessRunStep::BLOCKED)->assertForbidden();
        // The step is given to someone else, so another member may not speak for it.
        $this->hold($colleague, $run, $first, ProcessRunStep::BLOCKED)->assertForbidden();
        $this->hold($this->manager, $run, $first, ProcessRunStep::BLOCKED)->assertRedirect();
        $this->hold($this->admin, $run, $second, ProcessRunStep::WAITING)->assertRedirect();

        $this->assertSame(ProcessRunStep::BLOCKED, $first->fresh()->state());
        $this->assertSame(ProcessRunStep::WAITING, $second->fresh()->state());
    }

    public function test_taking_it_off_hold_puts_the_step_back(): void
    {
        $this->openDesk();
        [$run, $first] = $this->startedRun();
        $this->hold($this->member, $run, $first, ProcessRunStep::BLOCKED, 'The bank account is not open yet');

        $this->actingAs($this->member)->post(route('business.processes.step.release', [$this->team, $run, $first]))->assertRedirect();

        $step = $first->fresh();
        $this->assertSame(ProcessRunStep::OPEN, $step->state());
        $this->assertNull($step->hold_reason);
        $this->assertNull($step->held_by);
        $this->assertTrue(BusinessProcessEvent::where('action', 'step_released')->exists());
    }

    public function test_finishing_a_held_step_clears_the_hold_and_reopening_does_not_bring_it_back(): void
    {
        $this->openDesk();
        [$run, $first] = $this->startedRun();
        $this->hold($this->member, $run, $first, ProcessRunStep::WAITING);

        app(ProcessService::class)->tick($first, $this->member, null);
        $this->assertSame(ProcessRunStep::DONE, $first->fresh()->state());
        $this->assertNull($first->fresh()->hold);

        app(ProcessService::class)->reopen($first->fresh(), $this->member);
        $this->assertSame(ProcessRunStep::OPEN, $first->fresh()->state());

        $this->hold($this->manager, $run, $first, ProcessRunStep::BLOCKED);
        $this->actingAs($this->manager)->post(route('business.processes.step.not-applicable', [$this->team, $run, $first]), ['reason' => 'We only email'])->assertRedirect();
        $this->assertSame(ProcessRunStep::NOT_APPLICABLE, $first->fresh()->state());
        $this->assertNull($first->fresh()->hold, 'A step set aside is no longer held up.');
    }

    public function test_the_desk_shows_the_reason_and_puts_held_steps_after_the_ones_that_can_move(): void
    {
        $this->openDesk();
        [$run, $first, $second] = $this->startedRun();
        $second->update(['assignee_id' => $this->member->id]);
        $this->hold($this->member, $run, $first, ProcessRunStep::WAITING, 'The supplier has not sent the quote yet.');

        $mine = array_values(array_filter(app(NextSteps::class)->for($this->team, $this->member), fn ($i) => $i['kind'] === 'mine'));

        $this->assertSame(['Check the deposit arrived', 'Send the welcome letter'], array_column($mine, 'title'));
        $this->assertStringStartsWith('Waiting for information: The supplier has not sent the quote yet, in Taking on a new client', $mine[1]['why']);
    }

    public function test_a_blocked_step_is_put_to_the_owner_and_administrators_to_clear(): void
    {
        $this->openDesk();
        [$run, $first] = $this->startedRun();
        $this->hold($this->member, $run, $first, ProcessRunStep::BLOCKED, 'The bank account is not open yet.');

        $owners = app(NextSteps::class)->for($this->team, $this->owner);
        $blocked = array_values(array_filter($owners, fn ($i) => $i['kind'] === 'blocked'));
        $this->assertCount(1, $blocked);
        $this->assertSame('Unblock Send the welcome letter', $blocked[0]['title']);
        $this->assertStringContainsString('The bank account is not open yet.', $blocked[0]['why']);
        $this->assertStringEndsWith('#step-1', $blocked[0]['url']);

        // Waiting for information is the person's own to chase, so it is not put to the owner.
        $this->actingAs($this->member)->post(route('business.processes.step.release', [$this->team, $run, $first]));
        $this->hold($this->member, $run, $first, ProcessRunStep::WAITING);
        $this->assertNotContains('blocked', array_column(app(NextSteps::class)->for($this->team, $this->owner), 'kind'));
    }

    public function test_the_history_reads_in_plain_words(): void
    {
        $this->openDesk();
        [$run, $first] = $this->startedRun();
        $this->hold($this->member, $run, $first, ProcessRunStep::BLOCKED);

        $this->assertSame('Said a step is blocked', BusinessProcessEvent::where('action', 'step_blocked')->firstOrFail()->label());
    }
}
