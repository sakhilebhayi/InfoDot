<?php

namespace Tests\Feature\Phase5f;

use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\User;
use App\Services\Ops\ErrorLog;
use App\Services\Ops\OpsCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins OpsCheck as it is today, so run() can be split safely: every kind it reports, in order,
 * the boundary of each count, the security.txt and signing key checks, the once-a-day alert with its exact log line
 * and exception message, the heartbeat, and the PROBLEM / ok / warn lines the ops:check command prints.
 */
class OpsCheckPinTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-12-12 10:00:00';

    private string $publicDir;

    private string $originalPublic;

    private ?string $originalKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::NOW);
        Cache::flush();

        $this->originalPublic = public_path();
        $this->originalKeyPath = Passport::$keyPath;
        $this->publicDir = storage_path('framework/testing/ops-pin-'.Str::random(10));
        File::ensureDirectoryExists($this->publicDir.'/.well-known');
        $this->app->usePublicPath($this->publicDir);
        File::ensureDirectoryExists($this->publicDir.'/logs');
        config(['logging.channels.daily.path' => $this->publicDir.'/logs/laravel.log', 'ops.min_free_bytes' => 1]);
        $this->securityTxt("Contact: mailto:x@example.test\nExpires: 2030-01-01T00:00:00.000Z\n");
    }

    protected function tearDown(): void
    {
        Passport::$keyPath = $this->originalKeyPath;
        $this->app->usePublicPath($this->originalPublic);
        File::deleteDirectory($this->publicDir);
        parent::tearDown();
    }

    private function securityTxt(?string $content): void
    {
        $path = $this->publicDir.'/.well-known/security.txt';
        if ($content === null) {
            File::delete($path);

            return;
        }
        File::put($path, $content);
    }

    /** @return array<string, int> */
    private function found(): array
    {
        return app(OpsCheck::class)->run();
    }

    private function company(): Team
    {
        $owner = User::factory()->create();

        return Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
    }

    public function test_a_clean_system_reports_every_kind_in_this_order_all_zero(): void
    {
        $found = $this->found();

        $this->assertSame([
            'outbox_points_parked', 'outbox_points_backlog',
            'outbox_memory_parked', 'outbox_memory_backlog',
            'outbox_library_parked', 'outbox_library_backlog',
            'outbox_entitlements_parked', 'outbox_entitlements_backlog',
            'score_appeals_open_14d', 'removal_appeals_open_7d',
            'refunds_unconfirmed_24h', 'holds_not_released_1h',
            'security_txt_expiring_30d', 'sso_signing_keys_missing', 'sso_platform_slug_not_in_registry',
            'paid_entitlement_without_confirmation', 'licence_batch_active_without_activation_record',
            'plan_on_sale_without_approval_record', 'entitlements_overdue_1h',
            'queue_jobs_failed_24h', 'queue_jobs_waiting_1h',
            'storage_app_not_writable', 'profile_photos_not_writable', 'storage_framework_not_writable', 'bootstrap_cache_not_writable',
            'disk_space_low',
        ], array_keys($found));
        $this->assertSame([0], array_values(array_unique($found)));
    }

    public function test_the_outbox_counts_use_failed_and_unsent_for_parked_and_six_hours_for_backlog(): void
    {
        $row = fn (array $over) => DB::table('reward_outbox')->insert(array_merge(['event_id' => (string) Str::uuid(), 'type' => 't', 'payload' => '{}', 'created_at' => now(), 'updated_at' => now()], $over));
        $row(['failed_at' => now()]);
        $row(['failed_at' => now(), 'sent_at' => now()]);
        $row(['created_at' => now()->subHours(6)->subSecond()]);
        $row(['created_at' => now()->subHours(6)]);
        $row(['created_at' => now()->subDay(), 'sent_at' => now()]);

        $found = $this->found();

        $this->assertSame([1, 1], [$found['outbox_points_parked'], $found['outbox_points_backlog']]);
        $this->assertSame([0, 0], [$found['outbox_memory_parked'], $found['outbox_memory_backlog']]);
    }

    public function test_each_outbox_table_reports_under_its_own_label(): void
    {
        $user = User::factory()->create();
        $parked = ['failed_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        DB::table('reward_outbox')->insert(['event_id' => 'r1', 'type' => 't', 'payload' => '{}'] + $parked);
        foreach ([1, 2] as $i) {
            DB::table('participation_outbox')->insert(['event_id' => 'p'.$i, 'user_id' => $user->id, 'contribution_ref' => 'c'.$i, 'topic' => 't', 'kind' => 'k', 'payload' => '{}'] + $parked);
        }
        foreach ([1, 2, 3] as $i) {
            DB::table('library_outcomes')->insert(['decision_event_id' => 'l'.$i, 'contribution_ref' => 'c'.$i, 'outcome' => 'adopted', 'actor_ref' => 'a'] + $parked);
        }
        foreach ([1, 2, 3, 4] as $i) {
            DB::table('entitlement_outbox')->insert(['event_id' => 'e'.$i, 'platform_key' => 'forms', 'team_uuid' => 't', 'payload' => '{}'] + $parked);
        }

        $found = $this->found();

        $this->assertSame([1, 2, 3, 4], [$found['outbox_points_parked'], $found['outbox_memory_parked'], $found['outbox_library_parked'], $found['outbox_entitlements_parked']]);
    }

    public function test_without_their_tables_the_outbox_and_r50_kinds_are_left_out_and_the_rest_read_zero(): void
    {
        Schema::partialMock()->shouldReceive('hasTable')->andReturn(false);

        $found = $this->found();

        $this->assertSame([
            'score_appeals_open_14d', 'removal_appeals_open_7d', 'refunds_unconfirmed_24h', 'holds_not_released_1h',
            'security_txt_expiring_30d', 'sso_signing_keys_missing', 'sso_platform_slug_not_in_registry',
            'queue_jobs_failed_24h', 'queue_jobs_waiting_1h',
            'storage_app_not_writable', 'profile_photos_not_writable', 'storage_framework_not_writable', 'bootstrap_cache_not_writable',
            'disk_space_low',
        ], array_keys($found));
        $this->assertSame([0], array_values(array_unique($found)));
    }

    public function test_without_the_licence_table_only_the_licence_kind_is_left_out(): void
    {
        Schema::partialMock()->shouldReceive('hasTable')->andReturnUsing(fn (string $table) => $table !== 'licence_batches');

        $found = $this->found();

        $this->assertArrayNotHasKey('licence_batch_active_without_activation_record', $found);
        $this->assertArrayHasKey('paid_entitlement_without_confirmation', $found);
        $this->assertArrayHasKey('plan_on_sale_without_approval_record', $found);
    }

    public function test_open_score_appeals_count_after_fourteen_days_and_removal_appeals_after_seven(): void
    {
        DB::table('reputation_appeals')->insert([
            ['user_id' => 1, 'snapshot_id' => 1, 'message' => 'm', 'status' => 'open', 'created_at' => now()->subDays(14)->subSecond(), 'updated_at' => now()],
            ['user_id' => 2, 'snapshot_id' => 1, 'message' => 'm', 'status' => 'open', 'created_at' => now()->subDays(14), 'updated_at' => now()],
            ['user_id' => 3, 'snapshot_id' => 1, 'message' => 'm', 'status' => 'reviewed', 'created_at' => now()->subDays(30), 'updated_at' => now()],
        ]);
        DB::table('seminar_removal_appeals')->insert([
            ['seminar_id' => 1, 'host_id' => 1, 'message' => 'm', 'status' => 'open', 'created_at' => now()->subDays(7)->subSecond(), 'updated_at' => now()],
            ['seminar_id' => 2, 'host_id' => 1, 'message' => 'm', 'status' => 'open', 'created_at' => now()->subDays(8), 'updated_at' => now()],
            ['seminar_id' => 3, 'host_id' => 1, 'message' => 'm', 'status' => 'open', 'created_at' => now()->subDays(6), 'updated_at' => now()],
            ['seminar_id' => 4, 'host_id' => 1, 'message' => 'm', 'status' => 'denied', 'created_at' => now()->subDays(30), 'updated_at' => now()],
        ]);

        $found = $this->found();

        $this->assertSame([1, 2], [$found['score_appeals_open_14d'], $found['removal_appeals_open_7d']]);
    }

    public function test_refunds_count_only_paid_or_partly_refunded_after_a_day_and_holds_after_an_hour(): void
    {
        $seminar = DB::table('seminars')->insertGetId(['host_id' => 1, 'title' => 'T', 'summary' => 's', 'starts_at' => now()->addDay(), 'duration_minutes' => 60, 'join_url' => 'https://x.test/a', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        $reg = fn (int $user, array $over) => DB::table('seminar_registrations')->insert(array_merge([
            'seminar_id' => $seminar, 'user_id' => $user, 'status' => 'registered', 'payment_status' => 'paid', 'ticket_ref' => 'r'.$user, 'created_at' => now(), 'updated_at' => now(),
        ], $over));
        $reg(1, ['refund_requested_at' => now()->subDay()->subSecond()]);
        $reg(2, ['payment_status' => 'partially_refunded', 'refund_requested_at' => now()->subDays(3)]);
        $reg(3, ['payment_status' => 'refunded', 'refund_requested_at' => now()->subDays(3)]);
        $reg(4, ['refund_requested_at' => now()->subDays(3), 'refunded_at' => now()]);
        $reg(5, ['refund_requested_at' => now()->subDay()]);
        $reg(6, ['status' => 'pending_payment', 'payment_status' => 'pending', 'hold_expires_at' => now()->subHour()->subSecond()]);
        $reg(7, ['status' => 'pending_payment', 'payment_status' => 'pending', 'hold_expires_at' => now()->subHour()]);
        $reg(8, ['status' => 'registered', 'payment_status' => 'pending', 'hold_expires_at' => now()->subDay()]);

        $found = $this->found();

        $this->assertSame([2, 1], [$found['refunds_unconfirmed_24h'], $found['holds_not_released_1h']]);
    }

    public function test_security_txt_is_a_problem_when_missing_without_expires_unreadable_or_within_thirty_days(): void
    {
        $this->securityTxt(null);
        $this->assertSame(1, $this->found()['security_txt_expiring_30d'], 'missing');

        $this->securityTxt("Contact: mailto:x@example.test\n");
        $this->assertSame(1, $this->found()['security_txt_expiring_30d'], 'no Expires line');

        $this->securityTxt("Expires: not-a-date\n");
        $this->assertSame(1, $this->found()['security_txt_expiring_30d'], 'unparseable');

        $this->securityTxt('expires: '.now()->addDays(30)->addSecond()->toIso8601String()."\n");
        $this->assertSame(0, $this->found()['security_txt_expiring_30d'], 'lower case key, just over 30 days');

        $this->securityTxt('Expires: '.now()->addDays(30)->toIso8601String()."\n");
        $this->assertSame(0, $this->found()['security_txt_expiring_30d'], 'exactly 30 days is not yet a problem');

        $this->securityTxt('Expires: '.now()->addDays(30)->subSecond()->toIso8601String()."\n");
        $this->assertSame(1, $this->found()['security_txt_expiring_30d']);
    }

    public function test_missing_signing_keys_are_a_problem(): void
    {
        Passport::loadKeysFrom($this->publicDir.'/no-keys-here');

        $this->assertSame(1, $this->found()['sso_signing_keys_missing']);
    }

    public function test_a_platform_slug_that_is_not_a_registry_key_is_counted(): void
    {
        $platform = fn (string $slug) => DB::table('dot_platforms')->insert([
            'name' => $slug, 'slug' => $slug, 'domain' => $slug.'.test', 'oauth_client_id' => 'client-'.$slug,
            'redirect_uris' => '[]', 'scopes' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $platform('forms');
        $platform('dot-forms');
        $platform('forms-old');

        $this->assertSame(2, $this->found()['sso_platform_slug_not_in_registry']);
    }

    public function test_a_paid_entitlement_without_an_applied_paid_or_renewed_confirmation_is_counted(): void
    {
        $confirmed = $this->company();
        $renewed = $this->company();
        $ignored = $this->company();
        $refundedOnly = $this->company();
        $pending = $this->company();
        $free = $this->company();
        foreach ([$confirmed, $renewed, $ignored, $refundedOnly] as $team) {
            PlatformEntitlement::create(['team_id' => $team->id, 'platform_key' => 'forms', 'status' => 'active', 'source' => 'paid', 'access_mode' => 'everyone']);
        }
        PlatformEntitlement::create(['team_id' => $pending->id, 'platform_key' => 'forms', 'status' => 'pending', 'source' => 'paid', 'access_mode' => 'everyone']);
        PlatformEntitlement::create(['team_id' => $free->id, 'platform_key' => 'forms', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        $confirm = fn (Team $team, string $event, string $outcome, string $platform = 'forms') => DB::table('platform_payment_confirmations')->insert([
            'event_id' => (string) Str::uuid(), 'event' => $event, 'team_id' => $team->id, 'platform_key' => $platform, 'outcome' => $outcome, 'created_at' => now(),
        ]);
        $confirm($confirmed, 'paid', 'applied');
        $confirm($renewed, 'renewed', 'applied');
        $confirm($ignored, 'paid', 'ignored');
        $confirm($refundedOnly, 'refunded', 'applied');
        $confirm($refundedOnly, 'paid', 'applied', 'hr');

        $this->assertSame(2, $this->found()['paid_entitlement_without_confirmation']);
    }

    public function test_an_active_or_grace_licence_batch_without_its_activation_event_is_counted(): void
    {
        $team = $this->company();
        $batch = fn (string $status) => tap((string) Str::uuid(), fn ($uuid) => DB::table('licence_batches')->insert([
            'uuid' => $uuid, 'team_id' => $team->id, 'quantity' => 1, 'interval' => 'month', 'unit_price_minor' => 1, 'total_minor' => 1,
            'currency' => 'ZAR', 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $withRecord = $batch('active');
        $batch('active');
        $batch('grace');
        $batch('pending');
        $wrongType = $batch('active');
        DB::table('team_licence_events')->insert([
            ['team_id' => $team->id, 'type' => 'batch_activated', 'subject' => $withRecord, 'created_at' => now()],
            ['team_id' => $team->id, 'type' => 'batch_renewed', 'subject' => $wrongType, 'created_at' => now()],
        ]);

        $this->assertSame(3, $this->found()['licence_batch_active_without_activation_record']);
    }

    public function test_an_approved_plan_or_bundle_without_a_price_approved_event_is_counted(): void
    {
        $plan = fn (string $platform, string $slug, bool $approved) => DB::table('platform_plans')->insert([
            'platform_key' => $platform, 'slug' => $slug, 'name' => $slug, 'model' => 'subscription', 'approved_at' => $approved ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $bundle = fn (string $slug, bool $approved) => DB::table('platform_bundles')->insert([
            'slug' => $slug, 'name' => $slug, 'approved_at' => $approved ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $event = fn (string $type, string $subjectType, string $key) => DB::table('platform_catalogue_events')->insert([
            'subject_type' => $subjectType, 'subject_key' => $key, 'type' => $type, 'created_at' => now(),
        ]);
        $plan('forms', 'pro', true);
        $plan('forms', 'team', true);
        $plan('hr', 'pro', true);
        $plan('hr', 'draft', false);
        $bundle('office', true);
        $bundle('studio', true);
        $bundle('unapproved', false);
        $event('price_approved', 'plan', 'forms/pro');
        $event('price_changed', 'plan', 'forms/team');
        $event('price_approved', 'bundle', 'hr/pro');
        $event('price_approved', 'bundle', 'office');

        $this->assertSame(3, $this->found()['plan_on_sale_without_approval_record']);
    }

    public function test_a_trial_or_dated_active_grant_open_an_hour_past_its_end_is_counted(): void
    {
        $make = fn (array $over) => PlatformEntitlement::create(array_merge(['team_id' => $this->company()->id, 'platform_key' => 'forms', 'source' => 'trial', 'access_mode' => 'everyone'], $over));
        $make(['status' => 'trial', 'trial_ends_at' => now()->subHour()->subSecond()]);
        $make(['status' => 'trial', 'trial_ends_at' => now()->subHour()]);
        $make(['status' => 'active', 'source' => 'complimentary', 'ended_at' => now()->subHours(2)]);
        $make(['status' => 'active', 'source' => 'complimentary', 'ended_at' => null]);
        $make(['status' => 'expired', 'trial_ends_at' => now()->subDays(3), 'ended_at' => now()->subDays(3)]);

        $this->assertSame(2, $this->found()['entitlements_overdue_1h']);
    }

    public function test_failed_jobs_in_the_last_day_and_jobs_waiting_over_an_hour_are_counted(): void
    {
        $failed = fn ($at) => DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => $at]);
        $failed(now()->subDay());
        $failed(now()->subMinute());
        $failed(now()->subDay()->subSecond());
        $job = fn (int $createdAt) => DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => $createdAt, 'created_at' => $createdAt]);
        $job(now()->subHour()->getTimestamp() - 1);
        $job(now()->subHour()->getTimestamp());
        $job(now()->getTimestamp());

        $found = $this->found();

        $this->assertSame([2, 1], [$found['queue_jobs_failed_24h'], $found['queue_jobs_waiting_1h']]);
    }

    public function test_disk_space_low_compares_free_bytes_strictly_with_the_minimum(): void
    {
        $ops = new class(app(ErrorLog::class)) extends OpsCheck
        {
            protected function freeBytes(): ?float
            {
                return 1000.0;
            }
        };

        config(['ops.min_free_bytes' => 1000]);
        $this->assertSame(0, $ops->run()['disk_space_low']);

        config(['ops.min_free_bytes' => 1001]);
        $this->assertSame(1, $ops->run()['disk_space_low']);
    }

    public function test_warnings_report_only_the_error_count_of_the_last_day(): void
    {
        $this->assertSame(['errors_logged_24h' => 0], app(OpsCheck::class)->warnings());

        File::append($this->publicDir.'/logs/laravel-2026-12-12.log', "[2026-12-12 09:00:00] testing.ERROR: one\n[2026-12-12 09:30:00] testing.WARNING: not counted\n");

        $this->assertSame(['errors_logged_24h' => 1], app(OpsCheck::class)->warnings());
    }

    public function test_alert_logs_and_reports_each_non_zero_kind_once_a_day(): void
    {
        Exceptions::fake();
        Log::spy();
        $ops = app(OpsCheck::class);

        $this->assertSame(['outbox_points_parked', 'disk_space_low'], $ops->alert(['outbox_points_parked' => 2, 'holds_not_released_1h' => 0, 'disk_space_low' => 1]));

        Log::shouldHaveReceived('error')->with('ops.check', ['kind' => 'outbox_points_parked', 'count' => 2])->once();
        Log::shouldHaveReceived('error')->with('ops.check', ['kind' => 'disk_space_low', 'count' => 1])->once();
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'Operations check: outbox_points_parked = 2');
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'Operations check: disk_space_low = 1');
        $this->assertTrue(Cache::has('ops:alerted:outbox_points_parked:2026-12-12'));

        $this->assertSame([], $ops->alert(['outbox_points_parked' => 5]), 'a changed count the same day is not reported again');

        $this->travelTo('2026-12-13 00:00:01');
        $this->assertSame(['outbox_points_parked'], $ops->alert(['outbox_points_parked' => 5]));
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'Operations check: outbox_points_parked = 5');
    }

    public function test_alert_with_nothing_wrong_reports_nothing(): void
    {
        Exceptions::fake();
        Log::spy();

        $this->assertSame([], app(OpsCheck::class)->alert(['a' => 0, 'b' => 0]));
        $this->assertSame([], app(OpsCheck::class)->alert([]));

        Log::shouldNotHaveReceived('error');
        Exceptions::assertNothingReported();
    }

    public function test_the_heartbeat_is_kept_forever_and_read_back_as_whole_minutes(): void
    {
        $ops = app(OpsCheck::class);
        $this->assertNull($ops->minutesSinceHeartbeat());

        $ops->beat();
        $this->assertSame(now()->timestamp, Cache::get(OpsCheck::HEARTBEAT_KEY));
        $this->assertSame('ops:scheduler-heartbeat', OpsCheck::HEARTBEAT_KEY);
        $this->assertSame(0, $ops->minutesSinceHeartbeat());

        $this->travel(119)->seconds();
        $this->assertSame(1, $ops->minutesSinceHeartbeat());

        $this->travel(3)->days();
        $this->assertSame(4321, $ops->minutesSinceHeartbeat(), 'never expires');
    }

    public function test_the_command_prints_problem_ok_and_warn_lines_with_every_kind_apart_from_its_count(): void
    {
        Log::spy();
        Exceptions::fake();
        DB::table('reward_outbox')->insert(['event_id' => 'e1', 'type' => 't', 'payload' => '{}', 'failed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $w = strlen('licence_batch_active_without_activation_record') + 2; // the longest kind, plus two spaces

        $this->artisan('ops:check')
            ->expectsOutput('PROBLEM '.str_pad('outbox_points_parked', $w).'1')
            ->expectsOutput('ok      '.str_pad('outbox_points_backlog', $w).'0')
            ->expectsOutput('ok      '.str_pad('paid_entitlement_without_confirmation', $w).'0')
            ->expectsOutput('ok      '.str_pad('licence_batch_active_without_activation_record', $w).'0')
            ->expectsOutput('ok      '.str_pad('plan_on_sale_without_approval_record', $w).'0')
            ->expectsOutput('ok      '.str_pad('errors_logged_24h', $w).'0')
            ->assertExitCode(1);
    }

    public function test_a_logged_error_prints_a_warn_line_and_alone_exits_zero(): void
    {
        Log::spy();
        File::append($this->publicDir.'/logs/laravel-2026-12-12.log', "[2026-12-12 09:00:00] testing.ERROR: one\n");
        $w = strlen('licence_batch_active_without_activation_record') + 2;

        $this->artisan('ops:check')
            ->expectsOutput('ok      '.str_pad('outbox_points_parked', $w).'0')
            ->expectsOutput('warn    '.str_pad('errors_logged_24h', $w).'1')
            ->assertExitCode(0);
    }
}
