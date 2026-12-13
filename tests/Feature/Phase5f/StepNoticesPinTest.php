<?php

namespace Tests\Feature\Phase5f;

use App\Models\BusinessProcess;
use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\StepNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins StepNotices as it is today, so flush() can be split safely: every branch of the send loop
 * (switched off, skipped for each reason, no address, unreachable with the stop after three, retried statuses with
 * their delays, the signature refusal, given up, refused with the stored error, sent), the exact request, and the
 * morning scan's choice of event, recipient and key.
 */
class StepNoticesPinTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'pin-ingest-secret';

    private const NOW = '2026-12-12 07:35:00';

    private Team $team;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo(self::NOW);
        config([
            'connect.process_notices.enabled' => true,
            'connect.process_notices.secret' => self::SECRET,
            'ecosystem.platforms.notify.url' => 'https://notify.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create(['name' => 'Owner Person']);
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->member = User::factory()->create(['current_team_id' => $this->team->id, 'name' => 'Member Person']);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        PlatformCatalogue::where('key', 'notify')->update(['is_core' => false]);
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'notify', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        $this->answerWith(202, ['status' => 'routed']);
    }

    private function answerWith(int $status, mixed $body = ''): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['notify.example.test/*' => Http::response($body, $status)]);
    }

    /** A run of a one-step process, its step given to the member, with the assigned reminder queued. */
    private function startRun(int $dueDays = 1, string $label = 'Mokoena Traders'): ProcessRun
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Taking on a new client',
            'steps' => [['title' => 'Send the welcome letter', 'due_days' => $dueDays, 'approval' => '0']],
        ])->assertRedirect();
        $process = BusinessProcess::latest('id')->firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['label' => $label, 'assignees' => [$this->member->id]])->assertRedirect();

        return ProcessRun::latest('id')->firstOrFail();
    }

    private function notices(): StepNotices
    {
        return app(StepNotices::class);
    }

    private function notice(): object
    {
        return DB::table('process_notices')->orderBy('id')->first();
    }

    /** Extra pending copies of the first notice, so a flush has more than one row to work through. */
    private function copies(int $count): void
    {
        $row = (array) $this->notice();
        unset($row['id']);
        for ($i = 0; $i < $count; $i++) {
            DB::table('process_notices')->insert(['idempotency_key' => 'copy-'.$i.'-'.Str::random(6)] + $row);
        }
    }

    private function at(int $seconds): string
    {
        return now()->addSeconds($seconds)->toDateTimeString();
    }

    public function test_giving_a_step_queues_one_pending_assigned_notice_with_its_data(): void
    {
        $run = $this->startRun();
        $step = $run->steps()->firstOrFail();

        $row = $this->notice();
        $this->assertSame([StepNotices::ASSIGNED, $this->member->id, 'process-step:'.$step->uuid.':assigned:'.$this->member->id, 'pending', 0], [$row->event, (int) $row->recipient_id, $row->idempotency_key, $row->status, (int) $row->attempts]);
        $this->assertNull($row->next_attempt_at);
        $this->assertSame([
            'process_name' => 'Taking on a new client',
            'step_title' => 'Send the welcome letter',
            'run_label' => 'Mokoena Traders',
            'due_date' => '13 Dec 2026',
            'url' => route('business.processes.run', [$this->team, $run]).'#step-1',
            'assigned_by' => 'Owner Person',
        ], json_decode($row->data, true));
    }

    public function test_assigned_without_a_giver_or_label_leaves_those_out_and_names_the_run_by_its_date(): void
    {
        $run = $this->startRun();
        $run->forceFill(['label' => null])->save();
        $step = $run->steps()->firstOrFail();
        $step->forceFill(['due_on' => null])->save();
        $other = User::factory()->create();

        $this->notices()->assigned($step->fresh(), $other, null);
        $this->notices()->assigned($step->fresh(), $other, null);

        $rows = DB::table('process_notices')->where('recipient_id', $other->id)->get();
        $this->assertCount(1, $rows, 'the same key is queued once');
        $data = json_decode($rows[0]->data, true);
        $this->assertSame(['process_name', 'step_title', 'run_label', 'url'], array_keys($data));
        $this->assertSame('Run of '.$run->created_at->format('j M Y'), $data['run_label']);
    }

    public function test_switched_off_flush_sends_nothing_and_returns_zero(): void
    {
        $this->startRun();
        config(['connect.process_notices.enabled' => false]);

        $this->assertSame(0, $this->notices()->flush());

        Http::assertNothingSent();
        $this->assertSame(['pending', null], [$this->notice()->status, $this->notice()->next_attempt_at]);
    }

    public function test_a_delivered_notice_is_marked_sent_with_the_exact_signed_body(): void
    {
        $this->startRun();
        DB::table('process_notices')->update(['last_error' => 'HTTP 503', 'attempts' => 2]);
        $row = $this->notice();

        $this->assertSame(1, $this->notices()->flush());

        $expected = json_encode([
            'platform' => 'infodot',
            'company_uuid' => (string) $this->team->uuid,
            'event' => StepNotices::ASSIGNED,
            'recipient' => ['email' => $this->member->email, 'user_uuid' => (string) $this->member->uuid],
            'data' => json_decode($row->data, true),
            'idempotency_key' => $row->idempotency_key,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://notify.example.test/api/ingest/events'
            && $r->method() === 'POST'
            && $r->body() === $expected
            && $r->header('X-InfoDot-Timestamp')[0] === (string) now()->timestamp
            && $r->header('X-InfoDot-Signature')[0] === 'sha256='.hash_hmac('sha256', now()->timestamp.'.'.$expected, self::SECRET)
            && $r->hasHeader('Accept', 'application/json'));

        $after = $this->notice();
        $this->assertSame(['sent', self::NOW, null, 2], [$after->status, $after->sent_at, $after->last_error, (int) $after->attempts]);
        $this->assertSame(now()->addMinutes(5)->toDateTimeString(), $after->next_attempt_at, 'the claim time stays');
    }

    /** Owner decision 2026-12-12: no reminder goes to Dot.Notify until the secret is set. Queued ones wait, untouched, and go once it is. */
    public function test_flush_sends_nothing_while_the_secret_is_empty_and_the_reminders_wait(): void
    {
        $this->startRun();
        $before = $this->notice();
        config(['connect.process_notices.secret' => '']);

        $this->assertSame(0, $this->notices()->flush());

        Http::assertNothingSent();
        $this->assertEquals($before, $this->notice(), 'The waiting reminder is left exactly as it was.');

        config(['connect.process_notices.secret' => self::SECRET]);
        $this->assertSame(1, $this->notices()->flush());
        Http::assertSent(fn (HttpRequest $r) => $r->header('X-InfoDot-Signature')[0] === 'sha256='.hash_hmac('sha256', $r->header('X-InfoDot-Timestamp')[0].'.'.$r->body(), self::SECRET));
    }

    public function test_a_finished_step_is_skipped(): void
    {
        $run = $this->startRun();
        $run->steps()->update(['done_at' => now()]);

        $this->assertSame(0, $this->notices()->flush());

        Http::assertNothingSent();
        $this->assertSame(['skipped', null, 0], [$this->notice()->status, $this->notice()->last_error, (int) $this->notice()->attempts]);
    }

    public function test_a_closed_run_is_skipped(): void
    {
        foreach ([ProcessRun::DONE, ProcessRun::CANCELLED] as $status) {
            DB::table('process_notices')->delete();
            ProcessRun::query()->delete();
            BusinessProcess::query()->delete();
            $run = $this->startRun();
            $run->forceFill(['status' => $status])->save();

            $this->notices()->flush();

            $this->assertSame('skipped', $this->notice()->status, $status);
        }
        Http::assertNothingSent();
    }

    public function test_a_recipient_who_left_the_business_or_is_gone_is_skipped(): void
    {
        $this->startRun();
        $this->copies(1);
        $this->team->users()->detach($this->member);
        DB::table('process_notices')->where('id', '>', $this->notice()->id)->update(['recipient_id' => null]);

        $this->notices()->flush();

        Http::assertNothingSent();
        $this->assertSame(['skipped', 'skipped'], DB::table('process_notices')->orderBy('id')->pluck('status')->all());
    }

    public function test_a_skip_is_decided_before_the_address_is_checked(): void
    {
        $run = $this->startRun();
        $run->steps()->update(['done_at' => now()]);
        config(['ecosystem.platforms.notify.url' => 'https://notify.elsewhere.test']);

        $this->notices()->flush();

        $this->assertSame(['skipped', null], [$this->notice()->status, $this->notice()->last_error]);
    }

    public function test_no_trusted_address_retries_in_a_minute(): void
    {
        $this->startRun();
        config(['ecosystem.platforms.notify.url' => 'https://notify.elsewhere.test']);

        $this->assertSame(0, $this->notices()->flush());

        Http::assertNothingSent();
        $row = $this->notice();
        $this->assertSame(['pending', 1, 'no trusted address for Dot.Notify', $this->at(60)], [$row->status, (int) $row->attempts, $row->last_error, $row->next_attempt_at]);
    }

    public function test_429_503_and_server_errors_are_retried_with_doubling_delays_capped_at_an_hour(): void
    {
        $this->startRun();
        $cases = [[429, 0, 60], [503, 1, 120], [500, 2, 240], [502, 5, 1920], [504, 6, 3600], [500, 8, 3600]];

        foreach ($cases as [$status, $attemptsBefore, $delay]) {
            $this->answerWith($status);
            DB::table('process_notices')->update(['status' => 'pending', 'attempts' => $attemptsBefore, 'next_attempt_at' => null]);

            $this->assertSame(0, $this->notices()->flush());

            $row = $this->notice();
            $this->assertSame(['pending', $attemptsBefore + 1, 'HTTP '.$status, $this->at($delay)], [$row->status, (int) $row->attempts, $row->last_error, $row->next_attempt_at], "HTTP $status after $attemptsBefore");
        }
    }

    public function test_a_refused_signature_logs_an_error_and_waits_at_least_an_hour(): void
    {
        $this->startRun();
        $this->answerWith(401, ['error' => 'bad_signature']);
        Log::spy();

        $this->notices()->flush();

        $row = $this->notice();
        $this->assertSame(['pending', 1, 'HTTP 401 (signature refused)', $this->at(3600)], [$row->status, (int) $row->attempts, $row->last_error, $row->next_attempt_at]);
        Log::shouldHaveReceived('error')->with('Dot.Notify refused InfoDot\'s ingest signature for a process reminder.')->once();
    }

    public function test_the_tenth_attempt_gives_up_with_a_warning(): void
    {
        $this->startRun();
        $this->answerWith(503);
        DB::table('process_notices')->update(['attempts' => 9]);
        Log::spy();

        $this->notices()->flush();

        $row = $this->notice();
        $this->assertSame(['failed', 10, 'gave up: HTTP 503'], [$row->status, (int) $row->attempts, $row->last_error]);
        Log::shouldHaveReceived('warning')->with('A process reminder could not be delivered to Dot.Notify and was given up.', ['notice' => $row->id, 'error' => 'HTTP 503'])->once();
    }

    public function test_a_signature_refusal_on_the_tenth_attempt_also_gives_up(): void
    {
        $this->startRun();
        $this->answerWith(401);
        DB::table('process_notices')->update(['attempts' => 9]);

        $this->notices()->flush();

        $this->assertSame(['failed', 'gave up: HTTP 401 (signature refused)'], [$this->notice()->status, $this->notice()->last_error]);
    }

    public function test_other_answers_are_recorded_as_refused_with_the_status_and_the_error_field(): void
    {
        $this->startRun();
        $cases = [
            [422, ['error' => 'recipient_not_member'], 'HTTP 422 recipient_not_member'],
            [403, ['error' => 'not_allowed'], 'HTTP 403 not_allowed'],
            [404, ['message' => 'no error field'], 'HTTP 404 '],
            [400, '', 'HTTP 400 '],
            [302, '', 'HTTP 302 '],
            [409, ['error' => str_repeat('x', 400)], Str::limit('HTTP 409 '.str_repeat('x', 400), 255, '')],
        ];

        foreach ($cases as [$status, $body, $error]) {
            $this->answerWith($status, $body);
            DB::table('process_notices')->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => null, 'last_error' => null]);

            $this->assertSame(0, $this->notices()->flush());

            $row = $this->notice();
            $this->assertSame(['refused', $error, 0], [$row->status, $row->last_error, (int) $row->attempts], "HTTP $status");
        }
        $this->assertSame(255, mb_strlen($this->notice()->last_error));
    }

    public function test_unreachable_is_retried_and_the_third_one_stops_the_flush(): void
    {
        $this->startRun();
        $this->copies(3);
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->assertSame(0, $this->notices()->flush());

        $rows = DB::table('process_notices')->orderBy('id')->get();
        foreach ($rows->take(3) as $row) {
            $this->assertSame(['pending', 1, 'unreachable', $this->at(60)], [$row->status, (int) $row->attempts, $row->last_error, $row->next_attempt_at]);
        }
        $this->assertSame([0, null, null], [(int) $rows[3]->attempts, $rows[3]->last_error, $rows[3]->next_attempt_at], 'the fourth is never claimed');
    }

    public function test_rows_not_yet_due_or_not_pending_are_left_and_the_limit_is_kept(): void
    {
        $this->startRun();
        $this->copies(3);
        $ids = DB::table('process_notices')->orderBy('id')->pluck('id');
        DB::table('process_notices')->where('id', $ids[0])->update(['next_attempt_at' => now()->addSecond()]);
        DB::table('process_notices')->where('id', $ids[1])->update(['status' => 'refused']);

        $this->assertSame(1, $this->notices()->flush(1));

        $this->assertSame(['pending', 'refused', 'sent', 'pending'], DB::table('process_notices')->orderBy('id')->pluck('status')->all());
        Http::assertSentCount(1);
    }

    public function test_a_row_due_exactly_now_is_sent(): void
    {
        $this->startRun();
        DB::table('process_notices')->update(['next_attempt_at' => now()]);

        $this->assertSame(1, $this->notices()->flush());
    }

    public function test_the_morning_scan_queues_due_soon_for_tomorrow_only_with_an_assignee(): void
    {
        $run = $this->startRun(1);
        DB::table('process_notices')->delete();
        $step = $run->steps()->firstOrFail();

        $this->assertSame(1, $this->notices()->queueDue());
        $this->assertSame(0, $this->notices()->queueDue(), 'once');

        $row = $this->notice();
        $this->assertSame([StepNotices::DUE_SOON, $this->member->id, 'process-step:'.$step->uuid.':due_soon:2026-12-13:'.$this->member->id], [$row->event, (int) $row->recipient_id, $row->idempotency_key]);
        $this->assertArrayNotHasKey('assignee_name', json_decode($row->data, true));

        DB::table('process_notices')->delete();
        $step->forceFill(['assignee_id' => null])->save();
        $this->assertSame(0, $this->notices()->queueDue(), 'due tomorrow with nobody on it: nothing');
    }

    public function test_a_step_due_today_is_neither_due_soon_nor_overdue(): void
    {
        $run = $this->startRun(1);
        DB::table('process_notices')->delete();
        $run->steps()->update(['due_on' => today()]);

        $this->assertSame(0, $this->notices()->queueDue());
        $this->assertSame(0, DB::table('process_notices')->count());
    }

    public function test_an_overdue_step_goes_to_its_assignee_with_their_name(): void
    {
        $run = $this->startRun(1);
        DB::table('process_notices')->delete();
        $step = $run->steps()->firstOrFail();
        $step->forceFill(['due_on' => today()->subDays(2)])->save();

        $this->assertSame(1, $this->notices()->queueDue());

        $row = $this->notice();
        $this->assertSame([StepNotices::OVERDUE, $this->member->id, 'process-step:'.$step->uuid.':overdue:2026-12-10:'.$this->member->id], [$row->event, (int) $row->recipient_id, $row->idempotency_key]);
        $this->assertSame(['Member Person', '10 Dec 2026'], [json_decode($row->data, true)['assignee_name'], json_decode($row->data, true)['due_date']]);
    }

    public function test_an_overdue_step_with_nobody_on_it_goes_to_the_process_owner_then_the_business_owner(): void
    {
        $run = $this->startRun(1);
        DB::table('process_notices')->delete();
        $step = $run->steps()->firstOrFail();
        $step->forceFill(['due_on' => today()->subDay(), 'assignee_id' => null])->save();
        $run->process->forceFill(['owner_id' => $this->member->id])->save();

        $this->notices()->queueDue();
        $row = $this->notice();
        $this->assertSame([$this->member->id, 'Nobody yet'], [(int) $row->recipient_id, json_decode($row->data, true)['assignee_name']]);

        DB::table('process_notices')->delete();
        $outsider = User::factory()->create();
        $run->process->forceFill(['owner_id' => $outsider->id])->save();
        $this->notices()->queueDue();
        $this->assertSame($this->owner->id, (int) $this->notice()->recipient_id, 'a process owner outside the business: the business owner');

        DB::table('process_notices')->delete();
        $run->process->forceFill(['owner_id' => null])->save();
        $this->notices()->queueDue();
        $this->assertSame($this->owner->id, (int) $this->notice()->recipient_id);
    }

    public function test_the_morning_scan_leaves_done_steps_closed_runs_and_a_business_without_notify(): void
    {
        $run = $this->startRun(1);
        DB::table('process_notices')->delete();
        $step = $run->steps()->firstOrFail();
        $step->forceFill(['due_on' => today()->subDay()])->save();

        $step->forceFill(['done_at' => now()])->save();
        $this->assertSame(0, $this->notices()->queueDue());

        $step->forceFill(['done_at' => null])->save();
        $run->forceFill(['status' => ProcessRun::DONE])->save();
        $this->assertSame(0, $this->notices()->queueDue());

        $run->forceFill(['status' => ProcessRun::OPEN])->save();
        PlatformEntitlement::query()->delete();
        $this->assertSame(0, $this->notices()->queueDue());
        $this->assertSame(0, DB::table('process_notices')->count());
    }

    public function test_is_on_needs_the_switch_the_secret_and_dot_notify(): void
    {
        $this->assertTrue($this->notices()->isOn($this->team));

        config(['connect.process_notices.secret' => '']);
        $this->assertFalse($this->notices()->isOn($this->team));

        config(['connect.process_notices.secret' => self::SECRET, 'connect.process_notices.enabled' => false]);
        $this->assertFalse($this->notices()->isOn($this->team));

        config(['connect.process_notices.enabled' => true]);
        PlatformEntitlement::query()->delete();
        $this->assertFalse($this->notices()->isOn($this->team->fresh()));
    }

    public function test_the_status_names_and_limit_are_fixed(): void
    {
        $this->assertSame(
            ['process.step_assigned', 'process.step_due_soon', 'process.step_overdue', 'pending', 'sent', 'refused', 'failed', 'skipped', 10],
            [StepNotices::ASSIGNED, StepNotices::DUE_SOON, StepNotices::OVERDUE, StepNotices::PENDING, StepNotices::SENT, StepNotices::REFUSED, StepNotices::FAILED, StepNotices::SKIPPED, StepNotices::MAX_ATTEMPTS],
        );
    }
}
