<?php

namespace Tests\Feature\PointsLicensing;

use App\Models\User;
use App\Services\Points\PointsClient;
use App\Services\Points\RedemptionRefusedException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Points\FakesDopemine;
use Tests\TestCase;

/**
 * Refactoring Phase 5c: pins RedemptionRefusedException, the points service's "no": every documented reason, the exact sentence written for
 * each, which numbers are read from the answer (and how they are cleaned), and how the Retry-After header and body combine.
 */
class RedemptionRefusedExceptionPinTest extends TestCase
{
    use FakesDopemine;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->fakeDopemine();
    }

    public function test_the_documented_codes_are_these_seven_in_this_order(): void
    {
        $this->assertSame([
            'reward_unavailable', 'insufficient_points', 'out_of_stock', 'monthly_limit_reached', 'idempotency_key_reused', 'validation_failed', 'rate_limited',
        ], RedemptionRefusedException::CODES);
        $this->assertTrue(is_subclass_of(RedemptionRefusedException::class, RuntimeException::class));
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function plainRefusals(): array
    {
        return [
            'reward gone' => ['reward_unavailable', 'reward_unavailable', 'That reward is not available any more. Nothing was spent.'],
            'out of stock' => ['out_of_stock', 'out_of_stock', 'That reward has just run out. Nothing was spent.'],
            'monthly limit' => ['monthly_limit_reached', 'monthly_limit_reached', 'This reward has reached its limit for this month. Nothing was spent. Try again next month.'],
            'key reused' => ['idempotency_key_reused', 'idempotency_key_reused', 'This form was already used for a different reward. Nothing was spent. Reload the page and try again.'],
            'validation' => ['validation_failed', 'validation_failed', 'We could not process that request. Nothing was spent. Reload the page and try again.'],
            'unknown code' => ['brand_new_code', 'validation_failed', 'We could not process that request. Nothing was spent. Reload the page and try again.'],
            'empty code' => ['', 'validation_failed', 'We could not process that request. Nothing was spent. Reload the page and try again.'],
        ];
    }

    #[DataProvider('plainRefusals')]
    public function test_each_code_without_numbers_has_its_exact_sentence_and_no_numbers(string $code, string $reason, string $message): void
    {
        $e = RedemptionRefusedException::fromCode($code, ['points_needed' => 20, 'balance' => 5, 'retry_after' => 60, 'message' => 'raw upstream text'], 120);

        $this->assertSame($reason, $e->reason);
        $this->assertSame($message, $e->getMessage());
        $this->assertNull($e->pointsNeeded);
        $this->assertNull($e->balance);
        $this->assertNull($e->retryAfter);
    }

    public function test_not_enough_points_with_both_numbers_names_them_with_thousands_separators(): void
    {
        $e = RedemptionRefusedException::fromCode('insufficient_points', ['points_needed' => 12500, 'balance' => '1500']);

        $this->assertSame('insufficient_points', $e->reason);
        $this->assertSame('You do not have enough points for this reward. It costs 12,500 and you have 1,500. Nothing was spent.', $e->getMessage());
        $this->assertSame([12500, 1500], [$e->pointsNeeded, $e->balance]);
        $this->assertNull($e->retryAfter);
    }

    public function test_not_enough_points_with_one_number_missing_says_no_numbers_but_keeps_the_one_it_had(): void
    {
        $e = RedemptionRefusedException::fromCode('insufficient_points', ['points_needed' => 20]);

        $this->assertSame('You do not have enough points for this reward. Nothing was spent.', $e->getMessage());
        $this->assertSame(20, $e->pointsNeeded);
        $this->assertNull($e->balance);

        $e = RedemptionRefusedException::fromCode('insufficient_points', ['balance' => 5, 'points_needed' => 'twenty']);
        $this->assertSame('You do not have enough points for this reward. Nothing was spent.', $e->getMessage());
        $this->assertNull($e->pointsNeeded, 'A non-numeric value is not read.');
        $this->assertSame(5, $e->balance);
    }

    public function test_numbers_are_clamped_at_zero_and_truncated_to_whole_points(): void
    {
        $e = RedemptionRefusedException::fromCode('insufficient_points', ['points_needed' => '-40', 'balance' => 7.9]);

        $this->assertSame('You do not have enough points for this reward. It costs 0 and you have 7. Nothing was spent.', $e->getMessage());
        $this->assertSame([0, 7], [$e->pointsNeeded, $e->balance]);
    }

    public function test_rate_limited_rounds_the_wait_up_to_whole_minutes_and_never_below_one(): void
    {
        $base = 'You have made a lot of redemption requests in a short time. Nothing was spent.';

        foreach ([1 => 1, 30 => 1, 60 => 1, 61 => 2, 1800 => 30, 3601 => 61] as $seconds => $minutes) {
            $e = RedemptionRefusedException::fromCode('rate_limited', ['retry_after' => $seconds]);
            $this->assertSame($base." Try again in about {$minutes} minute(s).", $e->getMessage(), "{$seconds} seconds");
            $this->assertSame($seconds, $e->retryAfter);
        }
    }

    public function test_rate_limited_without_any_wait_says_try_again_later(): void
    {
        $e = RedemptionRefusedException::fromCode('rate_limited', []);

        $this->assertSame('rate_limited', $e->reason);
        $this->assertSame('You have made a lot of redemption requests in a short time. Nothing was spent. Try again later.', $e->getMessage());
        $this->assertNull($e->retryAfter);
        $this->assertNull($e->pointsNeeded);
        $this->assertNull($e->balance);
    }

    public function test_the_body_wait_wins_over_the_header_and_the_header_is_used_only_when_the_body_has_none(): void
    {
        $this->assertSame(300, RedemptionRefusedException::fromCode('rate_limited', ['retry_after' => 300], 900)->retryAfter);

        $fromHeader = RedemptionRefusedException::fromCode('rate_limited', ['retry_after' => 'soon'], 900);
        $this->assertSame(900, $fromHeader->retryAfter);
        $this->assertStringEndsWith('Try again in about 15 minute(s).', $fromHeader->getMessage());
    }

    public function test_a_body_wait_of_zero_or_less_falls_back_to_a_valid_header(): void
    {
        $e = RedemptionRefusedException::fromCode('rate_limited', ['retry_after' => 0], 900);

        $this->assertSame(900, $e->retryAfter, 'Zero says nothing about the wait, so the header is used.');
        $this->assertStringEndsWith('Nothing was spent. Try again in about 15 minute(s).', $e->getMessage());

        $negative = RedemptionRefusedException::fromCode('rate_limited', ['retry_after' => -30], 900);
        $this->assertSame(900, $negative->retryAfter, 'A negative wait falls back to the header too.');

        $none = RedemptionRefusedException::fromCode('rate_limited', ['retry_after' => 0]);
        $this->assertSame(0, $none->retryAfter);
        $this->assertStringEndsWith('Nothing was spent. Try again later.', $none->getMessage());
        $this->assertStringEndsWith('Try again later.', $negative->getMessage());

        $zeroHeader = RedemptionRefusedException::fromCode('rate_limited', [], 0);
        $this->assertSame(0, $zeroHeader->retryAfter);
        $this->assertStringEndsWith('Try again later.', $zeroHeader->getMessage());
    }

    public function test_the_constructor_carries_whatever_it_is_given(): void
    {
        $e = new RedemptionRefusedException('out_of_stock', 'Own words.', 1, 2, 3);

        $this->assertSame(['out_of_stock', 'Own words.', 1, 2, 3], [$e->reason, $e->getMessage(), $e->pointsNeeded, $e->balance, $e->retryAfter]);
        $this->assertSame(0, $e->getCode());
    }

    public function test_through_the_client_a_digit_retry_after_header_is_used_and_a_date_header_is_ignored(): void
    {
        $this->upstream['POST /api/points/redemptions'] = Http::response(['code' => 'rate_limited'], 429, ['Retry-After' => '125']);
        $e = $this->refusalOf();
        $this->assertSame(125, $e->retryAfter);
        $this->assertSame('You have made a lot of redemption requests in a short time. Nothing was spent. Try again in about 3 minute(s).', $e->getMessage());

        $this->upstream['POST /api/points/redemptions'] = Http::response(['code' => 'rate_limited'], 429, ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']);
        $e = $this->refusalOf();
        $this->assertNull($e->retryAfter);
        $this->assertStringEndsWith('Try again later.', $e->getMessage());
    }

    public function test_through_the_client_a_listed_code_is_a_refusal_whatever_the_http_status(): void
    {
        $this->upstream['POST /api/points/redemptions'] = Http::response(['code' => 'out_of_stock', 'message' => 'raw upstream text'], 400);
        $e = $this->refusalOf();
        $this->assertSame('out_of_stock', $e->reason);
        $this->assertSame('That reward has just run out. Nothing was spent.', $e->getMessage());
    }

    private function refusalOf(): RedemptionRefusedException
    {
        try {
            app(PointsClient::class)->redeem(User::factory()->create(), 3, 'form-key-0123456789abcdef');
        } catch (RedemptionRefusedException $e) {
            return $e;
        }

        $this->fail('A refusal was expected.');
    }
}
