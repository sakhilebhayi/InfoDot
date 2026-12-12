<?php

namespace Tests\Feature\Commercial;

use App\Models\LicenceBatch;
use App\Models\PlatformCatalogueEvent;
use App\Models\User;
use App\Services\Commercial\CommercialMode;
use App\Services\Commercial\CommercialSettings;
use App\Services\Licensing\LicencePricing;
use App\Services\Licensing\SeatLedger;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SellsInLiveMode;
use Tests\Feature\Licensing\LicenceTestCase;

/**
 * Commercial readiness C3: free places, prices, currency and grace days are set from admin and kept in the audit trail. Until the
 * first save the server's values apply unchanged; a saved set beats them; only a platform administrator saves, with a reason; a
 * price needs a currency; lowering the free places needs it typed; and saving settings never moves the commercial mode.
 */
class CommercialSettingsTest extends LicenceTestCase
{
    use SellsInLiveMode;

    /** @param  array<string, mixed>  $over */
    private function save(array $over = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->administrator())->post(route('admin.platforms.commercial.settings'), $over + [
            'free_seats' => 1, 'grace_days' => 14, 'monthly_price' => '99.00', 'yearly_price' => '990.00', 'currency' => 'ZAR', 'reason' => self::WHY,
        ]);
    }

    private function settings(): CommercialSettings
    {
        $settings = app(CommercialSettings::class);
        $settings->forget();

        return $settings;
    }

    public function test_until_the_first_save_the_servers_values_apply_unchanged(): void
    {
        config(['licensing.included_seats' => 3, 'licensing.grace_days' => 14, 'licensing.price.amount_minor_units' => null, 'licensing.price.annual_amount_minor_units' => null, 'licensing.price.currency' => null]);

        $settings = $this->settings();
        $this->assertFalse($settings->savedHere());
        $this->assertSame(['free_seats' => 3, 'monthly_price_cents' => null, 'yearly_price_cents' => null, 'currency' => null, 'grace_days' => 14], $settings->all());
        $this->assertSame(3, app(SeatLedger::class)->freeAllowance(), "Today's rule of three free places stays.");
        $this->assertNull(app(SeatLedger::class)->price());

        $this->actingAs($this->administrator())->get(route('admin.platforms.commercial'))->assertOk()
            ->assertSee('data-commercial-settings', false)->assertSee("The server's values, until saved here")->assertSee('No price set');
    }

    public function test_an_administrator_sets_prices_and_free_places_and_the_change_is_kept(): void
    {
        $admin = $this->administrator();
        $this->save(['free_seats' => 2, 'monthly_price' => '98', 'yearly_price' => '980,50', 'grace_days' => 7], $admin)
            ->assertRedirect(route('admin.platforms.commercial'))->assertSessionHasNoErrors()->assertSessionHas('status', 'Saved. 4 settings changed, and the change is in the audit trail.');

        $settings = $this->settings();
        $this->assertTrue($settings->savedHere());
        $this->assertSame(['free_seats' => 2, 'monthly_price_cents' => 9800, 'yearly_price_cents' => 98050, 'currency' => 'ZAR', 'grace_days' => 7], $settings->all());

        // The licence code reads the saved set, not the server's values.
        $this->assertSame(2, app(SeatLedger::class)->freeAllowance());
        $this->assertSame(['amount_minor_units' => 9800, 'annual_amount_minor_units' => 98050, 'currency' => 'ZAR'], app(SeatLedger::class)->price());
        $this->assertSame(['total_minor' => 9800 * 3, 'currency' => 'ZAR'], app(LicencePricing::class)->costOf(3, LicenceBatch::MONTH));
        $this->assertSame(['total_minor' => 98050, 'currency' => 'ZAR'], app(LicencePricing::class)->costOf(1, LicenceBatch::YEAR));

        $row = PlatformCatalogueEvent::where('subject_type', 'commercial')->where('subject_key', 'settings')->sole();
        $this->assertSame('settings_changed', $row->type);
        $this->assertSame($admin->id, $row->actor_id);
        $this->assertSame(self::WHY, $row->reason);
        $this->assertSame(['free_seats' => 1, 'monthly_price_cents' => 9900, 'yearly_price_cents' => 99000, 'grace_days' => 14], $row->before);

        $this->actingAs($admin)->get(route('admin.platforms.commercial'))->assertOk()
            ->assertSee('Set here')->assertSee('Commercial settings changed')->assertSee('monthly price: 99.00 to 98.00')->assertSee('98.00 ZAR');
    }

    public function test_saving_settings_never_moves_the_commercial_mode(): void
    {
        $this->save(['monthly_price' => '120'])->assertSessionHasNoErrors();

        $this->assertSame(CommercialMode::PREPARATION, app(CommercialMode::class)->current());
        $this->assertFalse(app(SeatLedger::class)->summary($this->company())['can_buy'], 'A price alone sells nothing.');
    }

    public function test_a_price_needs_a_currency_and_yearly_needs_monthly(): void
    {
        $this->save(['currency' => ''])->assertSessionHasErrors(['refused' => 'Choose the currency the price is in. Nothing was changed.']);
        $this->save(['monthly_price' => '', 'yearly_price' => '990'])->assertSessionHasErrors(['refused' => 'Set the monthly price before a yearly one: yearly billing is offered next to monthly. Nothing was changed.']);
        $this->save(['monthly_price' => 'R98'])->assertSessionHasErrors('monthly_price');
        $this->save(['currency' => 'USD'])->assertSessionHasErrors('currency');
        $this->save(['free_seats' => 0])->assertSessionHasErrors('free_seats');
        $this->save(['grace_days' => 61])->assertSessionHasErrors('grace_days');
        $this->save(['reason' => 'short'])->assertSessionHasErrors('reason');

        $this->assertSame(0, PlatformCatalogueEvent::where('subject_type', 'commercial')->count());
    }

    public function test_clearing_the_price_takes_it_off_everywhere(): void
    {
        $this->save(['monthly_price' => '', 'yearly_price' => '', 'currency' => ''])->assertSessionHasNoErrors();

        $this->assertNull(app(SeatLedger::class)->price());
        $this->assertNull(app(LicencePricing::class)->costOf(2, LicenceBatch::MONTH));
    }

    public function test_lowering_the_free_places_must_be_typed_and_saving_nothing_new_is_refused(): void
    {
        $this->save(['free_seats' => 3])->assertSessionHasNoErrors();

        $this->save(['free_seats' => 3])->assertSessionHasErrors(['refused' => 'These are the settings already in force. Nothing was changed.']);
        $this->save(['free_seats' => 1])->assertSessionHasErrors(['refused' => 'Lowering the included places puts companies above the new number into their grace days. Type "lower included places" to confirm. Nothing was changed.']);
        $this->assertSame(3, $this->settings()->freeSeats());

        $this->save(['free_seats' => 1, 'confirmation' => ' Lower Included Places '])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->settings()->freeSeats());
        $this->assertSame(2, PlatformCatalogueEvent::where('subject_key', 'settings')->count());
    }

    public function test_only_a_platform_administrator_can_save(): void
    {
        $this->save([], User::factory()->create())->assertForbidden();
        $this->assertFalse($this->settings()->savedHere());
    }

    public function test_the_mode_and_the_settings_are_read_apart(): void
    {
        $this->goLive();
        $this->save(['monthly_price' => '120'])->assertSessionHasNoErrors();

        $this->assertSame(CommercialMode::LIVE, app(CommercialMode::class)->chosen(), 'A settings row is not a mode row.');
        $this->assertSame(12000, $this->settings()->unitPrice('month'));
    }
}
