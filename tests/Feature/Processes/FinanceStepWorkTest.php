<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\StepWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Knowledge to execution Phase 3 in Dot.Finance, InfoDot's half (work contract 0.4.2): a step can ask for an expense
 * claim, a sales invoice or a supplier bill in Dot.Finance, the order says which, the step reads as that record, a run
 * cannot send one without naming who does it, and Finance's refusals are shown in plain words.
 */
class FinanceStepWorkTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'finance-test-secret';

    private Team $team;

    private User $owner;

    private User $starter;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true,
            'connect.work_platforms' => ['tasks', 'finance'],
            'ecosystem.service_secrets.finance' => self::SECRET,
            'ecosystem.platforms.finance.url' => 'https://finance.example.test',
            'ecosystem.platforms.tasks.url' => 'https://tasks.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->starter = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->starter, ['role' => 'member']);

        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'finance', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
    }

    /** @param  array<string, mixed>  $answer */
    private function fakeFinance(array $answer = ['ref' => 'request-7', 'status' => 'open', 'url' => 'https://finance.example.test/infodot/work/7'], int $status = 201): void
    {
        Http::fake(['finance.example.test/api/connect/v1/work' => fn (HttpRequest $r) => Http::response(['source' => $r['source']] + $answer, $status)]);
    }

    private function approvedProcess(string $tool = 'finance:expense_claim'): BusinessProcess
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Client visits',
            'steps' => [
                ['title' => 'Claim the visit', 'approval' => '0', 'tool' => $tool, 'due_days' => 3],
                ['title' => 'Sign off the first week', 'approval' => '1'],
            ],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    public function test_the_editor_offers_the_three_records_and_keeps_which(): void
    {
        $this->actingAs($this->owner)->get(route('business.processes.create', $this->team))->assertOk()
            ->assertSee('As an expense claim in Dot.Finance')
            ->assertSee('As a sales invoice in Dot.Finance')
            ->assertSee('As a supplier bill in Dot.Finance');

        $process = $this->approvedProcess('finance:bill');
        $this->assertSame('bill', $process->currentVersion->steps[0]['tool_kind']);
        $this->actingAs($this->owner)->get(route('business.processes.version', [$this->team, $process, $process->currentVersion->number]))
            ->assertOk()->assertSee('Done as a supplier bill in Dot.Finance');
    }

    public function test_a_purchase_request_is_offered_only_when_switched_on_and_goes_as_its_own_kind(): void
    {
        $this->actingAs($this->owner)->get(route('business.processes.create', $this->team))->assertOk()->assertDontSee('As a purchase request in Dot.Finance');
        $this->assertNotContains('finance:purchase_request', StepWork::choiceKeys());

        config(['connect.work_kinds.finance' => ['expense_claim', 'invoice', 'bill', 'purchase_request']]);
        $this->actingAs($this->owner)->get(route('business.processes.create', $this->team))->assertOk()->assertSee('As a purchase request in Dot.Finance');

        $this->fakeFinance();
        $process = $this->approvedProcess('finance:purchase_request');
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, null]])
            ->assertSessionHasErrors(['assignees.0' => 'Choose the person who asks for it: this step starts a purchase request in Dot.Finance.']);
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [$this->starter->id, null]])->assertRedirect();

        Http::assertSent(fn (HttpRequest $r) => $r['kind'] === 'purchase_request');
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, ProcessRun::firstOrFail()]))->assertOk()->assertSee('A purchase request in Dot.Finance');
    }

    public function test_a_run_must_name_who_does_it(): void
    {
        $this->fakeFinance();
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, null]])
            ->assertSessionHasErrors(['assignees.0' => 'Choose the person claiming: this step starts an expense claim in Dot.Finance.']);
        $this->assertSame(0, ProcessRun::count());
        Http::assertNothingSent();
    }

    public function test_the_order_says_which_record_and_the_step_reads_as_one(): void
    {
        $this->fakeFinance();
        $process = $this->approvedProcess('finance:invoice');

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [$this->starter->id, null]])->assertRedirect();
        $run = ProcessRun::firstOrFail();
        $step = $run->steps()->where('position', 1)->firstOrFail();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://finance.example.test/api/connect/v1/work' && $r['kind'] === 'invoice');
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('A sales invoice in Dot.Finance')
            ->assertSee('https://finance.example.test/infodot/work/7', false);
    }

    public function test_finances_refusals_are_shown_in_plain_words(): void
    {
        $this->fakeFinance(['error' => 'refused', 'reason' => 'assignee_not_allowed'], 422);
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [$this->starter->id, null]])->assertRedirect();
        $run = ProcessRun::firstOrFail();

        $this->assertSame('refused', $run->steps()->where('position', 1)->value('platform_status'));
        $this->actingAs($this->starter)->get(route('business.processes.run', [$this->team, $run]))
            ->assertSee('The person this step is given to may not make an expense claim in Dot.Finance, so nothing was made.');
    }
}
