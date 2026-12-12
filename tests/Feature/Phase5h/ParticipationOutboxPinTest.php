<?php

namespace Tests\Feature\Phase5h;

use App\Models\User;
use App\Services\Participation\ParticipationOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Refactoring Phase 5h: pins ParticipationOutbox (enqueue, forget, waitingFor, flush, prune) exactly as it behaves
 * today, so flush can be split into claim, send and settle steps without changing what is read, sent or stored.
 */
class ParticipationOutboxPinTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-only-phase5h-participation-secret';

    /** @var list<Request> */
    private array $sentRequests = [];

    /** @var (callable(Request): mixed)|null */
    private $answer = null;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'participation.enabled' => true,
            'participation.url' => 'https://memory.test/',
            'participation.secret' => self::SECRET,
        ]);

        Http::preventStrayRequests();
        $this->freezeSecond();
        $this->person = $this->sharer();
    }

    private function outbox(): ParticipationOutbox
    {
        return app(ParticipationOutbox::class);
    }

    private function sharer(bool $sharing = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['share_expertise' => $sharing])->save();

        return $user;
    }

    /** Answer Memory with the given callback, recording each request. Calling it again swaps the answer. */
    private function answerWith(callable $answer): void
    {
        if ($this->answer === null) {
            Http::fake(function (Request $request) {
                $this->sentRequests[] = $request;

                return ($this->answer)($request);
            });
        }

        $this->answer = $answer;
    }

    private function answerStatus(int $status, mixed $body = ['data' => ['ok' => true]]): void
    {
        $this->answerWith(fn () => Http::response($body, $status));
    }

    /** @return array<string, string> */
    private function event(array $overrides = []): array
    {
        return array_merge([
            'event_id' => (string) fake()->uuid(),
            'user_uuid' => (string) $this->person->uuid,
            'occurred_at' => '2026-12-01T08:00:00Z',
            'topic' => 'integrations',
            'kind' => 'accepted',
            'contribution_ref' => 'answer:'.fake()->unique()->numberBetween(1, 999999),
        ], $overrides);
    }

    /** Insert one outbox row directly and return its id. */
    private function queueRow(array $overrides = [], ?array $event = null): int
    {
        $event ??= $this->event();

        return DB::table('participation_outbox')->insertGetId(array_merge([
            'event_id' => $event['event_id'],
            'user_id' => $this->person->id,
            'contribution_ref' => $event['contribution_ref'],
            'topic' => $event['topic'],
            'kind' => $event['kind'],
            'payload' => json_encode($event, JSON_UNESCAPED_SLASHES),
            'attempts' => 0,
            'next_attempt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    private function row(int $id): ?object
    {
        return DB::table('participation_outbox')->where('id', $id)->first();
    }

    private function nextAttemptOf(int $id): Carbon
    {
        return Carbon::parse($this->row($id)->next_attempt_at);
    }

    // ------------------------------------------------------------------ enqueue, forget, waitingFor, prune

    public function test_enqueue_writes_one_due_row_and_the_same_event_id_only_once(): void
    {
        $event = $this->event(['extra' => 'kept in the payload']);

        $this->assertTrue($this->outbox()->enqueue($this->person, $event));
        $this->assertFalse($this->outbox()->enqueue($this->person, $event));

        $rows = DB::table('participation_outbox')->get();
        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame($event['event_id'], $row->event_id);
        $this->assertSame($this->person->id, (int) $row->user_id);
        $this->assertSame($event['contribution_ref'], $row->contribution_ref);
        $this->assertSame('integrations', $row->topic);
        $this->assertSame('accepted', $row->kind);
        $this->assertSame(json_encode($event, JSON_UNESCAPED_SLASHES), $row->payload);
        $this->assertSame(0, (int) $row->attempts);
        $this->assertTrue(Carbon::parse($row->next_attempt_at)->equalTo(now()));
    }

    public function test_forget_removes_every_row_of_the_person_and_waiting_for_counts_unsent_unparked_rows(): void
    {
        $other = $this->sharer();
        $this->queueRow();
        $this->queueRow(['next_attempt_at' => now()->addDay()]);
        $this->queueRow(['sent_at' => now()]);
        $this->queueRow(['failed_at' => now()]);
        $this->queueRow(['user_id' => $other->id]);

        $this->assertSame(2, $this->outbox()->waitingFor($this->person));

        $this->outbox()->forget($this->person);

        $this->assertSame(0, DB::table('participation_outbox')->where('user_id', $this->person->id)->count());
        $this->assertSame(1, DB::table('participation_outbox')->count());
    }

    public function test_prune_removes_only_rows_sent_before_the_cut_off(): void
    {
        $old = $this->queueRow(['sent_at' => now()->subDays(30)->subSecond()]);
        $edge = $this->queueRow(['sent_at' => now()->subDays(30)]);
        $pending = $this->queueRow(['created_at' => now()->subYear()]);
        $parked = $this->queueRow(['failed_at' => now()->subYear()]);

        $this->assertSame(1, $this->outbox()->prune());

        $this->assertNull($this->row($old));
        $this->assertNotNull($this->row($edge));
        $this->assertNotNull($this->row($pending));
        $this->assertNotNull($this->row($parked));
        $this->assertSame(1, $this->outbox()->prune(0));
    }

    // ------------------------------------------------------------------ switches

    public function test_flush_does_nothing_unless_sharing_is_enabled_with_a_url_and_a_secret(): void
    {
        $this->answerStatus(201);
        $id = $this->queueRow();

        foreach ([['participation.enabled' => false], ['participation.enabled' => 'no'], ['participation.url' => ''], ['participation.secret' => null]] as $off) {
            config(array_merge(['participation.enabled' => true, 'participation.url' => 'https://memory.test', 'participation.secret' => self::SECRET], $off));

            $this->assertSame(0, $this->outbox()->flush());
        }

        $this->assertSame([], $this->sentRequests);
        $row = $this->row($id);
        $this->assertSame(0, (int) $row->attempts);
        $this->assertNull($row->last_error);
    }

    public function test_a_person_who_turned_sharing_off_has_the_row_deleted_and_nothing_sent(): void
    {
        $this->answerStatus(201);
        $off = $this->sharer(false);
        $theirs = $this->queueRow(['user_id' => $off->id], $this->event(['user_uuid' => (string) $off->uuid]));
        $mine = $this->queueRow();

        $this->assertSame(1, $this->outbox()->flush());

        $this->assertNull($this->row($theirs));
        $this->assertNotNull($this->row($mine)->sent_at);
        $this->assertCount(1, $this->sentRequests);
    }

    // ------------------------------------------------------------------ which rows are read

    public function test_flush_reads_only_due_unsent_unparked_rows_and_a_row_due_exactly_now_is_due(): void
    {
        $this->answerStatus(201);

        $now = $this->queueRow();
        $future = $this->queueRow(['next_attempt_at' => now()->addSecond()]);
        $this->queueRow(['sent_at' => now()->subMinute()]);
        $this->queueRow(['failed_at' => now()->subMinute()]);

        $this->assertSame(1, $this->outbox()->flush());

        $this->assertCount(1, $this->sentRequests);
        $this->assertNotNull($this->row($now)->sent_at);
        $this->assertNull($this->row($future)->sent_at);
    }

    public function test_flush_sends_in_id_order_and_honours_the_limit(): void
    {
        $this->answerStatus(201);

        $first = $this->queueRow(['next_attempt_at' => now()], $this->event(['topic' => 'first']));
        $second = $this->queueRow(['next_attempt_at' => now()->subHour()], $this->event(['topic' => 'second']));
        $third = $this->queueRow(['next_attempt_at' => now()->subDay()], $this->event(['topic' => 'third']));

        $this->assertSame(2, $this->outbox()->flush(2));

        $this->assertSame(['first', 'second'], array_map(fn (Request $r) => $r['topic'], $this->sentRequests));
        $this->assertNotNull($this->row($first)->sent_at);
        $this->assertNotNull($this->row($second)->sent_at);
        $this->assertNull($this->row($third)->sent_at);
    }

    public function test_the_default_limit_is_fifty(): void
    {
        $this->answerStatus(201);

        for ($i = 0; $i < 51; $i++) {
            $this->queueRow();
        }

        $this->assertSame(50, $this->outbox()->flush());
        $this->assertSame(1, DB::table('participation_outbox')->whereNull('sent_at')->count());
    }

    // ------------------------------------------------------------------ the claim (defect fix: rows were not claimed)

    public function test_the_row_is_claimed_for_five_minutes_while_it_is_being_sent(): void
    {
        $id = $this->queueRow(['updated_at' => now()->subHour()]);
        $seen = null;
        $this->answerWith(function () use ($id, &$seen) {
            $seen = $this->row($id);

            return Http::response(['data' => []], 201);
        });

        $this->outbox()->flush();

        $this->assertTrue(Carbon::parse($seen->next_attempt_at)->equalTo(now()->addMinutes(5)));
        $this->assertTrue(Carbon::parse($seen->updated_at)->equalTo(now()->subHour()));
        $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addMinutes(5)), 'a delivered row keeps the claimed next_attempt_at');
    }

    public function test_a_row_another_flush_delivered_after_it_was_read_is_not_sent_again(): void
    {
        $this->answerStatus(201);
        $id = $this->queueRow();
        $done = false;

        DB::listen(function ($query) use ($id, &$done) {
            if (! $done && str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'participation_outbox') && str_contains($query->sql, 'limit')) {
                $done = true;
                DB::table('participation_outbox')->where('id', $id)->update(['sent_at' => now()->subMinute()]);
            }
        });

        $this->assertSame(0, $this->outbox()->flush());

        $this->assertCount(0, $this->sentRequests);
        $this->assertTrue(Carbon::parse($this->row($id)->sent_at)->equalTo(now()->subMinute()));
    }

    // ------------------------------------------------------------------ what is sent

    public function test_the_request_is_a_signed_post_of_the_six_fields_in_a_fixed_order(): void
    {
        $this->answerStatus(201);
        $event = [
            'kind' => 'verified',
            'extra' => 'never sent',
            'contribution_ref' => 'solution:12',
            'topic' => 'billing-and-payments',
            'occurred_at' => '2026-12-01T08:00:00+00:00',
            'user_uuid' => (string) $this->person->uuid,
            'event_id' => 'evt/1',
        ];
        $this->queueRow([], $event);

        $this->outbox()->flush();

        $this->assertCount(1, $this->sentRequests);
        $request = $this->sentRequests[0];
        $this->assertSame('POST', $request->method());
        $this->assertSame('https://memory.test/api/participation/events', $request->url());
        $expected = '{"event_id":"evt/1","user_uuid":"'.$this->person->uuid.'","occurred_at":"2026-12-01T08:00:00+00:00","topic":"billing-and-payments","kind":"verified","contribution_ref":"solution:12"}';
        $this->assertSame($expected, $request->body());
        $this->assertSame(['application/json'], $request->header('Content-Type'));
        $this->assertSame(['application/json'], $request->header('Accept'));

        $timestamp = $request->header('X-InfoDot-Timestamp')[0];
        $this->assertMatchesRegularExpression('/\A\d+\z/', $timestamp);
        $this->assertLessThanOrEqual(5, abs(time() - (int) $timestamp));
        $this->assertSame('sha256='.hash_hmac('sha256', $timestamp.'.'.$expected, self::SECRET), $request->header('X-InfoDot-Signature')[0]);
        $this->assertSame([], $request->header('Authorization'));
    }

    // ------------------------------------------------------------------ answers

    public function test_a_200_or_201_with_json_marks_the_row_sent_and_clears_the_last_error(): void
    {
        foreach ([200, 201] as $status) {
            DB::table('participation_outbox')->delete();
            $this->answerStatus($status);
            $id = $this->queueRow(['attempts' => 4, 'last_error' => 'unreachable']);

            $this->assertSame(1, $this->outbox()->flush());

            $row = $this->row($id);
            $this->assertTrue(Carbon::parse($row->sent_at)->equalTo(now()));
            $this->assertNull($row->last_error);
            $this->assertNull($row->failed_at);
            $this->assertSame(4, (int) $row->attempts);
        }
    }

    public function test_a_202_or_a_204_counts_as_sent(): void
    {
        foreach ([[202, ['ok' => true]], [204, '']] as [$status, $body]) {
            DB::table('participation_outbox')->delete();
            $this->answerStatus($status, $body);
            $id = $this->queueRow();

            $this->assertSame(1, $this->outbox()->flush(), "status {$status}");
            $this->assertNotNull($this->row($id)->sent_at);
        }
    }

    public function test_a_body_that_is_not_json_is_retried_as_malformed(): void
    {
        foreach ([[200, 'not json']] as [$status, $body]) {
            DB::table('participation_outbox')->delete();
            Log::spy();
            $this->answerStatus($status, $body);
            $id = $this->queueRow();

            $this->assertSame(0, $this->outbox()->flush());

            $row = $this->row($id);
            $this->assertSame('malformed', $row->last_error, "status {$status}");
            $this->assertSame(1, (int) $row->attempts);
            $this->assertNull($row->failed_at);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(30)));
            Log::shouldHaveReceived('warning')->with('participation.upstream_problem', ['operation' => 'event', 'status' => $status, 'code' => $status === 200 ? 'malformed' : 'unknown'])->once();
        }
    }

    public function test_a_404_and_a_409_without_the_conflict_code_are_retried_as_malformed(): void
    {
        foreach ([[404, ['code' => 'not_found']], [409, ['code' => 'other']]] as [$status, $body]) {
            DB::table('participation_outbox')->delete();
            $this->answerStatus($status, $body);
            $id = $this->queueRow();

            $this->outbox()->flush();

            $this->assertSame('malformed', $this->row($id)->last_error, "status {$status}");
            $this->assertNull($this->row($id)->failed_at);
        }
    }

    public function test_server_errors_and_429_are_retried_as_unreachable(): void
    {
        foreach ([500, 503, 429] as $status) {
            DB::table('participation_outbox')->delete();
            $this->answerStatus($status, ['code' => 'busy']);
            $id = $this->queueRow();

            $this->assertSame(0, $this->outbox()->flush());

            $row = $this->row($id);
            $this->assertSame('unreachable', $row->last_error, "status {$status}");
            $this->assertSame(1, (int) $row->attempts);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(30)));
        }
    }

    public function test_the_retry_delay_grows_by_attempt_count_and_settles_at_six_hours(): void
    {
        $this->answerStatus(503);
        $expected = [0 => 30, 1 => 120, 2 => 600, 3 => 1800, 4 => 3600, 5 => 21600, 10 => 21600, 23 => 21600];

        foreach ($expected as $attemptsBefore => $delay) {
            DB::table('participation_outbox')->delete();
            $id = $this->queueRow(['attempts' => $attemptsBefore]);

            $this->outbox()->flush();

            $this->assertSame($attemptsBefore + 1, (int) $this->row($id)->attempts);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds($delay)), "after {$attemptsBefore} attempts the delay is {$delay}");
            $this->assertTrue(Carbon::parse($this->row($id)->updated_at)->equalTo(now()));
        }
    }

    public function test_the_twenty_fifth_failure_gives_up_and_parks_the_row(): void
    {
        $this->answerStatus(503);
        $id = $this->queueRow(['attempts' => 24, 'next_attempt_at' => now()->subMinute()]);

        $this->outbox()->flush();

        $row = $this->row($id);
        $this->assertSame(25, (int) $row->attempts);
        $this->assertSame('gave up: unreachable', $row->last_error);
        $this->assertTrue(Carbon::parse($row->failed_at)->equalTo(now()));
        $this->assertNull($row->sent_at);
        $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addMinutes(5)), 'giving up keeps the claimed next_attempt_at');
    }

    public function test_a_caller_memory_does_not_allow_is_logged_as_that_not_as_a_secret_problem(): void
    {
        Log::spy();
        $this->answerStatus(403, ['code' => 'forbidden_consumer']);
        $id = $this->queueRow();

        $this->assertSame(0, $this->outbox()->flush());

        $row = $this->row($id);
        $this->assertSame('forbidden (InfoDot is not an allowed caller in Dot.Memory)', $row->last_error);
        $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(3600)));
        Log::shouldHaveReceived('error')->with('Dot.Memory does not let InfoDot send participation events: InfoDot is not an allowed caller there.')->once();
        Log::shouldNotHaveReceived('error', ['Dot.Memory refused our signature: the participation secret is wrong or missing on one side.']);
    }

    public function test_a_refused_signature_is_logged_as_an_error_and_retried_no_sooner_than_an_hour(): void
    {
        Log::spy();
        $errors = 0;

        foreach ([[401, ['code' => 'invalid_signature'], 'invalid_signature'], [403, ['code' => 'forbidden'], 'forbidden']] as [$status, $body, $code]) {
            DB::table('participation_outbox')->delete();
            $this->answerStatus($status, $body);
            $id = $this->queueRow();

            $this->assertSame(0, $this->outbox()->flush());

            $row = $this->row($id);
            $this->assertSame('rejected (check the shared secret)', $row->last_error, "status {$status}");
            $this->assertSame(1, (int) $row->attempts);
            $this->assertNull($row->failed_at);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(3600)));
            Log::shouldHaveReceived('error')->with('Dot.Memory refused our signature: the participation secret is wrong or missing on one side.')->times(++$errors);
            Log::shouldHaveReceived('warning')->with('participation.upstream_problem', ['operation' => 'event', 'status' => $status, 'code' => $code])->once();
        }
    }

    public function test_a_refused_signature_after_five_attempts_waits_six_hours_and_gives_up_on_the_last(): void
    {
        $this->answerStatus(401, ['code' => 'invalid_signature']);
        $later = $this->queueRow(['attempts' => 5]);
        $last = $this->queueRow(['attempts' => 24]);

        $this->outbox()->flush();

        $this->assertTrue($this->nextAttemptOf($later)->equalTo(now()->addSeconds(21600)));
        $this->assertSame('gave up: rejected (check the shared secret)', $this->row($last)->last_error);
        $this->assertNotNull($this->row($last)->failed_at);
    }

    public function test_consent_required_and_an_invalid_event_are_parked_with_a_warning_and_no_attempt_counted(): void
    {
        Log::spy();
        $warnings = [];

        foreach ([[403, ['code' => 'consent_required'], 'consent_required'], [422, ['code' => 'invalid_request'], 'invalid_request'], [422, [], 'invalid_request']] as [$status, $body, $reason]) {
            DB::table('participation_outbox')->delete();
            $this->answerStatus($status, $body);
            $id = $this->queueRow(['attempts' => 2, 'next_attempt_at' => now()->subMinute()], $this->event(['kind' => 'verified']));

            $this->assertSame(0, $this->outbox()->flush());

            $row = $this->row($id);
            $this->assertSame($reason, $row->last_error, "status {$status}");
            $this->assertSame(2, (int) $row->attempts);
            $this->assertTrue(Carbon::parse($row->failed_at)->equalTo(now()));
            $this->assertNull($row->sent_at);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addMinutes(5)), 'a parked row keeps the claimed next_attempt_at');
            $warnings[$reason] = ($warnings[$reason] ?? 0) + 1;
            Log::shouldHaveReceived('warning')->with('participation.event_refused', ['reason' => $reason, 'kind' => 'verified'])->times($warnings[$reason]);
        }
    }

    public function test_a_conflict_on_the_event_id_counts_as_delivered(): void
    {
        $this->answerStatus(409, ['code' => 'event_conflict']);
        $id = $this->queueRow(['attempts' => 3, 'last_error' => 'unreachable']);

        $this->assertSame(1, $this->outbox()->flush());

        $row = $this->row($id);
        $this->assertTrue(Carbon::parse($row->sent_at)->equalTo(now()));
        $this->assertNull($row->last_error);
        $this->assertNull($row->failed_at);
    }

    public function test_once_memory_is_unreachable_the_rest_fail_fast_and_the_third_stops_the_run(): void
    {
        $this->answerWith(fn () => throw new ConnectionException('down'));
        $ids = [$this->queueRow(), $this->queueRow(), $this->queueRow(), $this->queueRow()];

        $this->assertSame(0, $this->outbox()->flush());

        $this->assertCount(1, $this->sentRequests, 'after the first connection error the client sends nothing more this run');
        foreach (array_slice($ids, 0, 3) as $id) {
            $this->assertSame('unreachable', $this->row($id)->last_error);
            $this->assertSame(1, (int) $this->row($id)->attempts);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(30)));
        }
        $this->assertSame(0, (int) $this->row($ids[3])->attempts);
        $this->assertNull($this->row($ids[3])->last_error);
    }

    public function test_three_server_errors_stop_the_run_even_with_a_success_between(): void
    {
        $answers = [503, 201, 500, 429, 201];
        $this->answerWith(function () use (&$answers) {
            $status = array_shift($answers);

            return Http::response($status === 201 ? ['data' => []] : ['code' => 'busy'], $status);
        });
        $ids = [$this->queueRow(), $this->queueRow(), $this->queueRow(), $this->queueRow(), $this->queueRow()];

        $this->assertSame(1, $this->outbox()->flush());

        $this->assertCount(4, $this->sentRequests);
        $this->assertNotNull($this->row($ids[1])->sent_at);
        $this->assertSame('unreachable', $this->row($ids[3])->last_error);
        $this->assertSame(0, (int) $this->row($ids[4])->attempts);
        $this->assertNull($this->row($ids[4])->sent_at);
    }

    // ------------------------------------------------------------------ ordering per person and contribution

    public function test_a_later_event_waits_while_an_earlier_one_for_the_same_person_and_contribution_is_undelivered(): void
    {
        $this->answerStatus(201);
        $other = $this->sharer();

        $earlier = $this->queueRow(['next_attempt_at' => now()->addHour()], $this->event(['contribution_ref' => 'answer:7', 'topic' => 'a']));
        $later = $this->queueRow([], $this->event(['contribution_ref' => 'answer:7', 'topic' => 'b']));
        $otherPerson = $this->queueRow(['user_id' => $other->id], $this->event(['contribution_ref' => 'answer:7', 'topic' => 'c', 'user_uuid' => (string) $other->uuid]));
        $otherRef = $this->queueRow([], $this->event(['contribution_ref' => 'answer:8', 'topic' => 'd']));

        $this->assertSame(2, $this->outbox()->flush());

        $this->assertNull($this->row($later)->sent_at, 'an earlier event that is not yet due still holds the later one back');
        $this->assertSame(0, (int) $this->row($later)->attempts);
        $this->assertNotNull($this->row($otherPerson)->sent_at);
        $this->assertNotNull($this->row($otherRef)->sent_at);
        $this->assertNull($this->row($earlier)->sent_at);
    }

    public function test_an_earlier_event_that_was_sent_or_parked_no_longer_holds_a_later_one_back(): void
    {
        $this->answerStatus(201);

        $this->queueRow(['sent_at' => now()->subMinute()], $this->event(['contribution_ref' => 'answer:7']));
        $this->queueRow(['failed_at' => now()->subMinute()], $this->event(['contribution_ref' => 'answer:7']));
        $later = $this->queueRow([], $this->event(['contribution_ref' => 'answer:7']));

        $this->assertSame(1, $this->outbox()->flush());
        $this->assertNotNull($this->row($later)->sent_at);
    }

    public function test_an_earlier_event_failing_in_the_same_run_holds_back_the_later_one(): void
    {
        $this->answerStatus(503, ['code' => 'busy']);

        $first = $this->queueRow([], $this->event(['contribution_ref' => 'answer:7']));
        $second = $this->queueRow([], $this->event(['contribution_ref' => 'answer:7']));

        $this->outbox()->flush();

        $this->assertCount(1, $this->sentRequests);
        $this->assertSame(1, (int) $this->row($first)->attempts);
        $this->assertSame(0, (int) $this->row($second)->attempts);
    }

    public function test_a_waiting_event_is_checked_before_the_sharing_switch_so_it_is_kept_not_deleted(): void
    {
        $this->answerStatus(201);
        $off = $this->sharer(false);

        $this->queueRow(['user_id' => $off->id, 'next_attempt_at' => now()->addHour()], $this->event(['contribution_ref' => 'answer:9']));
        $waiting = $this->queueRow(['user_id' => $off->id], $this->event(['contribution_ref' => 'answer:9']));

        $this->assertSame(0, $this->outbox()->flush());

        $this->assertNotNull($this->row($waiting));
        $this->assertSame([], $this->sentRequests);
    }

    /** Defect fix: each row is claimed before it is sent, so a second run that overlaps the first does not send the same event again. */
    public function test_an_overlapping_run_does_not_send_a_row_the_first_run_is_sending(): void
    {
        $nested = false;
        $this->answerWith(function () use (&$nested) {
            if (! $nested) {
                $nested = true;
                $this->outbox()->flush(); // a second run starts while the first is still waiting for Memory
            }

            return Http::response(['data' => ['ok' => true]], 200);
        });
        $this->queueRow();

        $this->outbox()->flush();

        $this->assertCount(1, $this->sentRequests, 'The event went to Memory once.');
        $this->assertSame(1, DB::table('participation_outbox')->whereNotNull('sent_at')->count());
    }
}
