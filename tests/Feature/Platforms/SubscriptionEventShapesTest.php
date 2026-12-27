<?php

namespace Tests\Feature\Platforms;

use App\Models\LicenceBatch;
use App\Models\PlatformEntitlement;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Licensing\LicenceTestCase;

/**
 * Refactoring Phase 3c: the shape rules for both kinds of signed Dot.Finance event (platform subscriptions and paid
 * user licences), one rule at a time, pinned before the controller's two shape checks are broken into steps. A body
 * that breaks a rule is a 400 and changes nothing; a body that keeps them all gets past the shape check (not a 400).
 */
class SubscriptionEventShapesTest extends LicenceTestCase
{
    private function iso(string $modify): string
    {
        return now()->modify($modify)->toIso8601String();
    }

    /** @return array<string, array{0: string, 1: Closure(array<string, mixed>): array<string, mixed>, 2: bool}> */
    public static function platformBodies(): array
    {
        $without = fn (string ...$keys) => fn (array $b) => array_diff_key($b, array_flip($keys));
        $with = fn (array $over) => fn (array $b) => $over + $b;

        return [
            'company uuid missing' => ['paid', $without('company_uuid'), false],
            'company uuid too long' => ['paid', $with(['company_uuid' => str_repeat('a', 37)]), false],
            'platform empty' => ['paid', $with(['platform' => '']), false],
            'platform too long' => ['paid', $with(['platform' => str_repeat('p', 41)]), false],
            'plan empty' => ['paid', $with(['plan' => '']), false],
            'plan not text' => ['paid', $with(['plan' => 5]), false],
            'bundle too long' => ['paid', $with(['bundle' => str_repeat('b', 61)]), false],
            'reference too long' => ['paid', $with(['reference' => str_repeat('r', 121)]), false],
            'event id too long' => ['paid', $with(['event_id' => str_repeat('e', 101)]), false],
            'event id with a colon and dots' => ['paid', $with(['event_id' => 'evt:1.a_b-c']), true],
            'occurred_at a date only' => ['paid', $with(['occurred_at' => now()->toDateString()]), false],
            'occurred_at not a real day' => ['paid', $with(['occurred_at' => '2026-13-45T00:00:00Z']), false],
            'occurred_at in 2200' => ['paid', $with(['occurred_at' => '2200-01-01T00:00:00Z']), false],
            'grace_until not a date' => ['payment_failed', $with(['grace_until' => 'soon']), false],
            'grace_until a real date' => ['payment_failed', $with(['grace_until' => now()->addDays(3)->toIso8601String()]), true],
            'currency without an amount' => ['cancelled', $with(['currency' => 'ZAR']), true],
            'amount without a currency' => ['cancelled', $with(['amount_minor' => 5]), false],
            'refund of nothing' => ['refunded', $with(['amount_minor' => 0]), true],
            'refund with no amount' => ['refunded', $without('amount_minor', 'currency'), false],
            'refund below zero' => ['refunded', $with(['amount_minor' => -1]), false],
            'failed with no money fields' => ['payment_failed', fn (array $b) => $b, true],
            'renewal without a period end' => ['renewed', $without('period_end'), false],
            'cancellation without a period end' => ['cancelled', fn (array $b) => $b, true],
        ];
    }

    /** @param Closure(array<string, mixed>): array<string, mixed> $change */
    #[DataProvider('platformBodies')]
    public function test_a_platform_event_shape(string $event, Closure $change, bool $wellFormed): void
    {
        $this->plan('hr');
        $body = $change($this->paymentEvent($this->company(), $event));

        $response = $this->finance($body);

        if ($wellFormed) {
            $this->assertNotSame(400, $response->status());
        } else {
            $response->assertStatus(400)->assertExactJson(['error' => 'bad_request']);
            $this->assertSame(0, PlatformEntitlement::count());
        }
    }

    /** @return array<string, array{0: string, 1: Closure(array<string, mixed>): array<string, mixed>, 2: bool}> */
    public static function licenceBodies(): array
    {
        $without = fn (string ...$keys) => fn (array $b) => array_diff_key($b, array_flip($keys));
        $with = fn (array $over) => fn (array $b) => $over + $b;

        return [
            'no type' => ['paid', $without('type'), false],
            'team uuid not a uuid' => ['paid', $with(['team_uuid' => 'not-a-uuid']), false],
            'batch uuid one short' => ['paid', fn (array $b) => ['batch_uuid' => substr($b['batch_uuid'], 1)] + $b, false],
            'reference too long' => ['paid', $with(['paystack_reference' => str_repeat('r', 121)]), false],
            'quantity over 1000' => ['paid', $with(['quantity' => 1001]), false],
            'year interval spelled out' => ['paid', $with(['interval' => 'annual']), false],
            'currency without an amount on a payment' => ['paid', $without('amount_minor'), false],
            'period end before start' => ['paid', fn (array $b) => ['period_start' => $b['period_end']] + $b, false],
            'period start not a real day' => ['paid', $with(['period_start' => '2026-13-45T00:00:00Z']), false],
            'period start a date only' => ['paid', $with(['period_start' => now()->toDateString()]), false],
            'occurred_at not a date' => ['paid', $with(['occurred_at' => 'yesterday']), false],
            'occurred_at a real date' => ['paid', $with(['occurred_at' => now()->toIso8601String()]), true],
            'failure with no money or period' => ['payment_failed', fn (array $b) => $b, true],
            'cancellation with a zero amount' => ['cancelled', $with(['amount_minor' => 0, 'currency' => 'ZAR']), true],
            'refund with a lowercase currency' => ['refunded', $with(['amount_minor' => 10, 'currency' => 'zar']), false],
        ];
    }

    /** @param Closure(array<string, mixed>): array<string, mixed> $change */
    #[DataProvider('licenceBodies')]
    public function test_a_licence_event_shape(string $type, Closure $change, bool $wellFormed): void
    {
        $batch = $this->pending($this->company(), 1);
        $response = $this->finance($change($this->licenceEvent($batch, $type)));

        if ($wellFormed) {
            $this->assertNotSame(400, $response->status());
        } else {
            $response->assertStatus(400)->assertExactJson(['error' => 'bad_request']);
            $this->assertSame('pending', LicenceBatch::findOrFail($batch->id)->status);
        }
    }

    public function test_a_body_with_a_kind_is_never_read_as_a_platform_event(): void
    {
        $this->plan('hr');

        $this->finance(['kind' => null] + $this->paymentEvent($this->company()))->assertStatus(400);
        $this->assertSame(0, PlatformEntitlement::count());
    }
}
