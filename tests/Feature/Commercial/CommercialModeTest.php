<?php

namespace Tests\Feature\Commercial;

use App\Models\LicenceBatch;
use App\Models\PlatformCatalogueEvent;
use App\Services\Commercial\CommercialMode;
use App\Services\Gigs\GigPayments;
use App\Services\Gigs\GigRefused;
use App\Services\Licensing\LicenceBatches;
use App\Services\Licensing\LicenceRefused;
use App\Services\Licensing\SeatLedger;
use App\Support\Knowledge\Signature;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Licensing\LicenceTestCase;

/**
 * Commercial readiness C2: whether InfoDot takes money. Preparation is the default and holds every new payment; only a platform
 * administrator moves the mode, with the mode's name typed and a reason, and each move is an audit row; the emergency stop on the
 * server holds preparation whatever was chosen; Dot.Finance reads the mode through a signed, path-bound call.
 */
class CommercialModeTest extends LicenceTestCase
{
    private const FINANCE_SECRET = 'finance-secret-for-tests';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'licensing.finance_connected' => true, 'licensing.finance.url' => 'https://finance.example.test', 'licensing.finance.secret' => self::FINANCE_SECRET,
            'gigs.payments.enabled' => true, 'gigs.payments.url' => 'https://finance.example.test', 'gigs.payments.secret' => 'gig-secret',
        ]);
        Http::fake(['finance.example.test/*' => Http::response(['checkout_url' => 'https://checkout.paystack.com/abc', 'authorization_url' => 'https://checkout.paystack.com/abc', 'reference' => 'r1'])]);
    }

    private function move(string $to, ?string $confirmation = null, string $reason = self::WHY, $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->administrator())->post(route('admin.platforms.commercial.update'), ['mode' => $to, 'confirmation' => $confirmation ?? $to, 'reason' => $reason]);
    }

    private function modeRead(?string $secret = self::FINANCE_SECRET, string $signedPath = '/api/commercial/mode', ?int $ts = null): TestResponse
    {
        $headers = Signature::readHeaders((string) $secret, 'GET', $signedPath, '', $ts);

        return $this->call('GET', '/api/commercial/mode', [], [], [], ['HTTP_X_INFODOT_TIMESTAMP' => $headers[Signature::TIMESTAMP_HEADER], 'HTTP_X_INFODOT_SIGNATURE' => $headers[Signature::SIGNATURE_HEADER]]);
    }

    public function test_an_empty_record_means_preparation_and_nothing_can_be_bought(): void
    {
        $mode = app(CommercialMode::class);
        $this->assertSame(CommercialMode::PREPARATION, $mode->current());
        $this->assertFalse($mode->isLive());

        $team = $this->company();
        $this->assertFalse(app(SeatLedger::class)->summary($team)['can_buy'], 'No buy button while payments are off.');

        try {
            app(LicenceBatches::class)->startPurchase($team, $team->owner, 2, 'month');
            $this->fail('A licence purchase started in preparation mode.');
        } catch (LicenceRefused $e) {
            $this->assertStringContainsString('not on sale yet', $e->getMessage());
        }

        $this->assertSame(0, LicenceBatch::count(), 'Nothing is made, so nothing waits to be swept.');
        Http::assertNothingSent();
    }

    public function test_gig_payments_do_not_start_in_preparation_or_ready_mode(): void
    {
        foreach ([null, CommercialMode::READY] as $to) {
            if ($to !== null) {
                $this->move($to)->assertRedirect();
            }

            try {
                app(GigPayments::class)->charge('gig-1', 'biz-1', 'payer@example.test', 10000, 500, 'Menu design', 'https://infodot.test/back');
                $this->fail('A gig payment started before live mode.');
            } catch (GigRefused $e) {
                $this->assertSame('Gig payments are not open yet. Nothing was charged.', $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_an_administrator_moves_through_ready_to_live_and_each_move_is_kept(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('admin.platforms.commercial'))->assertOk()->assertSee('data-commercial-mode="preparation"', false)->assertDontSee('data-forced-off', false);

        $this->move(CommercialMode::READY, as: $admin)->assertRedirect(route('admin.platforms.commercial'))->assertSessionHas('status', 'InfoDot is now in commercial-ready mode.');
        $this->assertFalse(app(CommercialMode::class)->isLive(), 'Ready never charges anyone.');

        $this->move(CommercialMode::LIVE, as: $admin)->assertSessionHas('status', 'InfoDot is now in live mode.');
        $this->assertTrue(app(CommercialMode::class)->isLive());

        $trail = PlatformCatalogueEvent::where('subject_type', 'commercial')->orderBy('id')->get();
        $this->assertSame([['preparation', 'ready'], ['ready', 'live']], $trail->map(fn ($e) => [$e->before['mode'], $e->after['mode']])->all());
        $this->assertSame([$admin->id, $admin->id], $trail->pluck('actor_id')->all());
        $this->assertSame(self::WHY, $trail->last()->reason);

        $this->actingAs($admin)->get(route('admin.platforms.commercial'))->assertSee('data-commercial-mode="live"', false)->assertSee('Commercial mode changed');
        $this->actingAs($admin)->get(route('admin.platforms.audit', ['about' => 'commercial']))->assertOk()->assertSee('Commercial mode changed');
    }

    public function test_live_needs_ready_first_the_typed_name_and_a_reason(): void
    {
        $this->move(CommercialMode::LIVE)->assertSessionHasErrors(['refused' => 'InfoDot cannot move from preparation mode straight to live mode. Nothing was changed.']);
        $this->move(CommercialMode::PREPARATION)->assertSessionHasErrors(['refused' => 'InfoDot is already in preparation mode. Nothing was changed.']);
        $this->move(CommercialMode::READY, 'yes')->assertSessionHasErrors(['refused' => 'Type "ready" to confirm. Nothing was changed.']);
        $this->move(CommercialMode::READY, reason: 'short')->assertSessionHasErrors('reason');
        $this->move('on')->assertSessionHasErrors('mode');

        $this->assertSame(0, PlatformCatalogueEvent::where('subject_type', 'commercial')->count());
        $this->assertSame(CommercialMode::PREPARATION, app(CommercialMode::class)->current());

        $this->move(CommercialMode::READY, ' READY ')->assertSessionHasNoErrors();
        $this->assertSame(CommercialMode::READY, app(CommercialMode::class)->current());
    }

    public function test_leaving_live_stops_new_purchases_and_keeps_what_was_paid_for(): void
    {
        $team = $this->company();
        $this->move(CommercialMode::READY);
        $this->move(CommercialMode::LIVE);
        $batch = $this->paid($team, 3);
        $before = app(SeatLedger::class)->batchSeats($team);
        $this->assertTrue(app(SeatLedger::class)->summary($team)['can_buy']);

        $this->move(CommercialMode::PREPARATION)->assertSessionHasNoErrors();

        $this->assertSame($before, app(SeatLedger::class)->batchSeats($team), 'Paid licences still count.');
        $this->assertSame(LicenceBatch::ACTIVE, $batch->fresh()->status);
        $this->assertFalse(app(SeatLedger::class)->summary($team)['can_buy']);
        $this->expectException(LicenceRefused::class);
        app(LicenceBatches::class)->startPurchase($team, $team->owner, 1, 'month');
    }

    public function test_the_emergency_stop_holds_preparation_whatever_was_chosen(): void
    {
        $admin = $this->administrator();
        $this->move(CommercialMode::READY, as: $admin);
        $this->move(CommercialMode::LIVE, as: $admin);
        config(['commercial.force_off' => true]);

        $mode = app(CommercialMode::class);
        $this->assertSame(CommercialMode::LIVE, $mode->chosen());
        $this->assertSame(CommercialMode::PREPARATION, $mode->current());
        $this->assertFalse($mode->isLive());
        $this->actingAs($admin)->get(route('admin.platforms.commercial'))->assertSee('data-forced-off', false)->assertSee('data-commercial-mode="preparation"', false);
        $this->modeRead()->assertOk()->assertExactJson(['mode' => 'preparation', 'live' => false, 'forced_off' => true]);

        $team = $this->company();
        $this->expectException(LicenceRefused::class);
        app(LicenceBatches::class)->startPurchase($team, $team->owner, 1, 'month');
    }

    public function test_finance_reads_the_mode_only_with_a_signature_bound_to_this_address(): void
    {
        $this->getJson('/api/commercial/mode')->assertStatus(401);
        $this->modeRead('wrong-secret')->assertStatus(401);
        $this->modeRead(signedPath: '/api/licences/reconcile/abc')->assertStatus(401);
        $this->modeRead(ts: time() - 3600)->assertStatus(401);

        $this->modeRead()->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson(['mode' => 'preparation', 'live' => false, 'forced_off' => false]);

        $this->move(CommercialMode::READY);
        $this->move(CommercialMode::LIVE);
        $this->modeRead()->assertOk()->assertExactJson(['mode' => 'live', 'live' => true, 'forced_off' => false]);

        config(['licensing.finance.secret' => null]);
        $this->modeRead('')->assertStatus(401);
    }
}
