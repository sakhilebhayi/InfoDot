<?php

namespace Tests\Feature\Phase5h;

use App\Models\Team;
use App\Models\User;
use App\Services\Connect\EventOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Passport\Passport;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Tests\TestCase;

/**
 * Refactoring Phase 5h: pins EventOutbox (record, subscribers, flush, retry, flushAfterResponse) exactly as it behaves
 * today, so flush can be split into claim, send and settle steps without changing what is read, sent or stored.
 */
class EventOutboxPinTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<Request> */
    private array $sentRequests = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'connect.enabled' => true,
            'connect.event_platforms' => ['files', 'forms', 'hr'],
            'ecosystem.trusted_domains' => ['infodot.co.za'],
            'ecosystem.allow_insecure_handoff' => false,
            'ecosystem.platforms.files.url' => 'https://files.infodot.co.za',
            'ecosystem.platforms.forms.url' => 'https://forms.infodot.co.za',
            'ecosystem.platforms.hr.url' => 'https://hr.infodot.co.za',
        ]);

        Http::preventStrayRequests();
        $this->freezeSecond();
    }

    private function outbox(): EventOutbox
    {
        return app(EventOutbox::class);
    }

    /** @var (callable(Request): mixed)|null */
    private $answer = null;

    /** Answer every platform with the given callback, recording each request. Calling it again swaps the answer. */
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

    private function answerStatus(int $status): void
    {
        $this->answerWith(fn () => Http::response($status >= 200 && $status < 300 ? ['ok' => true] : '', $status));
    }

    /** Insert one outbox row directly and return its id. */
    private function queueRow(array $overrides = []): int
    {
        return DB::table('connect_outbox')->insertGetId(array_merge([
            'event_id' => (string) fake()->uuid(),
            'platform_key' => 'forms',
            'type' => EventOutbox::COMPANY_UPDATED,
            'order_key' => (string) fake()->uuid(),
            'payload' => '{"id":"x","type":"company.updated"}',
            'attempts' => 0,
            'next_attempt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    private function row(int $id): object
    {
        return DB::table('connect_outbox')->where('id', $id)->first();
    }

    private function nextAttemptOf(int $id): Carbon
    {
        return Carbon::parse($this->row($id)->next_attempt_at);
    }

    // ------------------------------------------------------------------ record

    public function test_record_returns_null_and_writes_nothing_while_connect_is_off(): void
    {
        $team = Team::factory()->create(['personal_team' => false]);
        DB::table('connect_outbox')->delete();
        config(['connect.enabled' => false]);

        $this->assertNull($this->outbox()->record(EventOutbox::COMPANY_UPDATED, $team, null, ['name' => 'X']));
        $this->assertSame(0, DB::table('connect_outbox')->count());
    }

    public function test_record_returns_null_for_a_personal_workspace_for_no_subject_and_for_no_subscriber(): void
    {
        $personal = Team::factory()->create(['personal_team' => true]);
        $company = Team::factory()->create(['personal_team' => false]);
        DB::table('connect_outbox')->delete();

        $this->assertNull($this->outbox()->record(EventOutbox::COMPANY_UPDATED, $personal, null));
        $this->assertNull($this->outbox()->record(EventOutbox::ACTIVE_BUSINESS_CHANGED, null, null));

        config(['connect.event_platforms' => []]);
        $this->assertNull($this->outbox()->record(EventOutbox::COMPANY_UPDATED, $company, null));

        $this->assertSame(0, DB::table('connect_outbox')->count());
    }

    public function test_record_writes_one_due_row_per_platform_with_one_shared_envelope(): void
    {
        config(['connect.event_platforms' => ['files']]);
        $company = Team::factory()->create(['personal_team' => false]);
        $person = User::factory()->create();
        DB::table('connect_outbox')->delete();

        $id = $this->outbox()->record(EventOutbox::MEMBER_ADDED, $company, $person, ['role' => 'editor']);

        $rows = DB::table('connect_outbox')->get();
        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame($id, $row->event_id);
        $this->assertSame('files', $row->platform_key);
        $this->assertSame('member.added', $row->type);
        $this->assertSame($company->uuid, $row->order_key);
        $this->assertSame(0, (int) $row->attempts);
        $this->assertTrue(Carbon::parse($row->next_attempt_at)->equalTo(now()));
        $this->assertNull($row->sent_at);
        $this->assertNull($row->failed_at);

        $envelope = json_decode($row->payload, true);
        $this->assertSame(['id', 'type', 'version', 'sequence', 'company_uuid', 'person_uuid', 'occurred_at', 'data'], array_keys($envelope));
        $this->assertSame($id, $envelope['id']);
        $this->assertSame(1, $envelope['version']);
        $this->assertSame($company->uuid, $envelope['company_uuid']);
        $this->assertSame($person->uuid, $envelope['person_uuid']);
        $this->assertSame(now()->toIso8601String(), $envelope['occurred_at']);
        $this->assertSame(['role' => 'editor'], $envelope['data']);
    }

    public function test_record_about_a_person_only_is_ordered_by_the_person_and_empty_data_is_an_object(): void
    {
        config(['connect.event_platforms' => ['files']]);
        $person = User::factory()->create();
        DB::table('connect_outbox')->delete();

        $this->outbox()->record(EventOutbox::ACTIVE_BUSINESS_CHANGED, null, $person);

        $row = DB::table('connect_outbox')->first();
        $this->assertSame($person->uuid, $row->order_key);
        $this->assertStringContainsString('"company_uuid":null', $row->payload);
        $this->assertStringEndsWith('"data":{}}', $row->payload);
    }

    public function test_subscribers_drop_infodot_internal_inactive_unknown_and_untrusted_platforms(): void
    {
        config([
            'connect.event_platforms' => ['files', 'files', 'infodot', 'memory', 'nonsense', 'forms', 'hr'],
            'ecosystem.platforms.forms.active' => false,
            'ecosystem.platforms.hr.url' => 'https://hr.example.com',
        ]);

        $this->assertSame(['files'], $this->outbox()->subscribers());
    }

    // ------------------------------------------------------------------ which rows are read

    public function test_flush_reads_only_due_unsent_unparked_rows_and_a_row_due_exactly_now_is_due(): void
    {
        $this->answerStatus(200);

        $now = $this->queueRow(['payload' => '{"n":"now"}']);
        $this->queueRow(['payload' => '{"n":"future"}', 'next_attempt_at' => now()->addSecond()]);
        $this->queueRow(['payload' => '{"n":"sent"}', 'sent_at' => now()->subMinute()]);
        $this->queueRow(['payload' => '{"n":"parked"}', 'failed_at' => now()->subMinute()]);
        $this->queueRow(['payload' => '{"n":"null"}', 'next_attempt_at' => null]);

        $this->assertSame(1, $this->outbox()->flush());

        $this->assertCount(1, $this->sentRequests);
        $this->assertSame('{"n":"now"}', $this->sentRequests[0]->body());
        $this->assertNotNull($this->row($now)->sent_at);
    }

    public function test_flush_sends_in_id_order_and_honours_the_limit(): void
    {
        $this->answerStatus(200);

        $first = $this->queueRow(['payload' => '{"n":1}', 'next_attempt_at' => now()]);
        $second = $this->queueRow(['payload' => '{"n":2}', 'next_attempt_at' => now()->subHour()]);
        $third = $this->queueRow(['payload' => '{"n":3}', 'next_attempt_at' => now()->subDay()]);

        $this->assertSame(2, $this->outbox()->flush(2));

        $this->assertSame(['{"n":1}', '{"n":2}'], array_map(fn (Request $r) => $r->body(), $this->sentRequests));
        $this->assertNotNull($this->row($first)->sent_at);
        $this->assertNotNull($this->row($second)->sent_at);
        $this->assertNull($this->row($third)->sent_at);
    }

    public function test_the_default_limit_is_fifty(): void
    {
        $this->answerStatus(200);

        for ($i = 0; $i < 51; $i++) {
            $this->queueRow();
        }

        $this->assertSame(50, $this->outbox()->flush());
        $this->assertSame(1, DB::table('connect_outbox')->whereNull('sent_at')->count());
    }

    // ------------------------------------------------------------------ the claim

    public function test_the_row_is_claimed_for_five_minutes_while_it_is_being_sent(): void
    {
        $id = $this->queueRow(['updated_at' => now()->subHour()]);
        $seen = null;
        $this->answerWith(function () use ($id, &$seen) {
            $seen = $this->row($id);

            return Http::response(['ok' => true]);
        });

        $this->outbox()->flush();

        $this->assertTrue(Carbon::parse($seen->next_attempt_at)->equalTo(now()->addMinutes(5)));
        $this->assertTrue(Carbon::parse($seen->updated_at)->equalTo(now()->subHour()), 'the claim does not touch updated_at');
        $this->assertSame(0, (int) $seen->attempts);

        // A delivered row keeps the claimed next_attempt_at.
        $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addMinutes(5)));
        $this->assertTrue(Carbon::parse($this->row($id)->updated_at)->equalTo(now()));
    }

    public function test_a_row_another_flush_claimed_after_it_was_read_is_skipped(): void
    {
        $this->answerStatus(200);
        $id = $this->queueRow();
        $claimedElsewhere = now()->addMinutes(5);
        $done = false;

        DB::listen(function ($query) use ($id, $claimedElsewhere, &$done) {
            if (! $done && str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'connect_outbox') && str_contains($query->sql, 'limit')) {
                $done = true;
                DB::table('connect_outbox')->where('id', $id)->update(['next_attempt_at' => $claimedElsewhere]);
            }
        });

        $this->assertSame(0, $this->outbox()->flush());

        $this->assertSame([], $this->sentRequests);
        $row = $this->row($id);
        $this->assertSame(0, (int) $row->attempts);
        $this->assertNull($row->sent_at);
        $this->assertNull($row->last_error);
        $this->assertTrue(Carbon::parse($row->next_attempt_at)->equalTo($claimedElsewhere));
    }

    // ------------------------------------------------------------------ what is sent

    public function test_the_request_is_a_post_of_the_stored_payload_byte_for_byte_with_a_service_token(): void
    {
        config(['ecosystem.platforms.forms.url' => 'https://Forms.InfoDot.co.za./ignored/path?q=1']);
        $payload = '{"id":"e1", "type":"company.updated","data":{"name":"Café \/ Bar"}}';
        $this->queueRow(['payload' => $payload]);
        $this->answerStatus(200);

        $this->outbox()->flush();

        $this->assertCount(1, $this->sentRequests);
        $request = $this->sentRequests[0];
        $this->assertSame('POST', $request->method());
        $this->assertSame('https://forms.infodot.co.za/api/connect/v1/events', $request->url());
        $this->assertSame($payload, $request->body());
        $this->assertSame(['application/json'], $request->header('Content-Type'));
        $this->assertSame(['application/json'], $request->header('Accept'));

        $authorization = $request->header('Authorization')[0];
        $this->assertStringStartsWith('Bearer ', $authorization);
        $config = Configuration::forAsymmetricSigner(new Sha256, InMemory::file(Passport::keyPath('oauth-private.key')), InMemory::file(Passport::keyPath('oauth-public.key')));
        $token = $config->parser()->parse(substr($authorization, 7));
        $this->assertTrue($config->validator()->validate($token, new SignedWith($config->signer(), $config->verificationKey())));
        $this->assertSame(['forms'], $token->claims()->get('aud'));
        $this->assertSame('platform:infodot', $token->claims()->get('sub'));
        $this->assertSame('infodot', $token->claims()->get('azp'));
        $this->assertSame('service', $token->claims()->get('use'));
        $this->assertSame('events.deliver', $token->claims()->get('scope'));
    }

    /** Defect fix: nothing queued goes out while Connect is switched off; it is held, not dropped, and goes once Connect is on again. */
    public function test_flush_holds_queued_events_while_connect_is_switched_off(): void
    {
        config(['connect.enabled' => false]);
        $this->answerStatus(200);
        $id = $this->queueRow();

        $this->assertSame(0, $this->outbox()->flush());
        $this->assertCount(0, $this->sentRequests);
        $this->assertNull($this->row($id)->sent_at);
        $this->assertNull($this->row($id)->failed_at);

        config(['connect.enabled' => true]);
        $this->assertSame(1, $this->outbox()->flush());
        $this->assertCount(1, $this->sentRequests);
    }

    /** Defect fix: a platform taken off the list is not sent to; its queued events are held, and go if it is listed again. */
    public function test_flush_holds_queued_events_for_a_platform_taken_off_the_list(): void
    {
        config(['connect.event_platforms' => ['files']]);
        $this->answerStatus(200);
        $id = $this->queueRow(['platform_key' => 'forms']);

        $this->assertSame(0, $this->outbox()->flush());
        $this->assertCount(0, $this->sentRequests);
        $this->assertNull($this->row($id)->sent_at);
        $this->assertNull($this->row($id)->failed_at);
        $this->assertSame(0, (int) $this->row($id)->attempts);

        config(['connect.event_platforms' => ['files', 'forms']]);
        $this->assertSame(1, $this->outbox()->flush());
    }

    // ------------------------------------------------------------------ answers

    public function test_a_successful_answer_marks_the_row_sent_and_clears_the_last_error(): void
    {
        $this->answerStatus(204);
        $id = $this->queueRow(['attempts' => 4, 'last_error' => 'HTTP 503']);

        $this->assertSame(1, $this->outbox()->flush());

        $row = $this->row($id);
        $this->assertTrue(Carbon::parse($row->sent_at)->equalTo(now()));
        $this->assertNull($row->last_error);
        $this->assertNull($row->failed_at);
        $this->assertSame(4, (int) $row->attempts, 'success leaves the attempt count as it was');
    }

    public function test_server_errors_and_409_425_429_are_retried_with_the_status_as_last_error(): void
    {
        foreach ([500, 502, 503, 409, 425, 429] as $status) {
            DB::table('connect_outbox')->delete();
            $this->answerStatus($status);
            $id = $this->queueRow();

            $this->assertSame(0, $this->outbox()->flush());

            $row = $this->row($id);
            $this->assertSame(1, (int) $row->attempts, "status {$status}");
            $this->assertSame('HTTP '.$status, $row->last_error);
            $this->assertNull($row->failed_at);
            $this->assertNull($row->sent_at);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(30)), "status {$status}");
        }
    }

    public function test_the_retry_delay_grows_by_attempt_count_and_settles_at_six_hours(): void
    {
        $this->answerStatus(503);
        $expected = [0 => 30, 1 => 120, 2 => 600, 3 => 1800, 4 => 3600, 5 => 21600, 10 => 21600, 23 => 21600];

        foreach ($expected as $attemptsBefore => $delay) {
            DB::table('connect_outbox')->delete();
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
        $id = $this->queueRow(['attempts' => 24]);

        $this->outbox()->flush();

        $row = $this->row($id);
        $this->assertSame(25, (int) $row->attempts);
        $this->assertSame('gave up: HTTP 503', $row->last_error);
        $this->assertTrue(Carbon::parse($row->failed_at)->equalTo(now()));
        $this->assertNull($row->sent_at);
        // next_attempt_at keeps the claim.
        $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addMinutes(5)));
    }

    public function test_a_refused_token_is_logged_as_an_error_and_retried_no_sooner_than_an_hour(): void
    {
        foreach ([401, 403] as $status) {
            DB::table('connect_outbox')->delete();
            Log::spy();
            $this->answerStatus($status);
            $id = $this->queueRow(['platform_key' => 'hr']);

            $this->assertSame(0, $this->outbox()->flush());

            $row = $this->row($id);
            $this->assertSame(1, (int) $row->attempts);
            $this->assertSame('HTTP '.$status.' (the platform refused the token)', $row->last_error);
            $this->assertNull($row->failed_at);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(3600)));
            Log::shouldHaveReceived('error')->with('A platform refused a Connect event: it does not accept our token.', ['platform' => 'hr', 'status' => $status])->once();
        }
    }

    public function test_a_refused_token_after_five_attempts_waits_the_longer_six_hours(): void
    {
        $this->answerStatus(401);
        $id = $this->queueRow(['attempts' => 5]);

        $this->outbox()->flush();

        $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(21600)));
    }

    public function test_a_refused_token_on_the_last_attempt_gives_up(): void
    {
        $this->answerStatus(403);
        $id = $this->queueRow(['attempts' => 24]);

        $this->outbox()->flush();

        $row = $this->row($id);
        $this->assertSame('gave up: HTTP 403 (the platform refused the token)', $row->last_error);
        $this->assertNotNull($row->failed_at);
    }

    public function test_other_client_errors_are_parked_with_a_warning_and_no_attempt_counted(): void
    {
        foreach ([400, 410, 422] as $status) {
            DB::table('connect_outbox')->delete();
            Log::spy();
            $this->answerStatus($status);
            $id = $this->queueRow(['attempts' => 2, 'type' => EventOutbox::MEMBER_REMOVED]);

            $this->assertSame(0, $this->outbox()->flush());

            $row = $this->row($id);
            $this->assertSame(2, (int) $row->attempts, "status {$status}");
            $this->assertSame('HTTP '.$status, $row->last_error);
            $this->assertTrue(Carbon::parse($row->failed_at)->equalTo(now()));
            $this->assertNull($row->sent_at);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addMinutes(5)), 'parking keeps the claim');
            Log::shouldHaveReceived('warning')->with('A Connect event was refused by its platform and parked.', ['platform' => 'forms', 'type' => 'member.removed', 'status' => $status])->once();
        }
    }

    public function test_a_404_is_retried_twice_then_written_down_as_not_implemented_without_counting_as_sent(): void
    {
        $this->answerStatus(404);

        DB::table('connect_outbox')->delete();
        $id = $this->queueRow(['attempts' => 0]);
        $this->assertSame(0, $this->outbox()->flush());
        $this->assertSame('HTTP 404', $this->row($id)->last_error);
        $this->assertSame(1, (int) $this->row($id)->attempts);
        $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(30)));

        DB::table('connect_outbox')->delete();
        $id = $this->queueRow(['attempts' => 1]);
        $this->outbox()->flush();
        $this->assertSame('HTTP 404', $this->row($id)->last_error);
        $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(120)));

        DB::table('connect_outbox')->delete();
        $id = $this->queueRow(['attempts' => 2]);
        $this->assertSame(0, $this->outbox()->flush(), 'not implemented is marked sent but not counted');
        $row = $this->row($id);
        $this->assertSame(3, (int) $row->attempts);
        $this->assertSame('not implemented by the platform (HTTP 404)', $row->last_error);
        $this->assertSame(EventOutbox::NOT_IMPLEMENTED, $row->last_error);
        $this->assertTrue(Carbon::parse($row->sent_at)->equalTo(now()));
        $this->assertNull($row->failed_at);
    }

    public function test_an_unreachable_platform_is_retried_and_three_unreachable_rows_stop_the_run_even_with_a_success_between(): void
    {
        $this->answerWith(function (Request $request) {
            if (str_contains($request->url(), 'files.')) {
                return Http::response(['ok' => true]);
            }

            throw new ConnectionException('down');
        });

        $a = $this->queueRow(['platform_key' => 'forms']);
        $b = $this->queueRow(['platform_key' => 'files']);
        $c = $this->queueRow(['platform_key' => 'hr']);
        $d = $this->queueRow(['platform_key' => 'forms']);
        $e = $this->queueRow(['platform_key' => 'hr']);

        $this->assertSame(1, $this->outbox()->flush());

        foreach ([$a, $c, $d] as $id) {
            $row = $this->row($id);
            $this->assertSame(1, (int) $row->attempts);
            $this->assertSame('unreachable', $row->last_error);
            $this->assertTrue($this->nextAttemptOf($id)->equalTo(now()->addSeconds(30)));
        }
        $this->assertNotNull($this->row($b)->sent_at);

        $untouched = $this->row($e);
        $this->assertSame(0, (int) $untouched->attempts);
        $this->assertNull($untouched->last_error);
        $this->assertTrue($this->nextAttemptOf($e)->equalTo(now()), 'the row after the stop is not even claimed');
        $this->assertCount(4, $this->sentRequests);
    }

    public function test_an_unreachable_platform_on_the_last_attempt_gives_up(): void
    {
        $this->answerWith(fn () => throw new ConnectionException('down'));
        $id = $this->queueRow(['attempts' => 24]);

        $this->outbox()->flush();

        $this->assertSame('gave up: unreachable', $this->row($id)->last_error);
        $this->assertNotNull($this->row($id)->failed_at);
    }

    public function test_a_platform_without_a_trusted_address_is_retried_after_an_hour_without_a_request(): void
    {
        config(['ecosystem.platforms.forms.url' => 'https://forms.example.com']);
        $this->answerStatus(200);
        $forms = $this->queueRow(['platform_key' => 'forms']);
        $unknown = $this->queueRow(['platform_key' => 'nonsense']);
        $files = $this->queueRow(['platform_key' => 'files']);

        $this->assertSame(1, $this->outbox()->flush());

        $row = $this->row($forms);
        $this->assertSame(1, (int) $row->attempts);
        $this->assertSame('no trusted address for this platform', $row->last_error);
        $this->assertNull($row->failed_at);
        $this->assertTrue($this->nextAttemptOf($forms)->equalTo(now()->addSeconds(3600)));

        // Defect fix: a platform that is not on the list is held untouched rather than tried.
        $row = $this->row($unknown);
        $this->assertSame([0, null, null], [(int) $row->attempts, $row->last_error, $row->failed_at]);
        $this->assertCount(1, $this->sentRequests);
        $this->assertNotNull($this->row($files)->sent_at);
    }

    public function test_an_untrusted_address_on_the_last_attempt_gives_up(): void
    {
        config(['ecosystem.platforms.forms.url' => 'https://forms.example.com']);
        $this->answerStatus(200);
        $id = $this->queueRow(['platform_key' => 'forms', 'attempts' => 24]);

        $this->outbox()->flush();

        $this->assertSame('gave up: no trusted address for this platform', $this->row($id)->last_error);
        $this->assertNotNull($this->row($id)->failed_at);
    }

    // ------------------------------------------------------------------ ordering per platform and company or person

    public function test_a_later_row_waits_while_an_earlier_row_for_the_same_platform_and_order_key_is_undelivered(): void
    {
        $this->answerStatus(200);
        $key = (string) fake()->uuid();

        $earlier = $this->queueRow(['order_key' => $key, 'next_attempt_at' => now()->addHour(), 'payload' => '{"n":"earlier"}']);
        $later = $this->queueRow(['order_key' => $key, 'payload' => '{"n":"later"}']);
        $otherPlatform = $this->queueRow(['order_key' => $key, 'platform_key' => 'files', 'payload' => '{"n":"files"}']);
        $otherKey = $this->queueRow(['payload' => '{"n":"other"}']);

        $this->assertSame(2, $this->outbox()->flush());

        $this->assertNull($this->row($later)->sent_at, 'an earlier row that is not yet due still holds the later one back');
        $this->assertSame(0, (int) $this->row($later)->attempts);
        $this->assertTrue($this->nextAttemptOf($later)->equalTo(now()), 'a waiting row is not claimed');
        $this->assertNotNull($this->row($otherPlatform)->sent_at);
        $this->assertNotNull($this->row($otherKey)->sent_at);
        $this->assertNull($this->row($earlier)->sent_at);
    }

    public function test_an_earlier_row_that_was_sent_or_parked_no_longer_holds_a_later_one_back(): void
    {
        $this->answerStatus(200);
        $key = (string) fake()->uuid();

        $this->queueRow(['order_key' => $key, 'sent_at' => now()->subMinute()]);
        $this->queueRow(['order_key' => $key, 'failed_at' => now()->subMinute()]);
        $later = $this->queueRow(['order_key' => $key]);

        $this->assertSame(1, $this->outbox()->flush());
        $this->assertNotNull($this->row($later)->sent_at);
    }

    public function test_an_earlier_row_failing_in_the_same_run_holds_back_the_later_one(): void
    {
        $this->answerStatus(503);
        $key = (string) fake()->uuid();

        $first = $this->queueRow(['order_key' => $key]);
        $second = $this->queueRow(['order_key' => $key]);

        $this->outbox()->flush();

        $this->assertCount(1, $this->sentRequests);
        $this->assertSame(1, (int) $this->row($first)->attempts);
        $this->assertSame(0, (int) $this->row($second)->attempts);
    }

    // ------------------------------------------------------------------ retry and flushAfterResponse

    public function test_retry_puts_a_parked_or_pending_row_back_at_once_and_keeps_its_last_error(): void
    {
        $parked = $this->queueRow(['attempts' => 25, 'failed_at' => now()->subDay(), 'last_error' => 'gave up: HTTP 503', 'next_attempt_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
        $pending = $this->queueRow(['attempts' => 3, 'next_attempt_at' => now()->addHour()]);

        $this->assertTrue($this->outbox()->retry($parked));
        $this->assertTrue($this->outbox()->retry($pending));

        $row = $this->row($parked);
        $this->assertNull($row->failed_at);
        $this->assertSame(0, (int) $row->attempts);
        $this->assertSame('gave up: HTTP 503', $row->last_error);
        $this->assertTrue($this->nextAttemptOf($parked)->equalTo(now()));
        $this->assertTrue(Carbon::parse($row->updated_at)->equalTo(now()));
        $this->assertTrue($this->nextAttemptOf($pending)->equalTo(now()));
        $this->assertSame(0, (int) $this->row($pending)->attempts);
    }

    public function test_retry_leaves_a_delivered_row_alone_and_answers_false_for_an_unknown_id(): void
    {
        $sent = $this->queueRow(['attempts' => 3, 'sent_at' => now()->subDay(), 'next_attempt_at' => now()->subDay()]);

        $this->assertFalse($this->outbox()->retry($sent));
        $this->assertFalse($this->outbox()->retry(999999));
        $this->assertSame(3, (int) $this->row($sent)->attempts);
    }

    public function test_flush_after_response_sends_only_once_the_response_is_finished(): void
    {
        $this->answerStatus(200);
        $id = $this->queueRow();

        $this->outbox()->flushAfterResponse();
        $this->assertSame([], $this->sentRequests);

        $this->app->terminate();

        $this->assertCount(1, $this->sentRequests);
        $this->assertNotNull($this->row($id)->sent_at);
    }

    public function test_flush_returns_zero_when_nothing_is_due(): void
    {
        $this->answerStatus(200);

        $this->assertSame(0, $this->outbox()->flush());
        $this->assertSame([], $this->sentRequests);
    }
}
