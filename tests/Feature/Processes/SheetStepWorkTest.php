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
 * Actionable workflows W2, InfoDot's half (work contract 0.4.2): a step can be done as a workbook in Dot.Sheet, made from
 * the step or one of its business blueprints; it need not be given to anyone, the order says which blueprint, and
 * Dot.Sheet ticks the step when the workbook is marked final or approved.
 */
class SheetStepWorkTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sheet-test-secret';

    private Team $team;

    private User $owner;

    private User $starter;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true,
            'connect.work_platforms' => ['tasks', 'sheet'],
            'ecosystem.service_secrets.sheet' => self::SECRET,
            'ecosystem.platforms.sheet.url' => 'https://sheet.example.test',
            'ecosystem.platforms.tasks.url' => 'https://tasks.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->starter = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->starter, ['role' => 'member']);

        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'sheet', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
    }

    /** @param  array<string, mixed>  $answer */
    private function fakeSheet(array $answer = ['ref' => 'wb-7', 'status' => 'open', 'url' => 'https://sheet.example.test/spreadsheets/7'], int $status = 201): void
    {
        Http::fake(['sheet.example.test/api/connect/v1/work' => fn (HttpRequest $r) => Http::response(['source' => $r['source']] + $answer, $status)]);
    }

    private function approvedProcess(string $tool = 'sheet:cash-flow'): BusinessProcess
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Closing the month',
            'steps' => [
                ['title' => 'Update the cash flow', 'approval' => '0', 'tool' => $tool, 'due_days' => 3],
                ['title' => 'Check it with the owner', 'approval' => '1'],
            ],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    public function test_the_editor_offers_a_workbook_and_the_business_blueprints(): void
    {
        $this->actingAs($this->owner)->get(route('business.processes.create', $this->team))->assertOk()
            ->assertSee('As a workbook in Dot.Sheet')
            ->assertSee('As a cash flow workbook in Dot.Sheet')
            ->assertSee('As a leave tracker in Dot.Sheet')
            ->assertDontSee('As a task tracker in Dot.Sheet');
    }

    public function test_a_run_needs_nobody_named_and_the_order_says_which_template(): void
    {
        $this->fakeSheet();
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, null]])
            ->assertSessionHasNoErrors()->assertRedirect();
        $run = ProcessRun::firstOrFail();
        $step = $run->steps()->where('position', 1)->firstOrFail();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://sheet.example.test/api/connect/v1/work'
            && $r['kind'] === 'cash-flow'
            && $r['source'] === 'infodot:process-step:'.$step->uuid);
        $this->assertSame('open', $step->platform_status);

        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('A cash flow workbook in Dot.Sheet')
            ->assertSee('https://sheet.example.test/spreadsheets/7', false);

        $this->postJson(route('api.connect.work-updates'), ['source' => 'infodot:process-step:'.$step->uuid, 'ref' => 'wb-7', 'status' => 'done', 'done_by' => (string) $this->owner->uuid],
            ['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'sheet'])->assertOk()->assertJson(['changed' => true]);
        $this->assertTrue($step->fresh()->isDone());
    }

    public function test_a_workbook_needs_nobody_named(): void
    {
        $this->assertFalse(StepWork::needsPerson('workbook'));
        $this->assertFalse(StepWork::needsPerson('cash-flow'));
    }

    public function test_sheets_refusals_are_shown_in_plain_words(): void
    {
        $this->fakeSheet(['error' => 'refused', 'reason' => 'not_allowed'], 422);
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, null]])->assertRedirect();

        $this->assertSame('refused', ProcessRun::firstOrFail()->steps()->where('position', 1)->value('platform_status'));
    }
}
