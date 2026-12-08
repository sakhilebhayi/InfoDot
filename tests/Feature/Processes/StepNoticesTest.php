<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\StepNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Knowledge to execution Phase 3 (Dot.Notify), InfoDot's half: a step given to someone, due tomorrow or overdue is
 * asked of Dot.Notify once, signed with InfoDot's ingest secret, for a business that holds Dot.Notify; a step done in
 * Dot.Tasks is left to Tasks; failures are retried, and nothing goes out when the switch is off.
 */
class StepNoticesTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'infodot-ingest-secret-for-tests';

    private Team $team;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.process_notices.enabled' => true,
            'connect.process_notices.secret' => self::SECRET,
            'ecosystem.platforms.notify.url' => 'https://notify.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        PlatformCatalogue::where('key', 'notify')->update(['is_core' => false]);
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'notify', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        Http::fake(['notify.example.test/*' => Http::response(['id' => 1, 'status' => 'routed'], 202)]);
    }

    private function startRun(int $dueDays = 1): ProcessRun
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Taking on a new client',
            'steps' => [['title' => 'Send the welcome letter', 'instructions' => 'Private working notes', 'due_days' => $dueDays, 'approval' => '0']],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['label' => 'Mokoena Traders', 'assignees' => [$this->member->id]])->assertRedirect();

        return ProcessRun::firstOrFail();
    }

    public function test_giving_a_step_asks_dot_notify_once_signed_and_without_the_instructions(): void
    {
        $run = $this->startRun();
        $this->artisan('processes:sync-work')->assertSuccessful();
        $this->artisan('processes:sync-work')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $r) use ($run) {
            $ts = $r->header('X-InfoDot-Timestamp')[0];

            return $r->url() === 'https://notify.example.test/api/ingest/events'
                && $r->header('X-InfoDot-Signature')[0] === 'sha256='.hash_hmac('sha256', $ts.'.'.$r->body(), self::SECRET)
                && $r['platform'] === 'infodot'
                && $r['event'] === StepNotices::ASSIGNED
                && $r['company_uuid'] === (string) $this->team->uuid
                && $r['recipient'] === ['email' => $this->member->email, 'user_uuid' => (string) $this->member->uuid]
                && $r['data']['step_title'] === 'Send the welcome letter'
                && $r['data']['run_label'] === 'Mokoena Traders'
                && $r['data']['assigned_by'] === $this->owner->name
                && str_ends_with($r['data']['url'], '/runs/'.$run->uuid.'#step-1')
                && ! str_contains($r->body(), 'Private working notes');
        });
        $this->assertSame('sent', DB::table('process_notices')->value('status'));
    }

    public function test_the_morning_scan_reminds_once_the_day_before_and_once_when_overdue(): void
    {
        $this->startRun(1);
        DB::table('process_notices')->delete();

        $this->artisan('business:process-reviews')->assertSuccessful();
        $this->artisan('business:process-reviews')->assertSuccessful();
        $this->assertSame([StepNotices::DUE_SOON], DB::table('process_notices')->pluck('event')->all());

        Carbon::setTestNow(now()->addDays(3));
        $this->artisan('business:process-reviews')->assertSuccessful();
        $this->artisan('business:process-reviews')->assertSuccessful();
        $this->assertSame(1, DB::table('process_notices')->where('event', StepNotices::OVERDUE)->count());
        Carbon::setTestNow();
    }

    public function test_a_step_finished_before_the_reminder_went_is_not_reminded(): void
    {
        $run = $this->startRun();
        $step = $run->steps()->firstOrFail();
        $this->actingAs($this->member)->post(route('business.processes.step.done', [$this->team, $run, $step]))->assertRedirect();

        $this->artisan('processes:sync-work')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame('skipped', DB::table('process_notices')->value('status'));
    }

    public function test_dot_notify_down_is_tried_again_later_and_a_refusal_is_recorded(): void
    {
        Http::swap(new Factory);
        Http::fake(['notify.example.test/*' => Http::sequence()->push('', 503)->push(['error' => 'recipient_not_member'], 422)]);
        $this->startRun();

        $this->artisan('processes:sync-work')->assertSuccessful();
        $row = DB::table('process_notices')->first();
        $this->assertSame('pending', $row->status);
        $this->assertSame(1, $row->attempts);

        DB::table('process_notices')->update(['next_attempt_at' => now()->subMinute()]);
        $this->artisan('processes:sync-work')->assertSuccessful();
        $row = DB::table('process_notices')->first();
        $this->assertSame('refused', $row->status);
        $this->assertStringContainsString('recipient_not_member', $row->last_error);
    }

    public function test_nothing_is_asked_when_switched_off_or_the_business_has_no_dot_notify(): void
    {
        config(['connect.process_notices.enabled' => false]);
        $this->startRun();
        $this->assertSame(0, DB::table('process_notices')->count());

        config(['connect.process_notices.enabled' => true]);
        PlatformEntitlement::query()->delete();
        $this->artisan('business:process-reviews')->assertSuccessful();
        $this->assertSame(0, DB::table('process_notices')->count());
        Http::assertNothingSent();
    }

    public function test_a_step_done_in_dot_tasks_is_left_to_tasks(): void
    {
        config(['connect.enabled' => true, 'connect.work_platforms' => ['tasks'], 'ecosystem.platforms.tasks.url' => 'https://tasks.example.test']);
        Http::swap(new Factory);
        Http::fake([
            'tasks.example.test/*' => fn (HttpRequest $r) => Http::response(['source' => $r['source'], 'ref' => '1', 'status' => 'open', 'url' => null], 201),
            'notify.example.test/*' => Http::response(['status' => 'routed'], 202),
        ]);
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Taking on a new client',
            'steps' => [['title' => 'Send the welcome letter', 'due_days' => 1, 'approval' => '0', 'tool' => 'tasks']],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [$this->member->id]])->assertRedirect();
        $this->artisan('business:process-reviews')->assertSuccessful();

        $this->assertSame(0, DB::table('process_notices')->count());
    }
}
