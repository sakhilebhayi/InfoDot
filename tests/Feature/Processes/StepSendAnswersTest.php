<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\StepWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Refactoring Phase 3e: every answer StepWork::send() can get, pinned before the part that reads the answer becomes
 * its own step. StepWorkTest covers a record made, a refusal with a reason and a platform that is down; this covers
 * the rest: a step the platform cannot read, a platform without the work route, a token refused, no connection, and
 * the three checks made before anything is sent.
 */
class StepSendAnswersTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'connect.enabled' => true,
            'connect.work_platforms' => ['tasks'],
            'ecosystem.service_secrets.tasks' => 'tasks-test-secret',
            'ecosystem.platforms.tasks.url' => 'https://tasks.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'tasks', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
    }

    /** A run whose first step is waiting to go to Dot.Tasks: the first send met a platform that was down. */
    private function waitingStep(): ProcessRunStep
    {
        Http::swap(new Factory);
        Http::fake(['tasks.example.test/*' => Http::response(null, 503)]);

        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Taking on a new client',
            'steps' => [['title' => 'Send the welcome letter', 'approval' => '0', 'tool' => 'tasks']],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null]])->assertRedirect();

        $step = ProcessRun::firstOrFail()->steps()->whereNotNull('platform')->firstOrFail();
        $this->assertSame('sending', $step->platform_status);
        $this->assertSame(1, $step->platform_tries);

        return $step;
    }

    /** Send again, as the minute check would once the claim has lapsed. */
    private function sendAgain(ProcessRunStep $step, mixed $answer): bool
    {
        $step->forceFill(['platform_synced_at' => now()->subMinute()])->save();
        Http::swap(new Factory);
        Http::fake(['tasks.example.test/*' => $answer]);

        return app(StepWork::class)->send($step->fresh());
    }

    private function assertRefused(ProcessRunStep $step, string $note): void
    {
        $step->refresh();
        $this->assertSame('refused', $step->platform_status);
        $this->assertSame($note, $step->platform_note);
        $this->assertSame(1, $step->platform_tries, 'a refusal is not counted as a try');
    }

    private function assertRetried(ProcessRunStep $step): void
    {
        $step->refresh();
        $this->assertSame('sending', $step->platform_status);
        $this->assertSame(2, $step->platform_tries);
    }

    public function test_a_step_the_platform_cannot_read_is_refused_and_ticked_here(): void
    {
        $step = $this->waitingStep();
        Log::spy();

        $this->assertFalse($this->sendAgain($step, Http::response(['error' => 'invalid', 'fields' => ['title' => 'too long']], 422)));

        $this->assertRefused($step, 'Dot.Tasks could not take this step as it is written. Mark this step here when it is done.');
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'A platform did not accept a process step.'
            && $context['platform'] === 'tasks' && $context['fields'] === ['title' => 'too long'])->once();
    }

    public function test_a_platform_without_the_work_route_is_refused_and_ticked_here(): void
    {
        foreach ([404, 501] as $status) {
            ProcessRun::query()->delete();
            BusinessProcess::query()->delete();
            $step = $this->waitingStep();

            $this->assertFalse($this->sendAgain($step, Http::response(['message' => 'nope'], $status)));
            $this->assertRefused($step, 'Dot.Tasks does not take process steps yet. Mark this step here when it is done.');
        }
    }

    public function test_a_refused_token_is_logged_and_retried(): void
    {
        foreach ([401, 403] as $status) {
            ProcessRun::query()->delete();
            BusinessProcess::query()->delete();
            $step = $this->waitingStep();
            Log::spy();

            $this->assertFalse($this->sendAgain($step, Http::response(['message' => 'no'], $status)));
            $this->assertRetried($step);
            Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'A platform refused InfoDot\'s token for a process step.'
                && $context === ['platform' => 'tasks', 'status' => $status])->once();
        }
    }

    public function test_no_connection_and_other_answers_are_retried_without_a_log(): void
    {
        $step = $this->waitingStep();
        Log::spy();
        $this->assertFalse($this->sendAgain($step, Http::failedConnection()));
        $this->assertRetried($step);

        foreach ([[['error' => 'other'], 409], [['error' => 'refused'], 400], ['not json', 200]] as $i => [$body, $status]) {
            $this->assertFalse($this->sendAgain($step, Http::response($body, $status)), "answer $i");
            $step->refresh();
            $this->assertSame('sending', $step->platform_status);
            $this->assertSame(3 + $i, $step->platform_tries);
        }
        Log::shouldNotHaveReceived('error');
    }

    public function test_a_starter_who_left_the_business_stops_the_step_before_anything_is_sent(): void
    {
        $step = $this->waitingStep();
        $step->run->forceFill(['started_by' => User::factory()->create()->id])->save();

        $this->assertFalse($this->sendAgain($step, Http::response(['ref' => 'T-1', 'status' => 'open'], 201)));

        Http::assertNothingSent();
        $this->assertRefused($step, 'The person who started this run has left the business, so nothing was sent to Dot.Tasks. Mark this step here when it is done.');
    }

    public function test_a_business_that_no_longer_has_the_platform_stops_the_step_before_anything_is_sent(): void
    {
        $step = $this->waitingStep();
        PlatformEntitlement::query()->delete();
        PlatformCatalogue::where('key', 'tasks')->update(['is_core' => false]);

        $this->assertFalse($this->sendAgain($step, Http::response(['ref' => 'T-1', 'status' => 'open'], 201)));

        Http::assertNothingSent();
        $this->assertRefused($step, 'This business no longer has Dot.Tasks, so nothing was sent. Mark this step here when it is done.');
    }

    public function test_a_platform_with_no_trusted_address_is_retried_and_nothing_is_sent(): void
    {
        $step = $this->waitingStep();
        config(['ecosystem.trusted_domains' => ['elsewhere.test']]);

        $this->assertFalse($this->sendAgain($step, Http::response(['ref' => 'T-1', 'status' => 'open'], 201)));

        Http::assertNothingSent();
        $this->assertRetried($step);
    }

    public function test_steps_for_a_switched_off_platform_wait_without_holding_up_the_others(): void
    {
        // Phase 3 P1: steps for a platform switched off for process steps stayed "sending", each counted as unreachable, and
        // three of them at the lowest ids ended every round before any other platform's steps were sent.
        $first = $this->waitingStep();
        $stuck = [];
        foreach (range(1, 3) as $n) {
            $copy = $first->replicate();
            $copy->forceFill(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'platform' => 'hr', 'position' => $first->position + $n, 'platform_synced_at' => null])->save();
            $stuck[] = $copy->id;
        }
        $first->forceFill(['platform' => 'hr', 'platform_synced_at' => null])->save();
        $stuck[] = $first->id;
        $ready = $first->replicate();
        $ready->forceFill(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'platform' => 'tasks', 'position' => $first->position + 9, 'platform_synced_at' => null])->save();

        Http::swap(new Factory);
        Http::fake(['tasks.example.test/*' => Http::response(['record' => ['id' => 7, 'url' => 'https://tasks.example.test/t/7']], 201)]);

        app(StepWork::class)->sendWaiting();

        Http::assertSentCount(1);
        $this->assertNotSame('sending', $ready->fresh()->platform_status, 'the switched-on platform\'s step went');
        foreach ($stuck as $id) {
            $this->assertSame('sending', ProcessRunStep::find($id)->platform_status, 'a switched-off platform\'s step keeps waiting for it to come back');
        }
    }
}
