<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Services\Processes\StepWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Refactoring Phase 2d: the paths of ProcessService that no test reached before it was split (drafts thrown away, a second version's
 * level, giving a step to someone, cancelling a run, and the guards that turn a repeat into nothing). They pin today's behaviour.
 */
class ProcessServiceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private ProcessService $service;

    private User $owner;

    private User $admin;

    private User $manager;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ProcessService::class);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        foreach (['admin', 'manager', 'member'] as $role) {
            $this->{$role} = User::factory()->create(['current_team_id' => $this->team->id]);
            $this->team->users()->attach($this->{$role}, ['role' => $role]);
        }
    }

    private function draftProcess(): BusinessProcess
    {
        return $this->service->create($this->team, $this->manager, ['name' => 'Close the month', 'steps' => [
            ['title' => 'Count the till', 'approval' => false],
            ['title' => 'Sign the count', 'approval' => true],
        ]]);
    }

    private function inUse(): BusinessProcess
    {
        $process = $this->draftProcess();

        return $this->service->approve($process->draft, $this->owner);
    }

    private function step(ProcessRun $run, int $position): ProcessRunStep
    {
        return $run->steps()->where('position', $position)->firstOrFail();
    }

    private function refused(callable $call, string $field): void
    {
        try {
            $call();
            $this->fail("Expected a refusal on {$field}.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    private function events(BusinessProcess $process, string $action): int
    {
        return BusinessProcessEvent::query()->where('process_id', $process->id)->where('action', $action)->count();
    }

    public function test_throwing_away_the_first_draft_takes_the_process_with_it(): void
    {
        $process = $this->draftProcess();

        $this->assertNull($this->service->discardDraft($process->draft, $this->manager));
        $this->assertNull(BusinessProcess::find($process->id));
    }

    public function test_throwing_away_a_second_draft_keeps_the_process_and_its_version_in_use(): void
    {
        $process = $this->inUse();
        $draft = $this->service->startVersion($process, $this->manager);

        $kept = $this->service->discardDraft($draft, $this->manager);

        $this->assertSame($process->id, $kept?->id);
        $this->assertNull(BusinessProcessVersion::find($draft->id));
        $this->assertSame(1, $this->events($process, 'draft_discarded'));
        $this->refused(fn () => $this->service->discardDraft($process->fresh()->currentVersion, $this->manager), 'version');
    }

    public function test_asking_for_another_version_returns_the_open_draft_and_moves_its_level(): void
    {
        $process = $this->inUse();
        $draft = $this->service->startVersion($process, $this->manager);
        $this->service->submit($draft, $this->manager);

        $again = $this->service->startVersion($process, $this->manager, 'advanced');

        $this->assertSame($draft->id, $again->id);
        $this->assertSame('advanced', $again->fresh()->level);
        $this->assertNull($again->fresh()->submitted_at, 'a new level takes it back from approval');
        $this->assertSame(1, $this->events($process, 'level_changed'));

        $this->assertSame($draft->id, $this->service->startVersion($process, $this->manager, 'advanced')->id);
        $this->assertSame(1, $this->events($process, 'level_changed'), 'the same level changes nothing');
    }

    public function test_a_process_not_in_use_cannot_have_a_new_version_be_retired_or_be_started(): void
    {
        $process = $this->draftProcess();
        $this->service->discardDraft($process->draft, $this->manager);
        $process = $this->draftProcess();
        $process->versions()->delete();

        $this->refused(fn () => $this->service->startVersion($process, $this->manager), 'process');
        $this->refused(fn () => $this->service->retire($process, $this->owner), 'process');
        $this->refused(fn () => $this->service->startRun($process, $this->manager, null, []), 'process');
    }

    public function test_submitting_twice_tells_the_approvers_once(): void
    {
        $process = $this->draftProcess();
        $this->service->submit($process->draft, $this->manager);
        $this->service->submit($process->draft, $this->manager);

        $this->assertSame(1, $this->events($process, 'submitted'));
        $this->assertSame(2, UserNotice::query()->where('kind', UserNotice::PROCESS_APPROVAL_WANTED)->count(), 'the owner and the administrator');
    }

    public function test_a_retired_process_is_brought_back_before_a_version_is_approved_and_restoring_twice_changes_nothing(): void
    {
        $process = $this->inUse();
        $draft = $this->service->startVersion($process, $this->manager);
        $this->service->retire($process, $this->owner);

        $this->refused(fn () => $this->service->approve($draft, $this->owner), 'process');

        $this->service->restore($process, $this->owner);
        $this->service->restore($process, $this->owner);
        $this->assertSame(1, $this->events($process, 'restored'));
        $this->assertSame(BusinessProcess::APPROVED, $process->fresh()->status);
    }

    public function test_the_owner_of_a_process_must_be_able_to_write_drafts(): void
    {
        $process = $this->inUse();

        $this->refused(fn () => $this->service->saveSettings($process, $this->owner, $this->member, 6, null), 'owner_id');
        $this->service->saveSettings($process, $this->owner, $this->manager, 6, 'Money');
        $this->assertSame($this->manager->id, $process->fresh()->owner_id);
    }

    public function test_marking_reviewed_without_a_review_interval_changes_nothing(): void
    {
        $process = $this->inUse();
        $this->service->saveSettings($process, $this->owner, null, null, null);

        $this->service->markReviewed($process, $this->owner);

        $this->assertSame(0, $this->events($process, 'reviewed'));
        $this->assertNull($process->fresh()->next_review_on);
    }

    public function test_a_step_is_given_to_someone_once_told_and_then_kept_from_the_wrong_people(): void
    {
        $run = $this->service->startRun($this->inUse(), $this->manager, null, []);
        $count = $this->step($run, 1);

        $this->service->assign($count, $this->manager, $this->member);
        $this->service->assign($count->fresh(), $this->manager, $this->member);

        $this->assertSame($this->member->id, $count->fresh()->assignee_id);
        $this->assertSame(1, $this->events($run->process, 'step_assigned'), 'giving it to the same person again changes nothing');
        $this->assertSame(1, UserNotice::query()->where('user_id', $this->member->id)->where('kind', UserNotice::PROCESS_STEP_ASSIGNED)->count());

        $this->service->assign($count->fresh(), $this->manager, null);
        $this->assertNull($count->fresh()->assignee_id);

        $this->refused(fn () => $this->service->assign($this->step($run, 2), $this->manager, $this->member), 'assignee_id');

        $this->service->tick($count->fresh(), $this->member, null);
        $this->refused(fn () => $this->service->assign($count->fresh(), $this->manager, $this->admin), 'assignee_id');
    }

    public function test_cancelling_a_run_closes_it_once(): void
    {
        $run = $this->service->startRun($this->inUse(), $this->manager, null, []);

        $this->service->cancelRun($run, $this->manager);
        $this->service->cancelRun($run, $this->manager);

        $this->assertSame(ProcessRun::CANCELLED, $run->fresh()->status);
        $this->assertNotNull($run->fresh()->cancelled_at);
        $this->assertSame(1, $this->events($run->process, 'run_cancelled'));
        $this->refused(fn () => $this->service->assign($this->step($run, 1), $this->manager, $this->member), 'assignee_id');
    }

    public function test_a_step_already_done_or_still_open_is_left_alone_by_repeats(): void
    {
        $run = $this->service->startRun($this->inUse(), $this->manager, null, []);
        $count = $this->step($run, 1);
        $sign = $this->step($run, 2);

        $this->service->reopen($count, $this->manager);
        $this->assertSame(0, $this->events($run->process, 'step_reopened'), 'an open step has nothing to reopen');

        $this->service->tick($count, $this->member, 'counted');
        $this->service->tick($count->fresh(), $this->member, 'again');
        $this->service->markNotApplicable($count->fresh(), $this->manager, 'not today');
        $this->assertSame('counted', $count->fresh()->note);
        $this->assertSame(1, $this->events($run->process, 'step_done'));

        $this->service->askSignOff($sign, $this->manager);
        $this->service->askSignOff($sign->fresh(), $this->manager);
        $this->assertSame(1, $this->events($run->process, 'step_sign_off_asked'));
        $this->service->askSignOff($count->fresh(), $this->manager);
        $this->assertNull($count->fresh()->sign_off_asked_at, 'a step done or without sign-off is never asked about');
    }

    public function test_a_step_waiting_for_its_platform_is_no_longer_wanted_there_once_ticked_or_set_aside(): void
    {
        $run = $this->service->startRun($this->inUse(), $this->manager, null, []);
        $count = $this->step($run, 1);
        $sign = $this->step($run, 2);
        $count->update(['platform' => 'tasks', 'platform_status' => StepWork::SENDING, 'platform_note' => 'waiting']);
        $sign->update(['platform' => 'tasks', 'platform_status' => StepWork::SENDING, 'platform_note' => 'waiting']);

        $this->service->tick($count, $this->member, null);
        $this->service->markNotApplicable($sign, $this->owner, 'we do this by hand');

        foreach ([$count, $sign] as $step) {
            $this->assertSame(StepWork::SKIPPED, $step->fresh()->platform_status);
            $this->assertNull($step->fresh()->platform_note);
        }
        $this->assertSame(ProcessRun::DONE, $run->fresh()->status);
    }

    public function test_a_review_reminder_goes_to_the_business_owner_when_the_process_owner_has_left(): void
    {
        $process = $this->inUse();
        $this->service->saveSettings($process, $this->owner, $this->manager, 3, null);
        $process->fresh()->update(['next_review_on' => today()->subDay()]);
        $this->team->users()->detach($this->manager);
        // The reminders run in their own command, so roles are read afresh there.
        app()->forgetInstance(ProcessAccess::class);
        $this->service = app()->make(ProcessService::class);

        $this->assertSame(1, $this->service->sendReviewReminders());
        $this->assertSame(1, UserNotice::query()->where('user_id', $this->owner->id)->where('kind', UserNotice::PROCESS_REVIEW_DUE)->count());
        $this->assertSame(0, $this->service->sendReviewReminders(), 'told once for that date');
    }
}
