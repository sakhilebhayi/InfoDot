<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Knowledge to execution Phase 3 in Dot.HR, InfoDot's half (work contract 0.4.1): a step can be done as an onboarding or
 * offboarding checklist in Dot.HR, a run cannot start one without naming the person joining or leaving, the order says
 * which checklist, the step reads as a checklist on the run page, and HR's refusals are shown in plain words.
 */
class HrStepWorkTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'hr-test-secret';

    private Team $team;

    private User $owner;

    private User $starter;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true,
            'connect.work_platforms' => ['tasks', 'hr'],
            'ecosystem.service_secrets.hr' => self::SECRET,
            'ecosystem.platforms.hr.url' => 'https://hr.example.test',
            'ecosystem.platforms.tasks.url' => 'https://tasks.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->starter = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->starter, ['role' => 'member']);

        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'hr', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
    }

    /** @param  array<string, mixed>  $answer */
    private function fakeHr(array $answer = ['ref' => '7', 'status' => 'open', 'url' => 'https://hr.example.test/lifecycle/7'], int $status = 201): void
    {
        Http::fake(['hr.example.test/api/connect/v1/work' => fn (HttpRequest $r) => Http::response(['source' => $r['source']] + $answer, $status)]);
    }

    private function approvedProcess(string $tool = 'hr:onboarding'): BusinessProcess
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Taking on staff',
            'steps' => [
                ['title' => 'Welcome the new starter', 'approval' => '0', 'tool' => $tool, 'due_days' => 3],
                ['title' => 'Sign off the first week', 'approval' => '1'],
            ],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    public function test_the_editor_offers_onboarding_and_offboarding_and_keeps_which(): void
    {
        $this->actingAs($this->owner)->get(route('business.processes.create', $this->team))->assertOk()
            ->assertSee('As a task in Dot.Tasks')
            ->assertSee('As an onboarding checklist in Dot.HR')
            ->assertSee('As an offboarding checklist in Dot.HR');

        $process = $this->approvedProcess('hr:offboarding');
        $step = $process->currentVersion->steps[0];

        $this->assertSame('hr', $step['tool']);
        $this->assertSame('offboarding', $step['tool_kind']);
        $this->actingAs($this->owner)->get(route('business.processes.version', [$this->team, $process, $process->currentVersion->number]))
            ->assertOk()->assertSee('Done as an offboarding checklist in Dot.HR');
    }

    public function test_dot_hr_without_a_checklist_kind_is_not_a_choice(): void
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Taking on staff',
            'steps' => [['title' => 'Welcome the new starter', 'approval' => '0', 'tool' => 'hr']],
        ])->assertSessionHasErrors('steps.0.tool');

        $this->assertSame(0, BusinessProcess::count());
    }

    public function test_a_run_must_name_the_person_joining_or_leaving(): void
    {
        $this->fakeHr();
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, null]])
            ->assertSessionHasErrors('assignees.0');
        $this->assertSame(0, ProcessRun::count());
        Http::assertNothingSent();
    }

    public function test_the_order_says_which_checklist_and_the_step_reads_as_one(): void
    {
        $this->fakeHr();
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [$this->starter->id, null]])->assertRedirect();
        $run = ProcessRun::firstOrFail();
        $step = $run->steps()->where('position', 1)->firstOrFail();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://hr.example.test/api/connect/v1/work'
            && $r['kind'] === 'onboarding'
            && $r['assignee'] === (string) $this->starter->uuid
            && $r['source'] === 'infodot:process-step:'.$step->uuid);
        $this->assertSame('onboarding', $step->platform_kind);
        $this->assertSame('open', $step->platform_status);

        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('An onboarding checklist in Dot.HR')
            ->assertSee('https://hr.example.test/lifecycle/7', false);

        $this->postJson(route('api.connect.work-updates'), ['source' => 'infodot:process-step:'.$step->uuid, 'ref' => '7', 'status' => 'done', 'done_by' => (string) $this->owner->uuid],
            ['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'hr'])->assertOk()->assertJson(['changed' => true]);
        $this->assertTrue($step->fresh()->isDone());
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertSee('Finished in Dot.HR by '.$this->owner->name);
    }

    public function test_hrs_refusals_are_shown_in_plain_words(): void
    {
        $this->fakeHr(['error' => 'refused', 'reason' => 'not_on_record'], 422);
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [$this->starter->id, null]])->assertRedirect();
        $run = ProcessRun::firstOrFail();

        $this->assertSame('refused', $run->steps()->where('position', 1)->value('platform_status'));
        $this->actingAs($this->starter)->get(route('business.processes.run', [$this->team, $run]))
            ->assertSee('has no current employee record in Dot.HR, so no checklist was started');
    }
}
