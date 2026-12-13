<?php

namespace Tests\Feature\PointsLicensing;

use App\Models\LicenceBatch;
use App\Models\PlatformPlanOrder;
use App\Models\Team;
use App\Models\TeamLicenceEvent;
use App\Models\User;
use App\Services\Licensing\FinanceCheckout;
use App\Services\Licensing\LicenceBatches;
use App\Services\Licensing\LicenceRefused;
use App\Support\Knowledge\Signature;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\Concerns\SellsInLiveMode;
use Tests\TestCase;

/**
 * Refactoring Phase 5c: pins FinanceCheckout, the signed calls to Dot.Finance for a licence batch or a platform plan: when it is configured,
 * the exact body and headers it sends, every refusal and outside-call failure with its exact sentence and log key, which checkout addresses
 * it accepts, and that it stores nothing itself (a failed checkout leaves the batch pending and reused).
 */
class FinanceCheckoutPinTest extends TestCase
{
    use RefreshDatabase;
    use SellsInLiveMode;

    private const SECRET = 'finance-test-secret-0123456789';

    private const NOT_ANSWERED = 'The payment service did not answer in time. Nothing has been charged. Please try again in a few minutes.';

    private const NOT_REACHED = 'The payment service could not be reached. Nothing has been charged. Please try again in a few minutes.';

    private const CONFLICT = 'The payment service already has a different purchase under this reference. Nothing has been charged. Start the purchase again.';

    private const NOT_STARTED = 'The payment service could not start this just now. Nothing has been charged. Please try again in a few minutes.';

    private const CHANGE_NOT_ANSWERED = 'The payment service did not answer in time. Please try again in a few minutes.';

    private const CHANGE_NOT_REACHED = 'The payment service could not be reached. Please try again in a few minutes.';

    private const CHANGE_NOT_READY = 'The payment service is not ready to make this change yet. Nothing has been changed. Please try again in a few minutes.';

    private const NO_ADDRESS = 'The payment service did not give a checkout address. Nothing has been charged. Please try again in a few minutes.';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow('2026-12-12 10:00:00');
        config([
            'licensing.finance_connected' => true,
            'licensing.finance.url' => 'https://finance.test/',
            'licensing.finance.secret' => self::SECRET,
            'licensing.finance.platform' => 'infodot',
            'licensing.finance.checkout_path' => 'api/licences/checkout',
            'licensing.finance.cancel_enabled' => true,
            'licensing.finance.cancel_path' => '/api/licences/cancel',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function checkout(): FinanceCheckout
    {
        return app(FinanceCheckout::class);
    }

    private function team(): Team
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);

        return Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => 'Northwind Freight']);
    }

    private function batch(Team $team, array $over = []): LicenceBatch
    {
        $batch = LicenceBatch::create($over + ['team_id' => $team->id, 'quantity' => 3, 'interval' => 'month', 'unit_price_minor' => 9900, 'total_minor' => 29700, 'currency' => 'ZAR']);

        return $batch->fresh();
    }

    private function order(): PlatformPlanOrder
    {
        return (new PlatformPlanOrder)->forceFill(['uuid' => '6a1f9a3c-1111-4222-8333-944455556666', 'interval' => 'year', 'amount_minor' => 249000, 'currency' => 'ZAR']);
    }

    /** The answer Finance gives next. One fake reads it, so a test can change the answer between calls. */
    private mixed $reply = null;

    private bool $faked = false;

    private function answer(mixed $body, int $status = 200): void
    {
        $this->reply = [$body, $status];

        if (! $this->faked) {
            $this->faked = true;
            Http::fake(['https://finance.test/*' => fn () => Http::response($this->reply[0], $this->reply[1])]);
        }
    }

    private function refusal(Closure $attempt): string
    {
        try {
            $attempt();
        } catch (LicenceRefused $e) {
            return $e->getMessage();
        }

        $this->fail('A LicenceRefused was expected.');
    }

    // ---------------------------------------------------------------- configured / cancelEnabled

    public function test_configured_needs_the_switch_the_address_and_the_secret(): void
    {
        $this->assertTrue($this->checkout()->configured());

        foreach (['licensing.finance_connected' => false, 'licensing.finance.url' => '', 'licensing.finance.secret' => null] as $key => $value) {
            $before = config($key);
            config([$key => $value]);
            $this->assertFalse($this->checkout()->configured(), $key);
            config([$key => $before]);
        }
    }

    public function test_cancel_enabled_needs_configured_the_cancel_switch_and_a_cancel_path(): void
    {
        $this->assertTrue($this->checkout()->cancelEnabled());

        config(['licensing.finance.cancel_path' => '']);
        $this->assertFalse($this->checkout()->cancelEnabled());
        config(['licensing.finance.cancel_path' => '/api/licences/cancel', 'licensing.finance.cancel_enabled' => false]);
        $this->assertFalse($this->checkout()->cancelEnabled());
        config(['licensing.finance.cancel_enabled' => true, 'licensing.finance_connected' => false]);
        $this->assertFalse($this->checkout()->cancelEnabled(), 'Cancelling is never enabled while payments are not connected.');
    }

    // ---------------------------------------------------------------- refusals before any call

    public function test_every_method_refuses_with_its_own_sentence_when_not_connected_and_sends_nothing(): void
    {
        Http::fake();
        config(['licensing.finance_connected' => false]);
        $team = $this->team();
        $batch = $this->batch($team);

        $this->assertSame('Paid licences cannot be bought just now: payments are not connected yet. Nothing has been charged.', $this->refusal(fn () => $this->checkout()->start($batch, $team, 'Ann', 'ann@example.com')));
        $this->assertSame('Paid plans cannot be bought just now: payments are not connected yet. Nothing has been charged.', $this->refusal(fn () => $this->checkout()->startPlan($this->order(), $team, 'hr', 'team', 'Ann', 'ann@example.com')));
        $this->assertSame('Changing or cancelling a purchase online is not available yet. Nothing has been changed and nothing will stop renewing until it is.', $this->refusal(fn () => $this->checkout()->requestChange($batch, $team, null)));
        $this->assertSame('Stopping a paid plan online is not available yet. Nothing has been changed and nothing will stop renewing until it is.', $this->refusal(fn () => $this->checkout()->cancelPlan($this->order(), $team, null)));
        Http::assertNothingSent();
    }

    public function test_change_and_cancel_refuse_when_only_the_cancel_switch_is_off_while_checkout_still_works(): void
    {
        config(['licensing.finance.cancel_enabled' => false]);
        $this->answer(['checkout_url' => 'https://pay.example/c/1']);
        $team = $this->team();
        $batch = $this->batch($team);

        $this->assertStringStartsWith('Changing or cancelling a purchase online is not available yet.', $this->refusal(fn () => $this->checkout()->requestChange($batch, $team, 1)));
        $this->assertStringStartsWith('Stopping a paid plan online is not available yet.', $this->refusal(fn () => $this->checkout()->cancelPlan($this->order(), $team, '2027-01-01T00:00:00+00:00')));
        Http::assertNothingSent();
        $this->assertSame('https://pay.example/c/1', $this->checkout()->start($batch, $team, 'Ann', 'ann@example.com'));
    }

    // ---------------------------------------------------------------- what is sent

    public function test_start_sends_the_signed_batch_body_to_the_joined_address_and_returns_the_checkout_url(): void
    {
        $this->answer(['checkout_url' => 'https://pay.example/c/abc?x=1']);
        $team = $this->team();
        $batch = $this->batch($team);

        $this->assertSame('https://pay.example/c/abc?x=1', $this->checkout()->start($batch, $team, 'Ann O\'Neil', 'ann@example.com'));

        Http::assertSentCount(1);
        // The timestamp is the real clock (PHP time()), not the frozen test clock.
        Http::assertSent(function (Request $request) use ($batch, $team) {
            $expected = json_encode(['batch_uuid' => $batch->uuid, 'team_uuid' => (string) $team->uuid, 'quantity' => 3, 'interval' => 'month', 'total_minor' => 29700, 'currency' => 'ZAR', 'customer' => ['name' => 'Ann O\'Neil', 'email' => 'ann@example.com']], JSON_UNESCAPED_SLASHES);

            return $request->method() === 'POST' && $request->url() === 'https://finance.test/api/licences/checkout'
                && $request->body() === $expected
                && $request->header('X-InfoDot-Platform') === ['infodot']
                && $request->header('Accept') === ['application/json']
                && str_starts_with($request->header('Content-Type')[0], 'application/json')
                && abs((int) $request->header(Signature::TIMESTAMP_HEADER)[0] - time()) <= 5
                && $request->header(Signature::SIGNATURE_HEADER) === [Signature::sign(self::SECRET, (int) $request->header(Signature::TIMESTAMP_HEADER)[0], $expected)];
        });
    }

    public function test_start_plan_sends_the_order_as_one_unit_with_the_product_platform_and_plan(): void
    {
        $this->answer(['checkout_url' => 'https://pay.example/plan']);
        $team = $this->team();

        $this->assertSame('https://pay.example/plan', $this->checkout()->startPlan($this->order(), $team, 'hr', 'team', 'Ann', 'ann@example.com'));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://finance.test/api/licences/checkout' && $request->body() === json_encode([
            'batch_uuid' => '6a1f9a3c-1111-4222-8333-944455556666', 'team_uuid' => (string) $team->uuid, 'quantity' => 1, 'interval' => 'year',
            'total_minor' => 249000, 'currency' => 'ZAR', 'customer' => ['name' => 'Ann', 'email' => 'ann@example.com'],
            'product' => 'platform_plan', 'platform' => 'hr', 'plan' => 'team',
        ], JSON_UNESCAPED_SLASHES));
    }

    public function test_request_change_sends_cancel_for_null_and_reduce_for_a_number_with_the_period_end(): void
    {
        $this->answer(['ok' => true]);
        $team = $this->team();
        $batch = $this->batch($team);
        $batch->forceFill(['period_end' => Carbon::parse('2027-01-12 10:00:00')])->save();

        $this->checkout()->requestChange($batch, $team, null);
        $this->checkout()->requestChange($batch, $team, 2);

        $bodies = collect(Http::recorded())->map(fn ($pair) => json_decode($pair[0]->body(), true))->all();
        $this->assertSame([
            ['batch_uuid' => $batch->uuid, 'team_uuid' => (string) $team->uuid, 'action' => 'cancel', 'mode' => 'at_period_end', 'quantity_next' => null, 'effective' => '2027-01-12T10:00:00+00:00'],
            ['batch_uuid' => $batch->uuid, 'team_uuid' => (string) $team->uuid, 'action' => 'reduce', 'mode' => 'at_period_end', 'quantity_next' => 2, 'effective' => '2027-01-12T10:00:00+00:00'],
        ], $bodies);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://finance.test/api/licences/cancel');
    }

    public function test_request_change_without_a_period_end_sends_a_null_effective_date_and_ignores_the_answer_body(): void
    {
        $this->answer('not json at all');
        $team = $this->team();
        $batch = $this->batch($team);

        $this->assertNull($this->checkout()->requestChange($batch, $team, 1));
        Http::assertSent(fn (Request $request) => json_decode($request->body(), true)['effective'] === null);
    }

    public function test_cancel_plan_sends_a_cancel_with_the_effective_date_given(): void
    {
        $this->answer([]);
        $team = $this->team();

        $this->checkout()->cancelPlan($this->order(), $team, '2027-02-01T00:00:00+00:00');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://finance.test/api/licences/cancel' && $request->body() === json_encode([
            'batch_uuid' => '6a1f9a3c-1111-4222-8333-944455556666', 'team_uuid' => (string) $team->uuid, 'action' => 'cancel', 'mode' => 'at_period_end', 'quantity_next' => null, 'effective' => '2027-02-01T00:00:00+00:00',
        ], JSON_UNESCAPED_SLASHES));
    }

    // ---------------------------------------------------------------- outside-call failures

    public function test_a_connection_failure_says_the_service_did_not_answer_in_time_and_logs_unreachable(): void
    {
        Log::spy();
        Http::fake(['https://finance.test/*' => Http::failedConnection()]);
        $team = $this->team();
        $batch = $this->batch($team);

        $this->assertSame(self::NOT_ANSWERED, $this->refusal(fn () => $this->checkout()->start($batch, $team, 'Ann', 'ann@example.com')));
        Log::shouldHaveReceived('warning')->with('licence.finance_unreachable', ['what' => 'checkout', 'batch' => $batch->uuid, 'reason' => 'ConnectionException'])->once();
    }

    public function test_any_other_exception_says_the_service_could_not_be_reached_and_logs_failed(): void
    {
        Log::spy();
        Http::fake(['https://finance.test/*' => fn () => throw new RuntimeException('secret detail')]);
        $team = $this->team();
        $batch = $this->batch($team);

        $message = $this->refusal(fn () => $this->checkout()->requestChange($batch, $team, null));
        // A change may have reached Finance before it failed, so it does not claim nothing changed. Trying again is safe: Finance
        // answers a repeated cancel as "replayed".
        $this->assertSame(self::CHANGE_NOT_REACHED, $message);
        $this->assertStringNotContainsString('secret detail', $message);
        Log::shouldHaveReceived('warning')->with('licence.finance_failed', ['what' => 'change', 'batch' => $batch->uuid, 'reason' => 'RuntimeException'])->once();
    }

    public function test_a_change_that_times_out_asks_to_try_again_without_the_checkout_wording(): void
    {
        $team = $this->team();
        $batch = $this->batch($team);

        Http::fake(['https://finance.test/*' => Http::failedConnection()]);
        $this->assertSame(self::CHANGE_NOT_ANSWERED, $this->refusal(fn () => $this->checkout()->requestChange($batch, $team, 1)));
        $this->assertSame(self::CHANGE_NOT_ANSWERED, $this->refusal(fn () => $this->checkout()->cancelPlan($this->order(), $team, null)));
    }

    public function test_a_change_that_meets_finance_s_409_is_told_to_try_again(): void
    {
        $team = $this->team();
        $batch = $this->batch($team);

        // Finance's cancel answers 409 when the subscription is not ready to change yet (try again), not a reference conflict.
        Http::fake(['https://finance.test/*' => Http::response(['error' => 'subscription_not_ready'], 409)]);
        $this->assertSame(self::CHANGE_NOT_READY, $this->refusal(fn () => $this->checkout()->requestChange($batch, $team, 1)));
        $this->assertSame(self::CHANGE_NOT_READY, $this->refusal(fn () => $this->checkout()->cancelPlan($this->order(), $team, null)));
    }

    public function test_a_409_is_a_reference_conflict_and_is_not_logged(): void
    {
        Log::spy();
        $this->answer(['checkout_url' => 'https://pay.example/c/1'], 409);
        $team = $this->team();

        $this->assertSame(self::CONFLICT, $this->refusal(fn () => $this->checkout()->startPlan($this->order(), $team, 'hr', 'team', 'Ann', 'ann@example.com')));
        Log::shouldNotHaveReceived('warning');
    }

    public function test_any_other_unsuccessful_status_could_not_start_and_logs_the_status(): void
    {
        $team = $this->team();
        $batch = $this->batch($team);

        foreach ([400, 401, 422, 500, 503] as $status) {
            Log::spy();
            $this->answer(['checkout_url' => 'https://pay.example/c/1'], $status);
            $this->assertSame(self::NOT_STARTED, $this->refusal(fn () => $this->checkout()->start($batch, $team, 'Ann', 'ann@example.com')), (string) $status);
            Log::shouldHaveReceived('warning')->with('licence.finance_refused', ['what' => 'checkout', 'batch' => $batch->uuid, 'status' => $status])->once();
        }
    }

    public function test_the_change_and_plan_change_calls_say_nothing_was_changed_and_name_their_own_operation_in_the_log(): void
    {
        Log::spy();
        $this->answer([], 500);
        $team = $this->team();
        $batch = $this->batch($team);
        $notChanged = 'The payment service could not make this change just now. Nothing has been changed. Please try again in a few minutes.';

        $this->assertSame($notChanged, $this->refusal(fn () => $this->checkout()->requestChange($batch, $team, 1)));
        $this->assertSame($notChanged, $this->refusal(fn () => $this->checkout()->cancelPlan($this->order(), $team, null)));
        Log::shouldHaveReceived('warning')->with('licence.finance_refused', ['what' => 'change', 'batch' => $batch->uuid, 'status' => 500])->once();
        Log::shouldHaveReceived('warning')->with('licence.finance_refused', ['what' => 'plan_change', 'batch' => '6a1f9a3c-1111-4222-8333-944455556666', 'status' => 500])->once();
    }

    // ---------------------------------------------------------------- which checkout addresses are accepted

    public function test_unusable_checkout_answers_are_refused_with_the_no_address_sentence_and_logged(): void
    {
        $team = $this->team();
        $batch = $this->batch($team);

        $answers = [
            'no field' => ['ok' => true],
            'not a string' => ['checkout_url' => 123],
            'null' => ['checkout_url' => null],
            'other scheme' => ['checkout_url' => 'ftp://pay.example/c/1'],
            'script' => ['checkout_url' => 'javascript:alert(1)'],
            'credentials' => ['checkout_url' => 'https://user:pw@pay.example/c/1'],
            'user only' => ['checkout_url' => 'https://user@pay.example/c/1'],
            'no host' => ['checkout_url' => '/relative/path'],
            'too long' => ['checkout_url' => 'https://pay.example/'.str_repeat('a', 1982)],
            'not json' => 'plain text',
            'a json string' => '"https://pay.example/c/1"',
        ];

        Log::spy();
        foreach ($answers as $label => $body) {
            $this->answer($body);
            $this->assertSame(self::NO_ADDRESS, $this->refusal(fn () => $this->checkout()->start($batch, $team, 'Ann', 'ann@example.com')), $label);
        }
        Log::shouldHaveReceived('warning')->with('licence.checkout_answer_unusable', ['batch' => $batch->uuid])->times(count($answers));
    }

    public function test_an_address_of_exactly_2000_characters_is_accepted(): void
    {
        $url = 'https://pay.example/'.str_repeat('a', 1980);
        $this->assertSame(2000, strlen($url));
        $this->answer(['checkout_url' => $url]);
        $team = $this->team();

        $this->assertSame($url, $this->checkout()->start($this->batch($team), $team, 'Ann', 'ann@example.com'));
    }

    public function test_plain_http_is_accepted_only_in_local_and_testing(): void
    {
        $this->answer(['checkout_url' => 'http://pay.example/c/1']);
        $team = $this->team();
        $batch = $this->batch($team);

        $this->assertSame('testing', app()->environment());
        $this->assertSame('http://pay.example/c/1', $this->checkout()->start($batch, $team, 'Ann', 'ann@example.com'));

        $this->app['env'] = 'production';
        try {
            $this->assertSame(self::NO_ADDRESS, $this->refusal(fn () => $this->checkout()->start($batch, $team, 'Ann', 'ann@example.com')));
            $this->assertSame(self::NO_ADDRESS, $this->refusal(fn () => $this->checkout()->startPlan($this->order(), $team, 'hr', 'team', 'Ann', 'ann@example.com')));
            $this->answer(['checkout_url' => 'https://pay.example/c/1']);
            $this->assertSame('https://pay.example/c/1', $this->checkout()->start($batch, $team, 'Ann', 'ann@example.com'));
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    // ---------------------------------------------------------------- nothing stored

    public function test_a_failed_checkout_stores_nothing_and_a_retry_reuses_the_same_pending_batch(): void
    {
        $this->goLive();
        config([
            'licensing.included_seats' => 1, 'licensing.price.amount_minor_units' => 9900, 'licensing.price.annual_amount_minor_units' => 99000, 'licensing.price.currency' => 'ZAR',
        ]);
        $team = $this->team();
        $owner = $team->owner;
        $owner->forceFill(['current_team_id' => $team->id])->save();

        Http::fake(['https://finance.test/*' => Http::sequence()->pushFailedConnection()->push(['checkout_url' => 'https://pay.example/c/9'])]);

        $this->assertSame(self::NOT_ANSWERED, $this->refusal(fn () => app(LicenceBatches::class)->startPurchase($team, $owner, 2, 'month')));
        $this->assertSame(1, LicenceBatch::where('team_id', $team->id)->count(), 'The pending batch is made before Finance is asked.');
        $first = LicenceBatch::where('team_id', $team->id)->sole();
        $this->assertSame('pending', $first->status);
        $this->assertSame(1, TeamLicenceEvent::where('team_id', $team->id)->where('type', 'batch_created')->count());

        $result = app(LicenceBatches::class)->startPurchase($team, $owner, 2, 'month');
        $this->assertSame('https://pay.example/c/9', $result['url']);
        $this->assertSame($first->id, $result['batch']->id, 'The retry reuses the same pending batch.');
        $this->assertSame(1, LicenceBatch::where('team_id', $team->id)->count());
        $this->assertSame('pending', $first->fresh()->status, 'A checkout address never activates anything.');
        $this->assertSame(1, TeamLicenceEvent::where('team_id', $team->id)->count());
    }
}
