<?php

namespace Tests\Feature\Joined;

use App\Models\BusinessProcess;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessService;
use App\Services\Processes\StepWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Business Operating System R6: Dot.Finance is asked for a supplier bill only once the purchase is approved, and work sent out names its department. */
class BillAfterApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true, 'connect.work_platforms' => ['finance'], 'ecosystem.service_secrets.finance' => 'finance-test-secret',
            'ecosystem.platforms.finance.url' => 'https://finance.example.test', 'ecosystem.trusted_domains' => ['example.test'],
        ]);
        Http::fake(['finance.example.test/*' => fn (HttpRequest $r) => Http::response(['source' => $r['source'], 'ref' => '7', 'status' => 'open', 'url' => 'https://finance.example.test/infodot/work/7'], 201)]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'finance', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        $this->switch('available');
    }

    private function switch(string $state): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'joined_departments')->update(['state' => $state]);
        $this->app->forgetScopedInstances();
    }

    private function purchase(): ProcessRun
    {
        $service = app(ProcessService::class);
        $process = $service->create($this->team, $this->owner, ['name' => 'Buying equipment', 'steps' => [
            ['title' => 'Approve the purchase', 'role' => null, 'approval' => true],
            ['title' => 'Record the bill', 'role' => null, 'approval' => false, 'tool' => 'finance:bill'],
        ]]);
        $service->approve($process->draft, $this->owner);
        BusinessProcess::query()->update(['department' => 'procurement']);
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, $this->member->id]])->assertRedirect()->assertSessionHasNoErrors();

        return ProcessRun::firstOrFail();
    }

    public function test_the_bill_waits_for_the_approval_and_then_goes(): void
    {
        $run = $this->purchase();
        $this->assertSame(0, app(StepWork::class)->sendWaiting());
        Http::assertNothingSent();
        $this->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertSee('Waits for step 1')->assertSee('Dot.Finance is asked for a supplier bill')->assertDontSee('Sending to Dot.Finance');

        $this->post(route('business.processes.step.done', [$this->team, $run, $run->steps()->where('position', 1)->firstOrFail()]))->assertRedirect();
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r['kind'] === 'bill' && $r['context'] === 'Buying equipment (step 2), Buying and stock');
        $this->assertSame('open', $run->steps()->where('position', 2)->firstOrFail()->platform_status);
    }

    public function test_a_waiting_bill_can_be_given_to_someone_else_and_does_not_hold_up_other_work(): void
    {
        $run = $this->purchase();
        $bill = $run->steps()->where('position', 2)->firstOrFail();
        $this->post(route('business.processes.step.assign', [$this->team, $run, $bill]), ['assignee_id' => $this->owner->id])->assertSessionHasNoErrors();
        $this->assertSame($this->owner->id, $bill->fresh()->assignee_id);

        $run->steps()->create(['uuid' => (string) str()->uuid(), 'position' => 3, 'title' => 'Claim the trip', 'needs_approval' => false, 'platform' => 'finance', 'platform_kind' => 'expense_claim', 'platform_status' => StepWork::SENDING, 'assignee_id' => $this->member->id]);
        $this->assertSame(1, app(StepWork::class)->sendWaiting(1));
    }

    public function test_switched_off_the_bill_goes_at_once_and_names_no_department(): void
    {
        $this->switch('development');
        $this->purchase();
        Http::assertSent(fn (HttpRequest $r) => $r['kind'] === 'bill' && $r['context'] === 'Buying equipment (step 2)');
    }
}
