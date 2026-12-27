<?php

namespace Tests\Feature\Platforms;

use App\Models\PlatformEntitlement;
use App\Models\PlatformEntitlementEvent;
use App\Models\PlatformPaymentConfirmation;
use App\Models\Team;
use App\Services\Platforms\EntitlementRefused;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refactoring Phase 2: the paths of Entitlements no test reached before it was broken into steps. A change asked for
 * twice records once, a refused change says why and leaves nothing behind, and a payment event that finds the
 * company already where the event would put it changes nothing.
 */
class EntitlementsGapsTest extends AdminCentreTestCase
{
    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = $this->company();
    }

    private function refusal(callable $act): string
    {
        try {
            $act();
        } catch (EntitlementRefused $refused) {
            return $refused->getMessage();
        }

        $this->fail('Expected the change to be refused.');
    }

    /** @return list<string> */
    private function history(): array
    {
        return PlatformEntitlementEvent::where('team_id', $this->team->id)->orderBy('id')->pluck('type')->all();
    }

    private function confirmation(string $event, array $values = []): PlatformPaymentConfirmation
    {
        return PlatformPaymentConfirmation::create($values + [
            'event_id' => 'evt-'.Str::random(12), 'event' => $event, 'team_id' => $this->team->id, 'platform_key' => 'hr',
            'outcome' => PlatformPaymentConfirmation::APPLIED, 'occurred_at' => now(), 'created_at' => now(),
        ]);
    }

    public function test_switching_off_a_cancelled_platform_again_records_nothing(): void
    {
        $admin = $this->administrator();
        $this->entitlements()->grantComplimentary($this->team, 'hr', $admin);
        $this->entitlements()->cancel($this->team, 'hr', $admin);

        $entitlement = $this->entitlements()->deactivate($this->team, 'hr', $this->team->owner);

        $this->assertSame(PlatformEntitlement::CANCELLED, $entitlement->status);
        $this->assertSame(['complimentary_granted', 'cancelled'], $this->history());
    }

    public function test_suspending_twice_and_restoring_what_is_not_suspended_record_nothing(): void
    {
        $admin = $this->administrator();
        $this->entitlements()->grantComplimentary($this->team, 'hr', $admin);

        $this->assertSame(PlatformEntitlement::ACTIVE, $this->entitlements()->restore($this->team, 'hr', $admin)->status);
        $this->entitlements()->suspend($this->team, 'hr', $admin);
        $this->assertSame(PlatformEntitlement::SUSPENDED, $this->entitlements()->suspend($this->team, 'hr', $admin)->status);

        $this->assertSame(['complimentary_granted', 'suspended'], $this->history());
    }

    public function test_an_unknown_access_mode_is_refused_and_the_same_mode_again_records_nothing(): void
    {
        $admin = $this->administrator();
        $this->entitlements()->grantComplimentary($this->team, 'hr', $admin);
        $words = 'Access is either for everyone in the company or for selected people.';

        $this->assertSame($words, $this->refusal(fn () => $this->entitlements()->setAccessMode($this->team, 'hr', 'nobody', $this->team->owner)));
        $this->assertSame($words, $this->refusal(fn () => $this->entitlements()->administerAccessMode($this->team, 'hr', 'nobody', $admin)));

        $this->entitlements()->administerAccessMode($this->team, 'hr', PlatformEntitlement::EVERYONE, $admin);
        $this->entitlements()->setAccessMode($this->team, 'hr', PlatformEntitlement::EVERYONE, $this->team->owner);

        $this->assertSame(['complimentary_granted'], $this->history());
    }

    public function test_choosing_a_person_twice_or_removing_one_not_chosen_records_nothing(): void
    {
        $this->entitlements()->grantComplimentary($this->team, 'hr', $this->administrator());
        $person = $this->memberOf($this->team);
        $other = $this->memberOf($this->team);

        $this->entitlements()->grantUser($this->team, 'hr', $person, $this->team->owner, 'viewer');
        $this->entitlements()->grantUser($this->team, 'hr', $person, $this->team->owner, 'viewer');
        $this->entitlements()->revokeUser($this->team, 'hr', $other, $this->team->owner);

        $this->assertSame(['complimentary_granted', 'user_granted'], $this->history());
    }

    public function test_an_administrator_cannot_start_a_trial_over_a_platform_the_company_already_has(): void
    {
        $admin = $this->administrator();
        $this->entitlements()->grantComplimentary($this->team, 'hr', $admin);

        $this->assertSame('The company already has this platform.', $this->refusal(fn () => $this->entitlements()->startTrial($this->team, 'hr', $admin, null, 14)));
        $this->assertSame('complimentary', $this->access()->entitlement($this->team, 'hr')->source);
    }

    public function test_a_personal_workspace_or_an_unknown_platform_cannot_be_switched_on(): void
    {
        $admin = $this->administrator();
        $personal = Team::findOrFail($this->team->owner->allTeams()->firstWhere('personal_team', true)->id);

        $this->assertSame('A personal workspace has the core platforms only. Create a company to switch on more platforms.',
            $this->refusal(fn () => $this->entitlements()->grantComplimentary($personal, 'hr', $admin)));
        $this->assertSame('This platform is not available to switch on.',
            $this->refusal(fn () => $this->entitlements()->grantComplimentary($this->team, 'no-such-platform', $admin)));
        $this->assertSame(0, PlatformEntitlement::count());
    }

    public function test_a_payment_that_names_neither_plan_nor_bundle_is_refused_and_leaves_nothing(): void
    {
        $confirmation = $this->confirmation(PlatformPaymentConfirmation::PAID, ['amount_minor' => 24900, 'currency' => 'ZAR', 'period_ends_at' => now()->addMonth()]);

        $this->assertSame('A payment names the plan or the bundle that was paid for.',
            $this->refusal(fn () => $this->entitlements()->applyPaymentEvent($confirmation, $this->team)));
        $this->assertSame(0, PlatformEntitlement::count());
        $this->assertSame(0, DB::table('entitlement_outbox')->count());
    }

    public function test_a_second_refund_or_a_cancellation_after_a_refund_changes_nothing(): void
    {
        $plan = $this->plan('hr');
        $this->assertTrue($this->entitlements()->applyPaymentEvent($this->confirmation(PlatformPaymentConfirmation::PAID, ['period_ends_at' => now()->addMonth()]), $this->team, $plan));
        $this->assertTrue($this->entitlements()->applyPaymentEvent($this->confirmation(PlatformPaymentConfirmation::REFUNDED), $this->team));

        $this->assertFalse($this->entitlements()->applyPaymentEvent($this->confirmation(PlatformPaymentConfirmation::REFUNDED), $this->team));
        $this->assertFalse($this->entitlements()->applyPaymentEvent($this->confirmation(PlatformPaymentConfirmation::CANCELLED), $this->team));

        $this->assertSame(['payment_confirmed', 'refunded'], $this->history());
        $this->assertSame(PlatformEntitlement::CANCELLED, $this->access()->entitlement($this->team, 'hr')->status);
        $this->assertSame(2, DB::table('entitlement_outbox')->count());
    }
}
