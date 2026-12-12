<?php

namespace Tests\Feature\Commercial;

use App\Models\PlatformEntitlement;
use App\Models\PlatformPlanOrder;
use App\Models\Team;
use App\Support\Knowledge\Signature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SellsInLiveMode;
use Tests\Feature\Platforms\AdminCentreTestCase;

/**
 * Commercial readiness C8: buying and stopping a paid platform plan through Dot.Finance's signed checkout. Only the owner, only in live
 * mode with Finance connected, the price is the plan's own, a repeat reuses the order, nothing opens until Finance confirms, and stopping
 * tells Finance first and keeps the paid time.
 */
class PlanPurchasesTest extends AdminCentreTestCase
{
    use SellsInLiveMode;

    private function connectFinance(): void
    {
        config([
            'licensing.finance_connected' => true, 'licensing.finance.url' => 'https://finance.test', 'licensing.finance.secret' => 'platform-secret',
            'licensing.finance.cancel_enabled' => true, 'licensing.finance.cancel_path' => '/api/licences/cancel',
        ]);
    }

    private function entitlement(Team $team): ?PlatformEntitlement
    {
        return PlatformEntitlement::where('team_id', $team->id)->where('platform_key', 'hr')->first();
    }

    private function buy(Team $team, string $plan = 'team'): TestResponse
    {
        return $this->actingAs($team->owner)->post(route('platforms.buy', ['platform' => 'hr']), ['company' => $team->uuid, 'plan' => $plan]);
    }

    public function test_before_live_nothing_can_be_bought_and_the_page_says_so(): void
    {
        $this->connectFinance();
        $team = $this->company();
        $this->plan('hr');
        Http::fake();

        $this->actingAs($team->owner)->get('/platforms/hr')->assertOk()->assertSee('data-paid-not-open', false)->assertDontSee('data-plan-buy', false);
        $this->actingAs($team->owner)->get(route('platforms.buy.confirm', ['platform' => 'hr']))->assertOk()
            ->assertSee('data-plan-not-open', false)->assertDontSee('Go to payment');
        $this->buy($team)->assertRedirect(route('platforms.show', ['platform' => 'hr']))->assertSessionHas('status', 'Paid plans are not on sale yet. Nothing has been charged.');

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/api/licences/checkout'));
        $this->assertSame(0, PlatformPlanOrder::count());
        $this->assertNull($this->entitlement($team));
    }

    public function test_in_live_mode_the_owner_is_sent_to_finances_checkout_at_the_plans_own_price_once(): void
    {
        $this->goLive();
        $this->connectFinance();
        $team = $this->company();
        $this->plan('hr');
        Http::fake(['finance.test/*' => Http::response(['checkout_url' => 'https://checkout.paystack.test/abc'], 200)]);

        $this->actingAs($team->owner)->get('/platforms/hr')->assertOk()->assertSee('data-plan-buy', false);
        $this->actingAs($team->owner)->get(route('platforms.buy.confirm', ['platform' => 'hr']))->assertOk()
            ->assertSee('ZAR 249.00')->assertSee('charged now and then every month until you stop it')->assertSee('Go to payment');

        $this->buy($team)->assertRedirect('https://checkout.paystack.test/abc');
        $this->buy($team)->assertRedirect('https://checkout.paystack.test/abc');

        $order = PlatformPlanOrder::sole();
        $this->assertSame([PlatformPlanOrder::PENDING, 24900, 'ZAR', 'month'], [$order->status, $order->amount_minor, $order->currency, $order->interval]);
        $this->assertSame(PlatformEntitlement::PENDING, $this->entitlement($team)->status, 'Nothing opens before Finance confirms.');

        Http::assertSent(function (Request $r) use ($team, $order) {
            $b = $r->data();
            $ts = (int) $r->header('X-InfoDot-Timestamp')[0];

            return $r->url() === 'https://finance.test/api/licences/checkout' && $b['product'] === 'platform_plan' && $b['platform'] === 'hr' && $b['plan'] === 'team'
                && $b['batch_uuid'] === $order->uuid && $b['team_uuid'] === $team->uuid && $b['quantity'] === 1 && $b['total_minor'] === 24900
                && $r->header('X-InfoDot-Signature')[0] === Signature::sign('platform-secret', $ts, $r->body());
        });
        $checkouts = collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/licences/checkout'));
        $this->assertSame(2, $checkouts->count());
        $this->assertSame([$order->uuid], $checkouts->map(fn ($pair) => $pair[0]->data()['batch_uuid'])->unique()->values()->all(), 'A repeat reuses the same order, which Finance answers with the same checkout.');
    }

    public function test_only_the_owner_buys(): void
    {
        $this->goLive();
        $this->connectFinance();
        $team = $this->company();
        $this->plan('hr');
        $admin = $this->memberOf($team, 'admin');
        Http::fake();

        $this->actingAs($admin)->get(route('platforms.buy.confirm', ['platform' => 'hr']))->assertForbidden();
        $this->actingAs($admin)->post(route('platforms.buy', ['platform' => 'hr']), ['company' => $team->uuid, 'plan' => 'team'])->assertForbidden();
        $this->actingAs($admin)->get('/platforms/hr')->assertOk()->assertSee('data-plan-owner-only', false);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/api/licences/checkout'));
    }

    public function test_finances_signed_payment_opens_the_plan_and_the_return_page_says_so(): void
    {
        $this->goLive();
        $this->connectFinance();
        $team = $this->company();
        $this->plan('hr');
        Http::fake(['finance.test/*' => Http::response(['checkout_url' => 'https://checkout.paystack.test/abc'], 200)]);
        $this->buy($team);
        $order = PlatformPlanOrder::sole();
        $reference = 'pln_'.str_replace('-', '', $order->uuid);

        // Paystack sends the owner back to the licence return address; it is passed on to the plan's own page.
        $this->actingAs($team->owner)->get(route('licences.return', ['result' => 'success', 'reference' => $reference]))
            ->assertRedirect(route('platforms.return', ['result' => 'success', 'reference' => $reference]));
        $this->actingAs($team->owner)->get(route('platforms.return', ['result' => 'success', 'reference' => $reference]))->assertOk()
            ->assertSee('data-plan-return="waiting"', false);

        $this->deliver($this->paymentEvent($team, 'paid', ['plan' => 'team']), $this->financeKey())->assertOk()->assertJson(['status' => 'applied']);

        $this->assertSame(PlatformPlanOrder::PAID, $order->fresh()->status);
        $this->assertSame([PlatformEntitlement::ACTIVE, 'paid'], [$this->entitlement($team)->status, $this->entitlement($team)->source]);
        $this->actingAs($team->owner)->get(route('platforms.return', ['reference' => $reference]))->assertOk()->assertSee('data-plan-return="paid"', false);
        $this->actingAs($this->person())->get(route('platforms.return', ['reference' => $reference]))->assertNotFound();

        // Already paying: a second purchase is refused rather than charging twice.
        $this->buy($team)->assertSessionHas('status', 'The company already pays for this platform. Changing to another plan is not available online yet. Nothing has been charged.');
    }

    public function test_stopping_tells_finance_first_and_keeps_the_paid_time(): void
    {
        $this->goLive();
        $this->connectFinance();
        $team = $this->company();
        $this->plan('hr');
        Http::fake(['finance.test/api/licences/checkout' => Http::response(['checkout_url' => 'https://checkout.paystack.test/abc'], 200), 'finance.test/api/licences/cancel' => Http::response(['status' => 'scheduled'], 200)]);
        $this->buy($team);
        $this->deliver($this->paymentEvent($team, 'paid', ['plan' => 'team']), $this->financeKey())->assertOk();
        $order = PlatformPlanOrder::sole();

        $this->actingAs($team->owner)->get('/platforms/hr')->assertOk()->assertSee('data-plan-paid', false)->assertSee('Stop paying for it');
        $this->actingAs($team->owner)->get(route('platforms.stop.confirm', ['platform' => 'hr']))->assertOk()
            ->assertSee('The plan stops renewing.')->assertSee('The time already paid is not refunded.');

        $this->actingAs($team->owner)->post(route('platforms.stop', ['platform' => 'hr']), ['company' => $team->uuid])
            ->assertRedirect(route('platforms.show', ['platform' => 'hr']))->assertSessionHas('status', fn ($s) => str_contains($s, 'will not renew') && str_contains($s, 'It stays open until'));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://finance.test/api/licences/cancel' && $r->data()['batch_uuid'] === $order->uuid && $r->data()['mode'] === 'at_period_end');
        $e = $this->entitlement($team);
        $this->assertSame(PlatformEntitlement::CANCELLED, $e->status);
        $this->assertNull($e->ended_at, 'Paid time is kept to the end of the period.');
        $this->assertSame(PlatformPlanOrder::ENDED, $order->fresh()->status);
    }

    public function test_if_finance_cannot_be_told_nothing_stops(): void
    {
        $this->goLive();
        $this->connectFinance();
        $team = $this->company();
        $this->plan('hr');
        Http::fake(['finance.test/api/licences/checkout' => Http::response(['checkout_url' => 'https://checkout.paystack.test/abc'], 200), 'finance.test/api/licences/cancel' => Http::response([], 500)]);
        $this->buy($team);
        $this->deliver($this->paymentEvent($team, 'paid', ['plan' => 'team']), $this->financeKey())->assertOk();

        $this->actingAs($team->owner)->post(route('platforms.stop', ['platform' => 'hr']), ['company' => $team->uuid])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Nothing has been charged') || str_contains($s, 'could not start this just now'));
        $this->assertSame(PlatformEntitlement::ACTIVE, $this->entitlement($team)->status);
    }
}
