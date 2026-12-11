<?php

namespace Tests\Feature\Commercial;

use App\Models\LicenceBatch;
use App\Models\PaymentEventRefusal;
use App\Models\PlatformPaymentConfirmation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SellsInLiveMode;
use Tests\Feature\Licensing\LicenceTestCase;

/**
 * Commercial readiness C6: the admin money view. A payment confirmed while InfoDot is not live is a test payment, marked and never counted
 * as money received; companies in grace and recent failures, refunds and cancellations are shown; a signed event InfoDot refuses is recorded
 * for the channel's health; only a platform administrator reads it, and the page has nothing that refunds, retries or cancels.
 */
class MoneyViewTest extends LicenceTestCase
{
    use SellsInLiveMode;

    private function page(?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->administrator())->get(route('admin.platforms.payments'));
    }

    public function test_a_payment_confirmed_before_live_is_a_test_payment_and_is_not_counted(): void
    {
        $this->goLive();
        $team = $this->company();
        $test = $this->pending($team, 1);
        $real = $this->pending($team, 2);

        config(['commercial.force_off' => true]);
        $this->finance($this->licenceEvent($test, 'paid'))->assertOk();
        config(['commercial.force_off' => false]);
        $this->finance($this->licenceEvent($real, 'paid'))->assertOk();

        $this->assertSame([true, false], PlatformPaymentConfirmation::orderBy('id')->pluck('test_mode')->all());

        $this->page()->assertOk()
            ->assertSee('data-money-test', false)
            ->assertSee(Money::format($real->fresh()->total_minor, 'ZAR'))
            ->assertSee('in 1 payment')
            ->assertSee('1 event, marked Test below and not counted')
            ->assertSee('InfoDot is live: payments confirmed from now on count as money received.');
    }

    public function test_before_live_the_page_says_every_payment_is_a_test(): void
    {
        $this->page()->assertOk()->assertSee('data-money-mode', false)->assertSee('Any payment confirmed now is a test payment')
            ->assertSee('Dot.Finance has not confirmed any payment yet.');
    }

    public function test_companies_in_grace_and_recent_problems_are_shown(): void
    {
        $this->goLive();
        $team = $this->company();
        $batch = $this->paid($team, 3);
        $this->finance($this->licenceEvent($batch, 'payment_failed'))->assertOk();

        $this->assertSame(LicenceBatch::GRACE, $batch->fresh()->status);

        $this->page()->assertOk()->assertSee('data-money-attention', false)->assertSee($team->name)->assertSee('Payment not received')
            ->assertSeeInOrder(['Licence purchases in grace now', '1'])->assertSeeInOrder(['Failed payments, last 30 days', '1']);
    }

    public function test_a_refused_signed_event_is_recorded_for_the_channels_health(): void
    {
        $this->goLive();
        $team = $this->company();
        $batch = $this->pending($team, 1);

        $this->finance($this->licenceEvent($batch, 'paid', ['batch_uuid' => (string) Str::uuid()]))->assertStatus(422);
        $this->finance(['kind' => 'licence_batch', 'event_id' => 'lic-shape', 'type' => 'paid'])->assertStatus(400);
        $this->finance(['event_id' => 'x'], 'wrong-key')->assertStatus(401);

        $this->assertSame(2, PaymentEventRefusal::count(), 'An unsigned call is not recorded: anyone could fill the table.');
        $refused = PaymentEventRefusal::orderBy('id')->first();
        $this->assertSame(['licence', 'paid'], [$refused->kind, $refused->type]);

        $this->page()->assertOk()->assertSee('data-money-health', false)->assertSeeInOrder(['Refused, last 30 days', '2'])
            ->assertSee('unknown batch, or a batch of another company')->assertSee('The event was not in the agreed shape.');
    }

    public function test_only_an_administrator_reads_it_and_it_changes_nothing(): void
    {
        $this->page(User::factory()->create())->assertForbidden();

        $html = $this->page()->assertOk()->getContent();
        $this->assertStringNotContainsString('refund', strtolower(implode(' ', array_map(fn ($m) => $m, preg_match_all('/<button[^>]*>([^<]*)</', $html, $m) ? $m[1] : []))));
        $this->assertSame(0, preg_match('/<form[^>]+action="[^"]*payments/', $html), 'The money view has no form of its own.');
    }
}
