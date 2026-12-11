<?php

namespace Tests\Feature\Commercial;

use App\Models\LicenceBatch;
use App\Models\PlatformCatalogueEvent;
use App\Models\Team;
use App\Models\User;
use App\Services\Commercial\BillingPageFeature;
use App\Services\Licensing\FinancePayments;
use App\Support\Knowledge\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Commercial readiness C4: the read-only billing page. Owner and administrators only, behind its switch; it shows users, paid licences,
 * platform plans and Finance's payments with invoices, says plainly when paid plans are not available yet, and never offers to pay.
 */
class BillingPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Northwind']);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
    }

    private function open(bool $on = true): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'billing_page')->update(['state' => $on ? 'available' : 'development']);
        app()->forgetInstance(BillingPageFeature::class);
    }

    private function connectFinance(): void
    {
        config(['licensing.finance_connected' => true, 'licensing.finance.url' => 'https://finance.test', 'licensing.finance.secret' => str_repeat('s', 40)]);
    }

    /** @param  list<array<string, mixed>>  $payments */
    private function financeAnswers(array $payments, int $status = 200, ?string $team = null): void
    {
        Http::fake(['finance.test/*' => Http::response(['team_uuid' => $team ?? $this->team->uuid, 'payments' => $payments], $status)]);
    }

    private function page()
    {
        return route('teams.billing', $this->team->uuid);
    }

    public function test_the_page_is_off_until_switched_on_and_for_the_owner_and_administrators_only(): void
    {
        $this->open(false);
        $this->actingAs($this->owner)->get($this->page())->assertNotFound();
        $this->actingAs($this->owner)->get(route('teams.show', $this->team))->assertDontSee('data-billing-link', false);

        $this->open();
        $admin = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($admin, ['role' => 'admin']);
        $member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($member, ['role' => 'member']);

        $this->actingAs($this->owner)->get($this->page())->assertOk();
        $this->actingAs($admin)->get($this->page())->assertOk();
        $this->actingAs($member)->get($this->page())->assertForbidden();
        $this->actingAs(User::factory()->create())->get($this->page())->assertNotFound();
        $this->actingAs($this->owner)->get(route('teams.show', $this->team))->assertSee('data-billing-link', false);
    }

    public function test_a_personal_workspace_has_no_billing_page(): void
    {
        $this->open();
        $personal = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => true]);

        $this->actingAs($this->owner)->get(route('teams.billing', $personal->uuid))->assertNotFound();
    }

    public function test_in_preparation_it_says_paid_plans_are_not_available_and_offers_no_way_to_pay(): void
    {
        $this->open();

        $response = $this->actingAs($this->owner)->get($this->page())->assertOk()
            ->assertSee('data-billing-preparation', false)
            ->assertSee('Paid plans are not available yet.')
            ->assertSee('None. Northwind is on the free plan.')
            ->assertSee('Payments are recorded in Dot.Finance, which is not connected to this page yet.');

        $this->assertStringNotContainsString(route('licences.buy', $this->team->uuid), $response->getContent());
        $this->assertStringNotContainsString(route('licences.checkout', $this->team->uuid), $response->getContent());
        $response->assertDontSee('data-buy-link', false)->assertDontSee('Buy licences');
    }

    public function test_when_live_the_preparation_line_goes(): void
    {
        $this->open();
        PlatformCatalogueEvent::create(['subject_type' => 'commercial', 'subject_key' => 'mode', 'type' => 'commercial_mode_changed', 'before' => ['mode' => 'ready'], 'after' => ['mode' => 'live']]);

        $this->actingAs($this->owner)->get($this->page())->assertOk()->assertDontSee('data-billing-preparation', false);
    }

    public function test_paid_licences_show_with_their_renewal_dates(): void
    {
        $this->open();
        LicenceBatch::create(['team_id' => $this->team->id, 'quantity' => 4, 'interval' => 'month', 'unit_price_minor' => 9900, 'total_minor' => 39600, 'currency' => 'ZAR'])
            ->forceFill(['status' => 'active', 'period_end' => now()->addDays(20)])->save();
        LicenceBatch::create(['team_id' => $this->team->id, 'quantity' => 2, 'interval' => 'year', 'unit_price_minor' => 99000, 'total_minor' => 198000, 'currency' => 'ZAR'])
            ->forceFill(['status' => 'active', 'period_end' => now()->addMonths(6), 'cancelled_at' => now()])->save();
        LicenceBatch::create(['team_id' => $this->team->id, 'quantity' => 9, 'interval' => 'month', 'unit_price_minor' => 9900, 'total_minor' => 89100, 'currency' => 'ZAR']);

        $this->actingAs($this->owner)->get($this->page())->assertOk()
            ->assertSee('data-billing-purchases', false)
            ->assertSee('396.00 ZAR')
            ->assertSee(now()->addDays(20)->format('j M Y'))
            ->assertSee('Ends '.now()->addMonths(6)->format('j M Y').', not renewing')
            ->assertDontSee('891.00 ZAR', false);
    }

    public function test_payments_and_invoices_come_from_finance_over_a_signed_read(): void
    {
        $this->open();
        $this->connectFinance();
        $this->financeAnswers([
            ['paid_at' => '2026-11-03T10:00:00+02:00', 'kind' => 'renewal', 'amount_minor' => 39600, 'refunded_minor' => 0, 'currency' => 'ZAR', 'status' => 'paid',
                'period_start' => '2026-11-03', 'period_end' => '2026-12-03', 'quantity' => 4, 'interval' => 'month', 'invoice' => ['number' => 'INV-000412', 'status' => 'paid']],
            ['paid_at' => '2026-10-03T10:00:00+02:00', 'kind' => 'initial', 'amount_minor' => 39600, 'refunded_minor' => 9900, 'currency' => 'ZAR', 'status' => 'partially_refunded',
                'period_start' => '2026-10-03', 'period_end' => '2026-11-03', 'quantity' => 4, 'interval' => 'month', 'invoice' => null],
        ]);

        $this->actingAs($this->owner)->get($this->page())->assertOk()
            ->assertSee('data-billing-payments', false)
            ->assertSee('INV-000412')
            ->assertSee('Being issued')
            ->assertSee('Partly refunded')
            ->assertSee('99.00 ZAR');

        Http::assertSent(function (Request $r) {
            $path = '/api/licences/payments/'.$this->team->uuid;
            $ts = (int) $r->header('X-InfoDot-Timestamp')[0];

            return $r->method() === 'GET' && $r->url() === 'https://finance.test'.$path
                && $r->header('X-InfoDot-Signature')[0] === Signature::readHeaders(str_repeat('s', 40), 'GET', $path, '', $ts)['X-InfoDot-Signature'];
        });
    }

    public function test_finance_not_answering_is_never_shown_as_no_payments(): void
    {
        $this->open();
        $this->connectFinance();
        $this->financeAnswers([], 500);

        $this->actingAs($this->owner)->get($this->page())->assertOk()
            ->assertSee('Payments could not be loaded from Dot.Finance just now.')
            ->assertDontSee('No payments yet.');
    }

    public function test_an_answer_for_another_company_is_not_shown(): void
    {
        $this->connectFinance();
        $this->financeAnswers([['paid_at' => '2026-11-03', 'amount_minor' => 100, 'currency' => 'ZAR']], 200, '99999999-9999-4999-8999-999999999999');
        $this->assertSame('unavailable', app(FinancePayments::class)->for($this->team)['state']);
    }

    public function test_a_malformed_row_is_dropped(): void
    {
        $this->connectFinance();
        $this->financeAnswers([['paid_at' => '2026-11-03', 'amount_minor' => 'lots', 'currency' => 'ZAR'], 'nonsense']);
        $this->assertSame(['state' => 'ok', 'payments' => []], app(FinancePayments::class)->for($this->team));
    }

    public function test_an_empty_answer_says_no_payments_yet(): void
    {
        $this->open();
        $this->connectFinance();
        $this->financeAnswers([]);

        $this->actingAs($this->owner)->get($this->page())->assertOk()->assertSee('No payments yet.');
    }
}
