<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\Solutions;
use App\Models\Steps;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use App\Services\Processes\ProcessService;
use App\Support\Processes\Rhythm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

/**
 * Knowledge to execution, Phase 1 acceptance: an owner turns a solution into a draft, edits and approves it and starts a run, and the
 * member ticks their step; an approved version cannot change; a member cannot approve, retire or edit; an outsider sees nothing;
 * every change is in the history.
 */
class BusinessProcessTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    private User $admin;

    private User $manager;

    private User $member;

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

    /** @return array<string, mixed> */
    private function form(array $over = []): array
    {
        return array_merge([
            'name' => 'Taking on a new client',
            'purpose' => 'So every client starts the same way.',
            'trigger' => 'A client signs the quote',
            'steps' => [
                ['title' => 'Send the welcome letter', 'instructions' => 'Use the template.', 'role' => 'member', 'due_days' => 1, 'approval' => '0'],
                ['title' => 'Check the deposit arrived', 'role' => 'admin', 'due_days' => 3, 'approval' => '1'],
            ],
        ], $over);
    }

    private function approvedProcess(): BusinessProcess
    {
        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), $this->form())->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    public function test_the_whole_way_from_a_solution_to_a_finished_run(): void
    {
        $solution = Solutions::withoutSyncingToSearch(fn () => Solutions::create([
            'user_id' => $this->admin->id, 'visibility' => 'public', 'solution_title' => 'Onboarding a client', 'solution_description' => 'How we start work.',
            'tags' => 'clients', 'duration' => 1, 'duration_type' => 'days', 'steps' => 2,
        ]));
        Steps::forceCreate(['solution_id' => $solution->id, 'user_id' => $this->admin->id, 'solution_heading' => 'Agree the scope', 'solution_body' => 'Write it down.']);
        Steps::forceCreate(['solution_id' => $solution->id, 'user_id' => $this->admin->id, 'solution_heading' => 'Send the invoice', 'solution_body' => 'Half up front.']);

        $this->actingAs($this->owner)->post(route('solutions.make-process', $solution->id), ['team' => $this->team->uuid])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->assertSame('solution', $process->source);
        $this->assertSame($solution->id, $process->source_solution_id);
        $this->assertSame(['Agree the scope', 'Send the invoice'], array_column($process->draft->steps, 'title'));
        $this->assertSame(2, Steps::where('solution_id', $solution->id)->count(), 'the solution itself is untouched');

        $this->actingAs($this->owner)->post(route('business.processes.draft.save', [$this->team, $process]), $this->form(['name' => 'Onboarding a client']))->assertRedirect();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();
        $process->refresh();
        $this->assertSame(BusinessProcess::APPROVED, $process->status);

        $this->actingAs($this->manager)->post(route('business.processes.runs.start', [$this->team, $process]), [
            'label' => 'Mokoena Builders', 'assignees' => [$this->member->id, $this->admin->id],
        ])->assertRedirect();
        $run = ProcessRun::firstOrFail();
        [$first, $second] = $run->steps->all();
        $this->assertSame($this->member->id, $first->assignee_id);
        $this->assertTrue($first->due_on->isSameDay(Rhythm::today()->addDay()));
        $this->assertTrue(UserNotice::where(['user_id' => $this->member->id, 'kind' => UserNotice::PROCESS_STEP_ASSIGNED])->exists());

        $this->actingAs($this->member)->get(route('business.processes.mine', $this->team))->assertOk()->assertSee('Send the welcome letter');
        $this->actingAs($this->member)->post(route('business.processes.step.done', [$this->team, $run, $first]), ['note' => 'Sent by email'])->assertRedirect();
        $this->assertNotNull($first->fresh()->done_at);

        // The approval step is the owner's or an administrator's, even for the member it is not given to.
        $this->actingAs($this->member)->post(route('business.processes.step.done', [$this->team, $run, $second]))->assertForbidden();
        $this->actingAs($this->admin)->post(route('business.processes.step.done', [$this->team, $run, $second]))->assertRedirect();
        $this->assertSame(ProcessRun::DONE, $run->fresh()->status);

        $actions = BusinessProcessEvent::where('process_id', $process->id)->orderBy('id')->pluck('action')->all();
        $this->assertSame(['created_from_solution', 'draft_saved', 'approved', 'run_started', 'step_done', 'step_done', 'run_done'], $actions);
    }

    public function test_an_approved_version_never_changes_and_an_edit_makes_the_next_version(): void
    {
        $process = $this->approvedProcess();
        $v1 = $process->currentVersion;

        $this->expectExceptionObject(new LogicException('An approved process version cannot be changed. Edit the process to make a new version.'));
        try {
            $v1->update(['name' => 'Rewritten']);
        } finally {
            $this->assertSame('Taking on a new client', $v1->fresh()->name);

            $this->actingAs($this->manager)->post(route('business.processes.draft.start', [$this->team, $process]))->assertRedirect();
            $draft = $process->fresh()->draft;
            $this->assertSame(2, $draft->number);
            $this->actingAs($this->manager)->post(route('business.processes.draft.save', [$this->team, $process]), $this->form(['name' => 'Taking on a client', 'change_summary' => 'Shorter name']))->assertRedirect();
            $this->assertSame($v1->id, $process->fresh()->current_version_id, 'version 1 stays in use until version 2 is approved');

            $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();
            $this->assertSame(BusinessProcessVersion::SUPERSEDED, $v1->fresh()->status);
            $this->assertSame('Taking on a client', $process->fresh()->name);
        }
    }

    public function test_a_run_follows_the_version_it_started_from(): void
    {
        $process = $this->approvedProcess();
        $run = app(ProcessService::class)->startRun($process, $this->manager, null, []);

        $draft = app(ProcessService::class)->startVersion($process, $this->manager);
        app(ProcessService::class)->saveDraft($draft, $this->manager, $this->form(['steps' => [['title' => 'Only one step now']]]));
        app(ProcessService::class)->approve($draft, $this->owner);

        $this->assertSame(2, $run->steps()->count());
        $this->assertSame($process->versions()->where('number', 1)->value('id'), $run->fresh()->version_id);
        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertSee('Send the welcome letter')->assertSee('Following version 1');
    }

    public function test_a_member_cannot_draft_approve_retire_or_start(): void
    {
        $process = $this->approvedProcess();

        $this->actingAs($this->member)->get(route('business.processes.create', $this->team))->assertForbidden();
        $this->actingAs($this->member)->post(route('business.processes.store', $this->team), $this->form())->assertForbidden();
        $this->actingAs($this->member)->post(route('business.processes.draft.start', [$this->team, $process]))->assertForbidden();
        $this->actingAs($this->member)->post(route('business.processes.retire', [$this->team, $process]))->assertForbidden();
        $this->actingAs($this->member)->post(route('business.processes.settings', [$this->team, $process]), ['review_months' => 6])->assertForbidden();
        $this->actingAs($this->member)->post(route('business.processes.runs.start', [$this->team, $process]))->assertForbidden();
        $this->actingAs($this->member)->get(route('business.processes.show', [$this->team, $process]))->assertOk()->assertDontSee('Retire the process');
    }

    public function test_a_manager_drafts_and_asks_but_cannot_approve(): void
    {
        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), $this->form() + ['then' => 'submit'])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->assertNotNull($process->draft->submitted_at);
        $this->assertTrue(UserNotice::where(['user_id' => $this->owner->id, 'kind' => UserNotice::PROCESS_APPROVAL_WANTED])->exists());
        $this->assertTrue(UserNotice::where(['user_id' => $this->admin->id, 'kind' => UserNotice::PROCESS_APPROVAL_WANTED])->exists());

        $this->actingAs($this->manager)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertForbidden();
        $this->assertSame(BusinessProcess::DRAFT, $process->fresh()->status);
    }

    public function test_a_draft_is_seen_only_by_its_writer_and_the_approvers(): void
    {
        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), $this->form(['name' => 'Secret draft']))->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $other = User::factory()->create();
        $this->team->users()->attach($other, ['role' => 'manager']);

        $this->actingAs($this->member)->get(route('business.processes', $this->team))->assertOk()->assertDontSee('Secret draft');
        $this->actingAs($other)->get(route('business.processes.draft', [$this->team, $process]))->assertNotFound();
        $this->actingAs($this->member)->get(route('business.processes.show', [$this->team, $process]))->assertNotFound();
        $this->actingAs($this->admin)->get(route('business.processes.draft', [$this->team, $process]))->assertOk()->assertSee('Secret draft');
        $this->actingAs($this->manager)->get(route('business.processes', $this->team))->assertOk()->assertSee('Secret draft');
    }

    public function test_nobody_outside_the_business_sees_anything(): void
    {
        $process = $this->approvedProcess();
        $run = app(ProcessService::class)->startRun($process, $this->manager, null, []);
        $step = $run->steps()->first();

        $outsider = User::factory()->create();
        $theirs = Team::factory()->create(['user_id' => $outsider->id, 'personal_team' => false]);

        $this->actingAs($outsider)->get(route('business.processes', $this->team))->assertNotFound();
        $this->actingAs($outsider)->get(route('business.processes.show', [$this->team, $process]))->assertNotFound();
        $this->actingAs($outsider)->get(route('business.processes.run', [$this->team, $run]))->assertNotFound();
        $this->actingAs($outsider)->post(route('business.processes.step.done', [$this->team, $run, $step]))->assertForbidden();

        // Their own business's address with this business's process in it finds nothing either.
        $this->actingAs($outsider)->get(route('business.processes.show', [$theirs, $process]))->assertNotFound();
        $this->actingAs($outsider)->get(route('business.processes.run', [$theirs, $run]))->assertNotFound();
        $this->assertNull($step->fresh()->done_at);
    }

    public function test_an_approval_step_is_given_only_to_an_approver(): void
    {
        $process = $this->approvedProcess();

        $this->actingAs($this->manager)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, $this->member->id]])
            ->assertSessionHasErrors('assignees.1');
        $this->assertSame(0, ProcessRun::count());

        $stranger = User::factory()->create();
        $this->actingAs($this->manager)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [$stranger->id]])
            ->assertSessionHasErrors('assignees.0');
    }

    public function test_a_retired_process_cannot_be_started_and_can_be_brought_back(): void
    {
        $process = $this->approvedProcess();
        $this->actingAs($this->admin)->post(route('business.processes.retire', [$this->team, $process]))->assertRedirect();
        $this->assertTrue($process->fresh()->isRetired());
        $this->actingAs($this->manager)->post(route('business.processes.runs.start', [$this->team, $process]))->assertForbidden();

        $this->actingAs($this->admin)->post(route('business.processes.restore', [$this->team, $process]))->assertRedirect();
        $this->assertTrue($process->fresh()->isApproved());
    }

    public function test_a_review_reminder_goes_to_the_owner_once_for_each_date(): void
    {
        $process = $this->approvedProcess();
        $this->actingAs($this->owner)->post(route('business.processes.settings', [$this->team, $process]), ['owner_id' => $this->manager->id, 'review_months' => 6])->assertRedirect();
        $this->assertTrue($process->fresh()->next_review_on->isSameDay(Rhythm::today()->addMonthsNoOverflow(6)));

        Carbon::setTestNow(now()->addMonths(6)->addDay());
        $service = app(ProcessService::class);
        $this->assertSame(1, $service->sendReviewReminders());
        $this->assertSame(0, $service->sendReviewReminders());
        $this->assertTrue(UserNotice::where(['user_id' => $this->manager->id, 'kind' => UserNotice::PROCESS_REVIEW_DUE])->exists());

        $this->actingAs($this->manager)->post(route('business.processes.reviewed', [$this->team, $process]))->assertRedirect();
        $this->assertTrue($process->fresh()->next_review_on->isAfter(Rhythm::today()));
        Carbon::setTestNow();
    }

    public function test_a_step_notice_reads_well_and_goes_quiet_when_the_reader_leaves(): void
    {
        $process = $this->approvedProcess();
        app(ProcessService::class)->startRun($process, $this->manager, null, [$this->member->id]);
        $notice = UserNotice::where(['user_id' => $this->member->id, 'kind' => UserNotice::PROCESS_STEP_ASSIGNED])->firstOrFail();

        $this->actingAs($this->member);
        $said = app(InAppNotices::class)->describe($notice);
        $this->assertStringContainsString('Send the welcome letter', $said['text']);
        $this->assertStringContainsString('/processes/runs/', (string) $said['url']);

        $this->team->users()->detach($this->member);
        $this->assertTrue(app(InAppNotices::class)->describe($notice->fresh())['gone'] ?? false);
    }

    public function test_the_editor_drops_empty_and_removed_rows_and_needs_one_step(): void
    {
        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), $this->form(['steps' => [
            ['title' => 'Keep me'], ['title' => '', 'instructions' => ''], ['title' => 'Drop me', 'remove' => '1'],
        ]]))->assertRedirect();
        $this->assertSame(['Keep me'], array_column(BusinessProcess::firstOrFail()->draft->steps, 'title'));

        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), $this->form(['steps' => [['title' => '']]]))
            ->assertSessionHasErrors('steps');
    }

    public function test_a_solution_the_reader_cannot_see_is_not_turned_into_a_process(): void
    {
        $other = User::factory()->create();
        $solution = Solutions::withoutSyncingToSearch(fn () => Solutions::create([
            'user_id' => $other->id, 'visibility' => 'private', 'solution_title' => 'Private notes', 'solution_description' => 'Mine.',
            'tags' => '', 'duration' => 1, 'duration_type' => 'days', 'steps' => 1,
        ]));

        $this->actingAs($this->owner)->post(route('solutions.make-process', $solution->id), ['team' => $this->team->uuid])->assertNotFound();
        $this->actingAs($this->member)->post(route('solutions.make-process', $solution->id), ['team' => $this->team->uuid])->assertForbidden();
        $this->assertSame(0, BusinessProcess::count());
    }

    public function test_the_pages_draw_for_each_role(): void
    {
        $process = $this->approvedProcess();
        $run = app(ProcessService::class)->startRun($process, $this->manager, 'First client', [$this->member->id]);

        foreach ([$this->owner, $this->admin, $this->manager, $this->member] as $who) {
            $this->actingAs($who)->get(route('business.processes', $this->team))->assertOk()->assertSee('Taking on a new client');
            $this->actingAs($who)->get(route('business.processes.show', [$this->team, $process]))->assertOk();
            $this->actingAs($who)->get(route('business.processes.version', [$this->team, $process, 1]))->assertOk();
            $this->actingAs($who)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertSee('First client');
            $this->actingAs($who)->get(route('business.processes.mine', $this->team))->assertOk();
        }

        $this->actingAs($this->manager)->get(route('business.processes.create', $this->team))->assertOk()->assertSee('New process');
        $this->actingAs($this->manager)->get(route('business.processes.show', [$this->team, $process]))->assertSee('Start a run');
        $this->actingAs($this->member)->get(route('business.processes.show', [$this->team, $process]))->assertDontSee('Start the run');
    }
}
