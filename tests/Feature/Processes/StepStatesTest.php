<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Processes\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business journey, Phase C1: a step is open, in progress, awaiting sign-off, done, verified on a platform or not needed for this business.
 * The new actions sit behind the journey desk switch; steps finished before outcomes existed read as they did.
 */
class StepStatesTest extends TestCase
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

    public function test_the_new_actions_are_closed_until_the_journey_desk_is_open(): void
    {
        [$run, $first, $second] = $this->startedRun();

        $this->actingAs($this->manager)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertDontSee('Not needed for this business?');
        $this->actingAs($this->manager)->post(route('business.processes.step.not-applicable', [$this->team, $run, $first]), ['reason' => 'We only email'])->assertNotFound();
        $this->actingAs($this->member)->post(route('business.processes.step.sign-off', [$this->team, $run, $second]))->assertNotFound();
        $this->assertSame(ProcessRunStep::OPEN, $first->fresh()->state());
    }

    public function test_a_manager_sets_a_step_aside_with_a_reason_and_it_counts_as_finished(): void
    {
        $this->openDesk();
        [$run, $first, $second] = $this->startedRun();

        $this->actingAs($this->manager)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertSee('Not needed for this business?');
        $this->actingAs($this->member)->post(route('business.processes.step.not-applicable', [$this->team, $run, $first]), ['reason' => 'No'])->assertForbidden();
        $this->actingAs($this->manager)->post(route('business.processes.step.not-applicable', [$this->team, $run, $first]), ['reason' => ''])->assertSessionHasErrors('reason');
        // An approval step is set aside only by an approver.
        $this->actingAs($this->manager)->post(route('business.processes.step.not-applicable', [$this->team, $run, $second]), ['reason' => 'Paid in cash'])->assertForbidden();

        $this->actingAs($this->manager)->post(route('business.processes.step.not-applicable', [$this->team, $run, $first]), ['reason' => 'Our clients collect in person'])->assertRedirect();
        $first->refresh();
        $this->assertSame(ProcessRunStep::NOT_APPLICABLE, $first->state());
        $this->assertSame('Our clients collect in person', $first->note);
        $this->actingAs($this->manager)->get(route('business.processes.run', [$this->team, $run]))->assertSee('Not needed for this business, set aside by')->assertSee('Our clients collect in person');

        $this->actingAs($this->owner)->post(route('business.processes.step.not-applicable', [$this->team, $run, $second]), ['reason' => 'Paid in cash'])->assertRedirect();
        $this->assertSame(ProcessRun::DONE, $run->fresh()->status);

        $actions = DB::table('business_process_events')->orderBy('id')->pluck('action')->all();
        $this->assertContains('step_not_applicable', $actions);
        $this->assertSame('run_done', end($actions));
    }

    public function test_reopening_a_set_aside_step_brings_it_back(): void
    {
        $this->openDesk();
        [$run, $first] = $this->startedRun();

        $this->actingAs($this->manager)->post(route('business.processes.step.not-applicable', [$this->team, $run, $first]), ['reason' => 'Not for us'])->assertRedirect();
        $this->actingAs($this->manager)->post(route('business.processes.step.reopen', [$this->team, $run, $first]))->assertRedirect();

        $first->refresh();
        $this->assertSame(ProcessRunStep::OPEN, $first->state());
        $this->assertNull($first->outcome);
        $this->assertNull($first->note);
    }

    public function test_the_person_who_did_the_work_asks_for_sign_off_and_the_owner_signs_it_off(): void
    {
        $this->openDesk();
        [$run, , $second] = $this->startedRun();

        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))->assertSee('The work is done: ask for sign-off');
        $this->actingAs($this->owner)->post(route('business.processes.step.sign-off', [$this->team, $run, $second]))->assertForbidden();
        $this->actingAs($this->member)->post(route('business.processes.step.sign-off', [$this->team, $run, $second]))->assertRedirect();

        $second->refresh();
        $this->assertSame(ProcessRunStep::AWAITING_SIGN_OFF, $second->state());
        $this->assertSame($this->member->id, (int) $second->sign_off_asked_by);
        $this->actingAs($this->member)->post(route('business.processes.step.sign-off', [$this->team, $run, $second]))->assertForbidden();

        // The owner and the administrator are told, once each; the manager and the member are not.
        $told = UserNotice::where('kind', UserNotice::PROCESS_SIGN_OFF_WANTED)->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame(collect([$this->owner->id, $this->admin->id])->sort()->values()->all(), $told);
        $this->actingAs($this->owner)->get(route('notices'))->assertOk()->assertSee('is ready for your sign-off');
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertSee('Ready for sign-off')->assertSee('Approve and mark done');

        $this->actingAs($this->owner)->post(route('business.processes.step.done', [$this->team, $run, $second]))->assertRedirect();
        $second->refresh();
        $this->assertSame(ProcessRunStep::DONE, $second->state());
        $this->assertNull($second->sign_off_asked_at);
    }

    public function test_done_and_verified_are_told_apart_and_old_steps_read_as_before(): void
    {
        [$run, $first, $second] = $this->startedRun();
        $service = app(ProcessService::class);

        $service->tick($first, $this->member, null);
        $this->assertSame(ProcessRunStep::DONE, $first->fresh()->state());
        $this->assertSame(ProcessRunStep::DONE, $first->fresh()->outcome);

        $service->tick($second, null, null, 'tasks');
        $this->assertSame(ProcessRunStep::VERIFIED, $second->fresh()->state());

        // Finished before outcomes existed: verified when its platform reported it done, otherwise done.
        $first->refresh()->forceFill(['outcome' => null, 'platform_status' => 'done'])->save();
        $this->assertSame(ProcessRunStep::VERIFIED, $first->fresh()->state());
        $first->forceFill(['platform_status' => null])->save();
        $this->assertSame(ProcessRunStep::DONE, $first->fresh()->state());

        $open = new ProcessRunStep(['platform_status' => 'started']);
        $this->assertSame(ProcessRunStep::IN_PROGRESS, $open->state());
    }
}
