<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\StepWork;
use App\Support\Processes\Rhythm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Knowledge to execution Phase 3 acceptance, InfoDot's half (work contract 0.4): a step marked "done in Dot.Tasks" is sent
 * there when the run starts, shows where it lives, closes when the task is finished there (pushed, or found by the
 * minute check), says so when the platform refuses, and goes back to ticking here when the platform is switched off.
 */
class StepWorkTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'tasks-test-secret';

    private Team $team;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true,
            'connect.work_platforms' => ['tasks'],
            'ecosystem.service_secrets.tasks' => self::SECRET,
            'ecosystem.platforms.tasks.url' => 'https://tasks.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'tasks', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
    }

    /** @param  array<string, mixed>  $receipt */
    private function fakeTasks(array $receipt = ['ref' => 'T-41', 'status' => 'open', 'url' => 'https://tasks.example.test/tasks/41'], int $status = 201): void
    {
        Http::fake(['tasks.example.test/api/connect/v1/work' => fn (HttpRequest $r) => Http::response(['source' => $r['source']] + $receipt, $status)]);
    }

    private function approvedProcess(): BusinessProcess
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Taking on a new client',
            'steps' => [
                ['title' => 'Send the welcome letter', 'instructions' => 'Use the template.', 'needs' => 'The signed quote', 'due_days' => 2, 'approval' => '0', 'tool' => 'tasks'],
                ['title' => 'Approve the deposit', 'approval' => '1', 'tool' => 'tasks'],
            ],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    private function startRun(BusinessProcess $process): ProcessRun
    {
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [$this->member->id, null]])->assertRedirect();

        return ProcessRun::firstOrFail();
    }

    public function test_the_editor_keeps_where_a_step_is_done_and_an_approval_stays_here(): void
    {
        $process = $this->approvedProcess();
        $steps = $process->currentVersion->steps;

        $this->assertSame('tasks', $steps[0]['tool']);
        $this->assertArrayNotHasKey('tool', $steps[1], 'An approval is never handed to a platform.');
        $this->actingAs($this->owner)->get(route('business.processes.version', [$this->team, $process, $process->currentVersion->number]))
            ->assertOk()->assertSee('Done as a task in Dot.Tasks');
    }

    public function test_a_step_is_sent_when_the_run_starts_and_is_ticked_there(): void
    {
        $this->fakeTasks();
        $run = $this->startRun($this->approvedProcess());
        [$first, $approval] = $run->steps()->orderBy('position')->get()->all();

        Http::assertSent(function (HttpRequest $r) use ($first) {
            return $r->url() === 'https://tasks.example.test/api/connect/v1/work'
                && $r['source'] === 'infodot:process-step:'.$first->uuid
                && $r['assignee'] === (string) $this->member->uuid
                && $r['due_on'] === Rhythm::today()->addDays(2)->format('Y-m-d')
                && $r['checklist'] === ['Have ready: The signed quote']
                && str_starts_with($r->header('Authorization')[0], 'Bearer ');
        });
        Http::assertSentCount(1);

        $this->assertSame('open', $first->platform_status);
        $this->assertSame('T-41', $first->platform_ref);
        $this->assertNull($approval->platform);

        // While the task is live in Dot.Tasks the step is ticked there: not here, and not given to someone else here.
        $this->actingAs($this->member)->post(route('business.processes.step.done', [$this->team, $run, $first]))->assertForbidden();
        $this->actingAs($this->owner)->post(route('business.processes.step.assign', [$this->team, $run, $first]), ['assignee_id' => $this->owner->id])
            ->assertSessionHasErrors('assignee_id');
        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))
            ->assertOk()->assertSee('A task in Dot.Tasks')->assertSee('https://tasks.example.test/tasks/41', false);
    }

    public function test_sending_again_never_asks_for_a_second_record(): void
    {
        $this->fakeTasks();
        $run = $this->startRun($this->approvedProcess());
        $step = $run->steps()->where('position', 1)->firstOrFail();

        $this->assertFalse(app(StepWork::class)->send($step));
        $this->artisan('processes:sync-work')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_finishing_the_task_closes_the_step_and_the_run_moves_on(): void
    {
        $this->fakeTasks();
        $run = $this->startRun($this->approvedProcess());
        $step = $run->steps()->where('position', 1)->firstOrFail();

        $this->postJson(route('api.connect.work-updates'), [
            'source' => 'infodot:process-step:'.$step->uuid, 'ref' => 'T-41', 'status' => 'done', 'done_by' => (string) $this->member->uuid, 'done_at' => now()->toIso8601String(),
        ], ['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'tasks'])->assertOk()->assertJson(['changed' => true]);

        $step->refresh();
        $this->assertTrue($step->isDone());
        $this->assertSame($this->member->id, $step->done_by);
        $this->assertTrue(BusinessProcessEvent::where('action', 'step_done_on_platform')->exists());
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertSee('Finished in Dot.Tasks by '.$this->member->name);

        // Opened again in Dot.Tasks: the step opens again here.
        $this->postJson(route('api.connect.work-updates'), ['source' => 'infodot:process-step:'.$step->uuid, 'status' => 'open'],
            ['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'tasks'])->assertOk();
        $this->assertFalse($step->fresh()->isDone());
    }

    public function test_an_update_must_come_from_the_platform_that_holds_the_step(): void
    {
        $this->fakeTasks();
        $run = $this->startRun($this->approvedProcess());
        $step = $run->steps()->where('position', 1)->firstOrFail();
        $body = ['source' => 'infodot:process-step:'.$step->uuid, 'status' => 'done'];

        $this->postJson(route('api.connect.work-updates'), $body, ['Authorization' => 'Bearer wrong', 'X-Dot-Platform' => 'tasks'])->assertStatus(401);

        config(['ecosystem.service_secrets.forms' => 'forms-secret']);
        $this->postJson(route('api.connect.work-updates'), $body, ['Authorization' => 'Bearer forms-secret', 'X-Dot-Platform' => 'forms'])->assertNotFound();

        $this->postJson(route('api.connect.work-updates'), ['source' => 'infodot:other:1', 'status' => 'done'],
            ['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'tasks'])->assertStatus(422);

        $this->assertFalse($step->fresh()->isDone());
    }

    public function test_the_minute_check_closes_a_step_whose_update_was_lost(): void
    {
        $this->fakeTasks();
        $run = $this->startRun($this->approvedProcess());
        $step = $run->steps()->where('position', 1)->firstOrFail();
        $step->forceFill(['platform_synced_at' => now()->subMinutes(2)])->save();

        Http::fake(['tasks.example.test/api/connect/v1/work/status' => Http::response(['work' => [
            'infodot:process-step:'.$step->uuid => ['ref' => 'T-41', 'status' => 'done', 'url' => null, 'done_by' => null, 'done_at' => now()->toIso8601String()],
        ]])]);

        $this->artisan('processes:sync-work')->assertSuccessful();

        $step->refresh();
        $this->assertTrue($step->isDone());
        $this->assertNull($step->done_by, 'Nobody InfoDot knows is named when the platform does not say who.');
    }

    public function test_a_refusal_is_shown_on_the_step_and_it_is_ticked_here(): void
    {
        Http::fake(['tasks.example.test/api/connect/v1/work' => Http::response(['error' => 'refused', 'reason' => 'not_allowed'], 422)]);
        $run = $this->startRun($this->approvedProcess());
        $step = $run->steps()->where('position', 1)->firstOrFail();

        $this->assertSame('refused', $step->platform_status);
        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))
            ->assertSee('the person who started this run is not allowed to add work there');
        $this->actingAs($this->member)->post(route('business.processes.step.done', [$this->team, $run, $step]))->assertRedirect();
        $this->assertTrue($step->fresh()->isDone());
    }

    public function test_switching_the_platform_off_returns_the_step_to_ticking_here_with_nothing_lost(): void
    {
        $this->fakeTasks();
        $run = $this->startRun($this->approvedProcess());
        $step = $run->steps()->where('position', 1)->firstOrFail();

        config(['connect.work_platforms' => []]);

        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))
            ->assertSee('Dot.Tasks is switched off for process steps, so this step is ticked here.');
        $this->actingAs($this->member)->post(route('business.processes.step.done', [$this->team, $run, $step]))->assertRedirect();

        $step->refresh();
        $this->assertTrue($step->isDone());
        $this->assertSame('T-41', $step->platform_ref);
        $this->assertSame('https://tasks.example.test/tasks/41', $step->platform_url);
    }

    public function test_an_unreachable_platform_is_retried_then_the_step_is_handed_back(): void
    {
        Http::fake(['tasks.example.test/*' => Http::response(null, 503)]);
        $run = $this->startRun($this->approvedProcess());
        $step = $run->steps()->where('position', 1)->firstOrFail();

        $this->assertSame('sending', $step->platform_status);
        $this->assertSame(1, $step->platform_tries);

        $step->forceFill(['platform_tries' => StepWork::MAX_TRIES - 1, 'platform_synced_at' => now()->subMinute()])->save();
        $this->artisan('processes:sync-work')->assertSuccessful();

        $step->refresh();
        $this->assertSame('unreachable', $step->platform_status);
        $this->actingAs($this->member)->post(route('business.processes.step.done', [$this->team, $run, $step]))->assertRedirect();
        $this->assertTrue($step->fresh()->isDone());
    }

    public function test_a_business_without_the_platform_ticks_every_step_here(): void
    {
        PlatformEntitlement::query()->delete();
        PlatformCatalogue::where('key', 'tasks')->update(['is_core' => false]);
        Http::fake();
        $run = $this->startRun($this->approvedProcess());

        Http::assertNothingSent();
        $this->assertSame(0, ProcessRunStep::whereNotNull('platform')->count());
        $this->actingAs($this->member)->post(route('business.processes.step.done', [$this->team, $run, $run->steps()->where('position', 1)->first()]))->assertRedirect();
    }

    public function test_the_sync_runs_when_only_essential_cron_runs(): void
    {
        $this->assertContains('processes:sync-work', config('dot_cron.essential'));
    }
}
