<?php

namespace Tests\Feature\Phase5f;

use App\Models\DemoRecord;
use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\User;
use App\Services\Demo\DemoRegistry;
use App\Services\Platforms\EntitlementOutbox;
use App\Support\MembershipWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins EntitlementOutbox as it is today, so flush() can be split safely: each answer a platform can
 * give during delivery and what is stored for it (delivered, retried with which delay, parked, not implemented,
 * unreachable), the give-up rule, the minimum delays, the per company and platform ordering, enqueue() and retry().
 */
class EntitlementOutboxPinTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-12-12 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::NOW);
        config([
            'ecosystem.service_secrets' => ['forms' => 'forms-secret', 'hr' => 'hr-secret', 'tasks' => 'tasks-secret', 'docs' => 'docs-secret'],
            'ecosystem.trusted_domains' => ['infodot.co.za'],
        ]);
        Http::preventStrayRequests();
    }

    /** @param  array<string, mixed>  $over */
    private function outboxRow(string $platform = 'forms', string $teamUuid = 'team-a', array $over = []): int
    {
        return (int) DB::table('entitlement_outbox')->insertGetId(array_merge([
            'event_id' => 'entitlement-'.Str::random(12),
            'platform_key' => $platform,
            'team_uuid' => $teamUuid,
            'payload' => '{"event":"entitlement.changed"}',
            'attempts' => 0,
            'next_attempt_at' => now()->subSecond(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $over));
    }

    private function rowById(int $id): object
    {
        return DB::table('entitlement_outbox')->where('id', $id)->first();
    }

    private function answerWith(int $status, mixed $body = ''): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response($body, $status)]);
    }

    private function outbox(): EntitlementOutbox
    {
        return app(EntitlementOutbox::class);
    }

    private function at(int $seconds): string
    {
        return now()->addSeconds($seconds)->toDateTimeString();
    }

    public function test_a_success_marks_the_row_sent_clears_the_error_and_leaves_the_attempts_alone(): void
    {
        $this->answerWith(202, ['ok' => true]);
        $id = $this->outboxRow('forms', 'team-a', ['attempts' => 4, 'last_error' => 'HTTP 503']);

        $this->assertSame(1, $this->outbox()->flush());

        $row = $this->rowById($id);
        $this->assertSame(self::NOW, $row->sent_at);
        $this->assertNull($row->last_error);
        $this->assertSame(4, (int) $row->attempts);
        $this->assertNull($row->failed_at);
    }

    public function test_the_post_goes_to_the_platform_receiver_signed_with_the_payload_as_the_body(): void
    {
        $this->answerWith(200, ['ok' => true]);
        $this->outboxRow('hr', 'team-a', ['payload' => '{"a":1,"url":"https://x.test/y"}']);

        $this->outbox()->flush();

        Http::assertSent(function (Request $request) {
            $timestamp = (int) $request->header(MembershipWebhook::HEADER_TIMESTAMP)[0];

            return $request->url() === 'https://hr.infodot.co.za/api/ecosystem/entitlement'
                && $request->method() === 'POST'
                && $request->body() === '{"a":1,"url":"https://x.test/y"}'
                && $request->hasHeader('Accept', 'application/json')
                && $request->header(MembershipWebhook::HEADER_SIGNATURE)[0] === MembershipWebhook::sign('hr-secret', $timestamp, $request->body());
        });
    }

    public function test_server_errors_and_409_425_429_are_retried_with_the_status_as_the_error_and_thirty_seconds_first(): void
    {
        foreach ([500, 502, 503, 409, 425, 429] as $status) {
            DB::table('entitlement_outbox')->delete();
            $this->answerWith($status);
            $id = $this->outboxRow();

            $this->assertSame(0, $this->outbox()->flush());

            $row = $this->rowById($id);
            $this->assertSame(['HTTP '.$status, 1, $this->at(30)], [$row->last_error, (int) $row->attempts, $row->next_attempt_at], "status $status");
            $this->assertNull($row->failed_at);
            $this->assertNull($row->sent_at);
        }
    }

    public function test_the_retry_delay_follows_the_attempt_number_then_settles_at_six_hours(): void
    {
        $this->answerWith(503);
        $expected = [0 => 30, 1 => 120, 2 => 600, 3 => 1800, 4 => 3600, 5 => 21600, 10 => 21600, 23 => 21600];

        foreach ($expected as $attemptsBefore => $delay) {
            DB::table('entitlement_outbox')->delete();
            $id = $this->outboxRow('forms', 'team-a', ['attempts' => $attemptsBefore]);

            $this->outbox()->flush();

            $row = $this->rowById($id);
            $this->assertSame([$attemptsBefore + 1, $this->at($delay)], [(int) $row->attempts, $row->next_attempt_at], "after $attemptsBefore attempts");
        }
    }

    public function test_the_twenty_fifth_attempt_parks_the_row_with_gave_up_and_the_error(): void
    {
        $this->answerWith(503);
        $id = $this->outboxRow('forms', 'team-a', ['attempts' => 24]);

        $this->outbox()->flush();

        $row = $this->rowById($id);
        $this->assertSame([25, 'gave up: HTTP 503', self::NOW], [(int) $row->attempts, $row->last_error, $row->failed_at]);
        $this->assertNull($row->sent_at);
        $this->assertSame(now()->addMinutes(5)->toDateTimeString(), $row->next_attempt_at, 'the claim time is left in place');
    }

    public function test_401_and_403_log_an_error_and_wait_at_least_an_hour(): void
    {
        foreach ([401, 403] as $status) {
            DB::table('entitlement_outbox')->delete();
            $this->answerWith($status);
            Log::spy();
            $id = $this->outboxRow('hr');

            $this->outbox()->flush();

            $row = $this->rowById($id);
            $this->assertSame(['HTTP '.$status.' (check the shared secret)', 1, $this->at(3600)], [$row->last_error, (int) $row->attempts, $row->next_attempt_at]);
            Log::shouldHaveReceived('error')->with(
                'A platform refused our entitlement signature: the shared secret is wrong or missing on one side.',
                ['platform' => 'hr', 'status' => $status],
            )->once();
        }
    }

    public function test_the_hour_minimum_gives_way_to_the_longer_six_hour_delay_later_on(): void
    {
        $this->answerWith(401);
        $id = $this->outboxRow('forms', 'team-a', ['attempts' => 5]);

        $this->outbox()->flush();

        $this->assertSame($this->at(21600), $this->rowById($id)->next_attempt_at);
    }

    public function test_a_wrong_secret_is_also_given_up_on_at_the_twenty_fifth_attempt(): void
    {
        $this->answerWith(403);
        $id = $this->outboxRow('forms', 'team-a', ['attempts' => 24]);

        $this->outbox()->flush();

        $row = $this->rowById($id);
        $this->assertSame(['gave up: HTTP 403 (check the shared secret)', self::NOW], [$row->last_error, $row->failed_at]);
    }

    public function test_any_other_client_error_parks_the_row_at_once_and_logs_a_warning(): void
    {
        foreach ([400, 402, 410, 422] as $status) {
            DB::table('entitlement_outbox')->delete();
            $this->answerWith($status, ['error' => 'bad']);
            Log::spy();
            $id = $this->outboxRow('forms');

            $this->assertSame(0, $this->outbox()->flush());

            $row = $this->rowById($id);
            $this->assertSame(['HTTP '.$status, self::NOW, 0], [$row->last_error, $row->failed_at, (int) $row->attempts], "status $status");
            $this->assertNull($row->sent_at);
            Log::shouldHaveReceived('warning')->with('An entitlement event was refused by its platform and parked.', ['platform' => 'forms', 'status' => $status])->once();
        }
    }

    public function test_a_redirect_is_parked_like_a_bad_event(): void
    {
        $this->answerWith(302);
        $id = $this->outboxRow();

        $this->outbox()->flush();

        $this->assertSame(['HTTP 302', self::NOW], [$this->rowById($id)->last_error, $this->rowById($id)->failed_at]);
    }

    public function test_a_404_is_retried_twice_then_recorded_as_delivered_not_implemented(): void
    {
        $this->answerWith(404);
        $first = $this->outboxRow('forms', 'team-a', ['attempts' => 0]);
        $second = $this->outboxRow('hr', 'team-a', ['attempts' => 1]);
        $third = $this->outboxRow('tasks', 'team-a', ['attempts' => 2]);
        $late = $this->outboxRow('docs', 'team-a', ['attempts' => 9]);

        $this->assertSame(0, $this->outbox()->flush(), 'not implemented is not counted as delivered');

        $this->assertSame(['HTTP 404', 1, $this->at(30)], [$this->rowById($first)->last_error, (int) $this->rowById($first)->attempts, $this->rowById($first)->next_attempt_at]);
        $this->assertSame(['HTTP 404', 2, $this->at(120)], [$this->rowById($second)->last_error, (int) $this->rowById($second)->attempts, $this->rowById($second)->next_attempt_at]);
        $this->assertNull($this->rowById($second)->sent_at);

        foreach ([$third => 3, $late => 10] as $id => $attempts) {
            $row = $this->rowById($id);
            $this->assertSame([EntitlementOutbox::NOT_IMPLEMENTED, $attempts, self::NOW], [$row->last_error, (int) $row->attempts, $row->sent_at]);
            $this->assertNull($row->failed_at);
        }
        $this->assertSame('not implemented by the platform (HTTP 404)', EntitlementOutbox::NOT_IMPLEMENTED);
    }

    /** Dot.Emall answers every address it does not know with 405: two updates were parked as refused, though nothing there could receive them. */
    public function test_a_405_means_no_receiver_yet_like_a_404(): void
    {
        $this->answerWith(405);
        $first = $this->outboxRow('forms');
        $third = $this->outboxRow('tasks', 'team-a', ['attempts' => 2]);

        $this->assertSame(0, $this->outbox()->flush());

        $this->assertSame(['HTTP 405', 1, null], [$this->rowById($first)->last_error, (int) $this->rowById($first)->attempts, $this->rowById($first)->failed_at]);
        $this->assertSame([EntitlementOutbox::NOT_IMPLEMENTED, self::NOW, null], [$this->rowById($third)->last_error, $this->rowById($third)->sent_at, $this->rowById($third)->failed_at]);
    }

    public function test_updates_parked_on_a_405_go_back_in_the_queue_and_other_refusals_stay_parked(): void
    {
        $wrong = $this->outboxRow('emall', 'team-a', ['failed_at' => now()->subDay(), 'last_error' => 'HTTP 405']);
        $bad = $this->outboxRow('forms', 'team-a', ['failed_at' => now()->subDay(), 'last_error' => 'HTTP 422']);
        $sent = $this->outboxRow('hr', 'team-a', ['sent_at' => now()->subDay()]);

        (require database_path('migrations/2027_01_05_100000_send_access_updates_answered_405_again.php'))->up();

        $this->assertSame([null, self::NOW], [$this->rowById($wrong)->failed_at, $this->rowById($wrong)->next_attempt_at]);
        $this->assertNotNull($this->rowById($bad)->failed_at);
        $this->assertNotNull($this->rowById($sent)->sent_at);
    }

    public function test_a_platform_without_a_secret_is_retried_in_an_hour_and_nothing_is_sent(): void
    {
        Http::fake();
        $id = $this->outboxRow('projects');

        $this->assertSame(0, $this->outbox()->flush());

        Http::assertNothingSent();
        $row = $this->rowById($id);
        $this->assertSame(['no service secret or trusted address for this platform', 1, $this->at(3600)], [$row->last_error, (int) $row->attempts, $row->next_attempt_at]);
    }

    public function test_a_platform_without_a_secret_is_logged_once_per_run_so_the_operator_can_see_why_nothing_arrives(): void
    {
        Http::fake();
        Log::spy();
        $this->outboxRow('projects');
        $this->outboxRow('projects');

        $this->outbox()->flush();

        Log::shouldHaveReceived('warning')->with('Entitlement events for a platform are waiting: it has no service secret or no trusted address here.', ['platform' => 'projects'])->once();
    }

    public function test_a_platform_whose_address_is_not_trusted_or_inactive_is_treated_like_a_missing_secret(): void
    {
        Http::fake();
        config(['ecosystem.platforms.forms.url' => 'https://forms.elsewhere.test', 'ecosystem.platforms.hr.active' => false]);
        $forms = $this->outboxRow('forms');
        $hr = $this->outboxRow('hr');
        $unknown = $this->outboxRow('nowhere');
        config(['ecosystem.service_secrets.nowhere' => 'x']);

        $this->outbox()->flush();

        Http::assertNothingSent();
        foreach ([$forms, $hr, $unknown] as $id) {
            $this->assertSame('no service secret or trusted address for this platform', $this->rowById($id)->last_error);
        }
    }

    public function test_a_missing_secret_is_given_up_on_at_the_twenty_fifth_attempt(): void
    {
        Http::fake();
        $id = $this->outboxRow('projects', 'team-a', ['attempts' => 24]);

        $this->outbox()->flush();

        $row = $this->rowById($id);
        $this->assertSame(['gave up: no service secret or trusted address for this platform', self::NOW, 25], [$row->last_error, $row->failed_at, (int) $row->attempts]);
    }

    public function test_an_unreachable_platform_is_retried_and_the_third_one_stops_the_flush(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));
        $ids = [
            $this->outboxRow('forms', 'team-a'),
            $this->outboxRow('forms', 'team-b'),
            $this->outboxRow('hr', 'team-c'),
            $this->outboxRow('tasks', 'team-d'),
        ];

        $this->assertSame(0, $this->outbox()->flush());

        foreach (array_slice($ids, 0, 3) as $id) {
            $row = $this->rowById($id);
            $this->assertSame(['unreachable', 1, $this->at(30)], [$row->last_error, (int) $row->attempts, $row->next_attempt_at]);
        }

        $fourth = $this->rowById($ids[3]);
        $this->assertSame([0, now()->subSecond()->toDateTimeString()], [(int) $fourth->attempts, $fourth->next_attempt_at], 'never claimed');
        $this->assertNull($fourth->last_error);
    }

    public function test_two_unreachable_platforms_do_not_stop_the_flush(): void
    {
        Http::fake([
            'forms.infodot.co.za/*' => fn () => throw new ConnectionException('timed out'),
            'hr.infodot.co.za/*' => fn () => throw new ConnectionException('timed out'),
            'tasks.infodot.co.za/*' => Http::response(['ok' => true]),
        ]);
        $this->outboxRow('forms', 'team-a');
        $this->outboxRow('hr', 'team-a');
        $tasks = $this->outboxRow('tasks', 'team-a');

        $this->assertSame(1, $this->outbox()->flush());
        $this->assertSame(self::NOW, $this->rowById($tasks)->sent_at);
    }

    public function test_an_unreachable_platform_is_given_up_on_at_the_twenty_fifth_attempt(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));
        $id = $this->outboxRow('forms', 'team-a', ['attempts' => 24]);

        $this->outbox()->flush();

        $this->assertSame(['gave up: unreachable', self::NOW], [$this->rowById($id)->last_error, $this->rowById($id)->failed_at]);
    }

    public function test_a_later_event_waits_behind_an_undelivered_one_for_the_same_company_and_platform_only(): void
    {
        $this->answerWith(200, ['ok' => true]);
        $earlier = $this->outboxRow('forms', 'team-a', ['next_attempt_at' => now()->addHour()]);
        $later = $this->outboxRow('forms', 'team-a');
        $otherTeam = $this->outboxRow('forms', 'team-b');
        $otherPlatform = $this->outboxRow('hr', 'team-a');

        $this->assertSame(2, $this->outbox()->flush());

        $this->assertNull($this->rowById($earlier)->sent_at);
        $this->assertNull($this->rowById($later)->sent_at);
        $this->assertSame(now()->subSecond()->toDateTimeString(), $this->rowById($later)->next_attempt_at, 'a waiting row is not claimed');
        $this->assertSame(self::NOW, $this->rowById($otherTeam)->sent_at);
        $this->assertSame(self::NOW, $this->rowById($otherPlatform)->sent_at);
    }

    public function test_a_parked_or_delivered_earlier_event_does_not_hold_the_next_one_back(): void
    {
        $this->answerWith(200, ['ok' => true]);
        $this->outboxRow('forms', 'team-a', ['failed_at' => now()->subDay()]);
        $this->outboxRow('hr', 'team-a', ['sent_at' => now()->subDay()]);
        $forms = $this->outboxRow('forms', 'team-a');
        $hr = $this->outboxRow('hr', 'team-a');

        $this->assertSame(2, $this->outbox()->flush());
        $this->assertSame([self::NOW, self::NOW], [$this->rowById($forms)->sent_at, $this->rowById($hr)->sent_at]);
    }

    public function test_an_earlier_event_delivered_in_the_same_flush_lets_the_next_one_go_in_that_flush(): void
    {
        $this->answerWith(200, ['ok' => true]);
        $first = $this->outboxRow('forms', 'team-a');
        $second = $this->outboxRow('forms', 'team-a');

        $this->assertSame(2, $this->outbox()->flush());
        $this->assertSame([self::NOW, self::NOW], [$this->rowById($first)->sent_at, $this->rowById($second)->sent_at]);
        Http::assertSentCount(2);
    }

    public function test_an_earlier_event_that_fails_in_the_same_flush_still_holds_the_next_one(): void
    {
        $this->answerWith(503);
        $this->outboxRow('forms', 'team-a');
        $second = $this->outboxRow('forms', 'team-a');

        $this->outbox()->flush();

        Http::assertSentCount(1);
        $this->assertSame(0, (int) $this->rowById($second)->attempts);
    }

    public function test_only_due_unsent_unparked_rows_are_read_up_to_the_limit_in_id_order(): void
    {
        $this->answerWith(200, ['ok' => true]);
        $notDue = $this->outboxRow('forms', 'team-a', ['next_attempt_at' => now()->addSecond()]);
        $a = $this->outboxRow('forms', 'team-b');
        $b = $this->outboxRow('forms', 'team-c');
        $c = $this->outboxRow('forms', 'team-d');

        $this->assertSame(2, $this->outbox()->flush(2));

        $this->assertNull($this->rowById($notDue)->sent_at);
        $this->assertNotNull($this->rowById($a)->sent_at);
        $this->assertNotNull($this->rowById($b)->sent_at);
        $this->assertNull($this->rowById($c)->sent_at);
    }

    public function test_a_row_due_exactly_now_is_sent(): void
    {
        $this->answerWith(200, ['ok' => true]);
        $id = $this->outboxRow('forms', 'team-a', ['next_attempt_at' => now()]);

        $this->assertSame(1, $this->outbox()->flush());
        $this->assertSame(self::NOW, $this->rowById($id)->sent_at);
    }

    public function test_retry_unparks_or_makes_due_and_resets_attempts_but_leaves_a_delivered_row(): void
    {
        $parked = $this->outboxRow('forms', 'team-a', ['attempts' => 25, 'failed_at' => now()->subDay(), 'next_attempt_at' => now()->addDay(), 'last_error' => 'gave up: HTTP 503']);
        $waiting = $this->outboxRow('hr', 'team-a', ['attempts' => 3, 'next_attempt_at' => now()->addHour()]);
        $sent = $this->outboxRow('tasks', 'team-a', ['attempts' => 2, 'sent_at' => now()->subDay()]);

        $this->assertTrue($this->outbox()->retry($parked));
        $this->assertTrue($this->outbox()->retry($waiting));
        $this->assertFalse($this->outbox()->retry($sent));
        $this->assertFalse($this->outbox()->retry(999999));

        $row = $this->rowById($parked);
        $this->assertSame([null, 0, self::NOW, 'gave up: HTTP 503'], [$row->failed_at, (int) $row->attempts, $row->next_attempt_at, $row->last_error], 'the last error is kept');
        $this->assertSame([0, self::NOW], [(int) $this->rowById($waiting)->attempts, $this->rowById($waiting)->next_attempt_at]);
        $this->assertSame(2, (int) $this->rowById($sent)->attempts);
    }

    public function test_enqueue_writes_the_envelope_with_the_person_and_a_null_role_when_none_is_given(): void
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $entitlement = PlatformEntitlement::create(['team_id' => $team->id, 'platform_key' => 'forms', 'status' => 'active', 'source' => 'free', 'access_mode' => 'selected']);

        $this->outbox()->enqueue($team, $entitlement, 'user_granted', 77, ['user_uuid' => 'person-uuid']);
        $this->outbox()->enqueue($team, $entitlement, 'user_granted', 78, ['user_uuid' => 'person-uuid', 'platform_role' => 'admin']);
        $this->outbox()->enqueue($team, $entitlement, 'activated', 79, ['platform_role' => 'admin']);

        $rows = DB::table('entitlement_outbox')->orderBy('id')->get();
        $this->assertSame(['entitlement-77', 'entitlement-78', 'entitlement-79'], $rows->pluck('event_id')->all());
        $this->assertSame(['forms', (string) $team->uuid, 0, self::NOW], [$rows[0]->platform_key, $rows[0]->team_uuid, (int) $rows[0]->attempts, $rows[0]->next_attempt_at]);

        $first = json_decode($rows[0]->payload, true);
        $this->assertSame([
            'event_id' => 'entitlement-77', 'event' => 'entitlement.changed', 'type' => 'user_granted', 'platform' => 'forms',
            'team_uuid' => (string) $team->uuid, 'status' => 'active', 'entitled' => $entitlement->grants(), 'source' => 'free',
            'access_mode' => 'selected', 'occurred_at' => now()->toIso8601String(), 'user_uuid' => 'person-uuid', 'platform_role' => null,
        ], $first);
        $this->assertSame('admin', json_decode($rows[1]->payload, true)['platform_role']);
        $this->assertArrayNotHasKey('platform_role', json_decode($rows[2]->payload, true), 'a role without a person is left out');
        $this->assertArrayNotHasKey('user_uuid', json_decode($rows[2]->payload, true));
    }

    public function test_enqueue_keeps_slashes_unescaped_in_the_stored_payload(): void
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $entitlement = PlatformEntitlement::create(['team_id' => $team->id, 'platform_key' => 'forms', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);

        $this->outbox()->enqueue($team, $entitlement, 'a/b', 5);

        $this->assertStringContainsString('"type":"a/b"', DB::table('entitlement_outbox')->value('payload'));
    }

    public function test_enqueue_for_a_demonstration_company_writes_nothing(): void
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $entitlement = PlatformEntitlement::create(['team_id' => $team->id, 'platform_key' => 'forms', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        DemoRecord::create(['record_type' => Team::class, 'record_id' => (string) $team->id, 'created_at' => now()]);
        app(DemoRegistry::class)->flush();

        $this->outbox()->enqueue($team, $entitlement, 'activated', 1);

        $this->assertSame(0, DB::table('entitlement_outbox')->count());
    }
}
