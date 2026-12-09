<?php

namespace Tests\Feature\Commercial;

use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlement;
use App\Models\PlatformPaymentConfirmation;
use App\Models\Team;
use App\Support\Money;
use Tests\Concerns\SellsInLiveMode;
use Tests\Feature\Licensing\LicenceTestCase;

/**
 * Commercial readiness C4: a company's billing page. The owner and administrators see the plan, the licences in use, the next
 * renewal, platforms on a plan and the payments Dot.Finance confirmed; an ordinary member does not. Outside live mode it says
 * paid plans are not on sale, and in no mode does it carry a way to pay.
 */
class BillingPageTest extends LicenceTestCase
{
    use SellsInLiveMode;

    public function test_a_free_company_in_preparation_mode_sees_a_free_plan_and_no_way_to_pay(): void
    {
        $team = $this->company();

        $this->actingAs($team->owner)->get(route('billing.show', $team->uuid))->assertOk()
            ->assertSee('data-billing-notice', false)->assertSee('Paid plans are not on sale yet. Nothing is charged, and everything that is free stays free.')
            ->assertSee('Licences in use')->assertSee('1 of 1')->assertSee('Nothing renews')
            ->assertSee('data-billing-no-plans', false)->assertSee('No payments yet.')
            ->assertDontSee(route('licences.checkout', $team->uuid))->assertDontSee(route('licences.buy', $team->uuid))->assertDontSee('data-buy-link', false);

        $this->actingAs($team->owner)->get(route('teams.show', $team->id))->assertSee(route('billing.show', $team->uuid));
    }

    public function test_paid_licences_platform_plans_and_payments_are_listed(): void
    {
        $this->goLive();
        $team = $this->company();
        $batch = $this->paid($team, 2);

        PlatformEntitlement::forceCreate([
            'team_id' => $team->id, 'platform_key' => 'sheets', 'access_mode' => PlatformEntitlement::EVERYONE, 'status' => PlatformEntitlement::ACTIVE,
            'source' => 'paid', 'started_at' => now()->subMonth(), 'current_period_ends_at' => now()->addDays(40),
        ]);
        PlatformEntitlement::forceCreate([
            'team_id' => $team->id, 'platform_key' => 'tasks', 'access_mode' => PlatformEntitlement::EVERYONE, 'status' => PlatformEntitlement::ACTIVE,
            'source' => 'free', 'started_at' => now(),
        ]);

        $page = $this->actingAs($team->owner)->get(route('billing.show', $team->uuid))->assertOk()
            ->assertDontSee('data-billing-notice', false)
            ->assertSee('with 2 paid licences')->assertSee('data-billing-batch="'.$batch->uuid.'"', false)
            ->assertSee('Renews '.$batch->period_end->format('j M Y'))
            ->assertSee('Next renewal')->assertSee($batch->period_end->format('j M Y'))
            ->assertSee(PlatformCatalogue::where('key', 'sheets')->value('name') ?? 'sheets')
            ->assertSee('Renews '.now()->addDays(40)->format('j M Y'));

        $this->assertStringNotContainsString('>'.(PlatformCatalogue::where('key', 'tasks')->value('name') ?? 'tasks').'<', (string) $page->getContent(), 'A free platform is not a plan.');

        $confirmed = PlatformPaymentConfirmation::where('team_id', $team->id)->sole();
        $page->assertSee('Licences')->assertSee('Paid')->assertSee(Money::format((int) $confirmed->amount_minor, $confirmed->currency));
        $page->assertDontSee(route('licences.checkout', $team->uuid))->assertDontSee('data-buy-link', false);
    }

    public function test_an_ignored_confirmation_is_not_a_payment(): void
    {
        $team = $this->company();
        PlatformPaymentConfirmation::forceCreate([
            'event_id' => 'evt-ignored', 'event' => 'paid', 'team_id' => $team->id, 'platform_key' => 'sheets', 'amount_minor' => 12345,
            'currency' => 'ZAR', 'reference' => 'REF-IGNORED', 'occurred_at' => now(), 'outcome' => PlatformPaymentConfirmation::IGNORED, 'created_at' => now(),
        ]);

        $this->actingAs($team->owner)->get(route('billing.show', $team->uuid))->assertOk()->assertSee('No payments yet.')->assertDontSee('REF-IGNORED');
    }

    public function test_only_the_owner_and_administrators_see_it(): void
    {
        $team = $this->company();
        $this->get(route('billing.show', $team->uuid))->assertRedirect();

        $admin = $this->join($team, 'admin');
        $member = $this->join($team);

        $this->actingAs($admin)->get(route('billing.show', $team->uuid))->assertOk();
        $this->actingAs($member)->get(route('billing.show', $team->uuid))->assertForbidden();
        $this->actingAs($this->person())->get(route('billing.show', $team->uuid))->assertForbidden();
    }

    public function test_a_personal_workspace_has_no_billing_page(): void
    {
        $owner = $this->person();
        $personal = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => true]);

        $this->actingAs($owner)->get(route('billing.show', $personal->uuid))->assertNotFound();
    }
}
