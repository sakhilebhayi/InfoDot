<?php

namespace Tests\Feature\Refactoring;

use App\Models\PlatformEntitlement;
use App\Models\VerifiedIdentity;
use App\Services\Identity\IdentityProtection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Refactoring Phase 3e: two rules pinned before they are broken into steps. Why an entitlement refuses access, for
 * every status, source and date; and the ordered signals that say a business looks like a verified one.
 */
class Phase3eRulesTest extends TestCase
{
    /** @return array<string, array{0: array<string, mixed>, 1: ?string}> */
    public static function entitlements(): array
    {
        $past = '2026-12-09 10:00:00';
        $future = '2026-12-11 10:00:00';

        return [
            'active, no end' => [['status' => 'active'], null],
            'active, ends later' => [['status' => 'active', 'ended_at' => $future], null],
            'active, ended' => [['status' => 'active', 'ended_at' => $past], 'expired'],
            'trial, running' => [['status' => 'trial', 'trial_ends_at' => $future], null],
            'trial, over' => [['status' => 'trial', 'trial_ends_at' => $past], 'trial_ended'],
            'trial, no end date' => [['status' => 'trial'], 'trial_ended'],
            'pending' => [['status' => 'pending'], 'payment_required'],
            'pending, grace in the future' => [['status' => 'pending', 'grace_until' => $future], 'payment_required'],
            'pending, from a trial' => [['status' => 'pending', 'source' => 'trial'], 'payment_required'],
            'payment required, grace running' => [['status' => 'payment_required', 'grace_until' => $future], null],
            'payment required, grace over' => [['status' => 'payment_required', 'grace_until' => $past], 'payment_required'],
            'payment required, no grace' => [['status' => 'payment_required'], 'payment_required'],
            'payment required, from a trial' => [['status' => 'payment_required', 'source' => 'trial'], 'trial_ended'],
            'payment required, from a trial, grace running' => [['status' => 'payment_required', 'source' => 'trial', 'grace_until' => $future], null],
            'payment required, from a trial, grace over' => [['status' => 'payment_required', 'source' => 'trial', 'grace_until' => $past], 'trial_ended'],
            'cancelled, paid time left' => [['status' => 'cancelled', 'current_period_ends_at' => $future], null],
            'cancelled, paid time over' => [['status' => 'cancelled', 'current_period_ends_at' => $past], 'cancelled'],
            'cancelled, no period' => [['status' => 'cancelled'], 'cancelled'],
            'expired' => [['status' => 'expired', 'ended_at' => $future], 'expired'],
            'suspended' => [['status' => 'suspended', 'grace_until' => $future], 'suspended'],
            'unknown status' => [['status' => 'something_else'], 'not_activated'],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('entitlements')]
    public function test_why_an_entitlement_refuses_access(array $attributes, ?string $refusal): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        $entitlement = (new PlatformEntitlement)->forceFill($attributes);

        $this->assertSame($refusal, $entitlement->refusal());
        $this->assertSame($refusal === null, $entitlement->grants());
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, mixed>  $identity
     * @return list<array{type: string, weight: int, detail: string}>
     */
    private function signals(array $facts, array $identity): array
    {
        $facts += ['names' => [], 'registration' => [], 'hosts' => [], 'domains' => [], 'logo' => null, 'cover' => null, 'country' => null];
        $method = new ReflectionMethod(IdentityProtection::class, 'signals');

        return $method->invoke(app(IdentityProtection::class), $facts, (new VerifiedIdentity)->forceFill($identity));
    }

    public function test_signals_come_in_a_fixed_order_with_their_weights_and_words(): void
    {
        $signals = $this->signals(
            ['names' => ['acme boreholes'], 'registration' => ['reg-hash'], 'hosts' => ['acme.example'], 'domains' => ['acme.example'],
                'logo' => '00000000000000ff', 'cover' => '0000000000000000', 'country' => 'south africa'],
            ['registration_hash' => 'reg-hash', 'name_key' => 'acme boreholes', 'website_host' => 'acme.example',
                'logo_hash' => '000000000000000f', 'cover_hash' => '0000000000000001', 'registration_country' => 'south africa'],
        );

        $this->assertSame([
            ['type' => 'registration_number', 'weight' => 60, 'detail' => 'Same registration number as the verified business'],
            ['type' => 'name_exact', 'weight' => 30, 'detail' => 'Same name: “acme boreholes”'],
            ['type' => 'website', 'weight' => 30, 'detail' => 'Same website: acme.example'],
            ['type' => 'contact_domain', 'weight' => 15, 'detail' => 'Contact email at the verified business’s domain'],
            ['type' => 'logo', 'weight' => 25, 'detail' => 'Near-identical logo (4 of 64 bits differ)'],
            ['type' => 'cover', 'weight' => 15, 'detail' => 'Near-identical cover photograph (1 of 64 bits differ)'],
            ['type' => 'same_country', 'weight' => 5, 'detail' => 'Same country of registration'],
        ], $signals);
    }

    public function test_one_name_signal_counts_the_strongest_and_the_first_on_a_tie(): void
    {
        // The same name as both their name and their trading name: one signal, exact.
        $this->assertSame(['name_exact'], array_column($this->signals(['names' => ['acme']], ['name_key' => 'acme', 'trading_key' => 'acme']), 'type'));

        // A look-alike (rn for m) and an exact match tie on weight: the first found is kept.
        $tie = $this->signals(['names' => ['acrne', 'acme']], ['name_key' => 'acme']);
        $this->assertSame(['name_lookalike'], array_column($tie, 'type'));
        $this->assertSame('Look-alike name: “acrne” against “acme”', $tie[0]['detail']);

        // A similar name first, then an exact one: the stronger exact one wins.
        $this->assertSame(['name_exact'], array_column($this->signals(['names' => ['acme borehole', 'acme boreholes']], ['name_key' => 'acme boreholes']), 'type'));

        // Their trading name is checked after their name.
        $this->assertSame('Same name: “trading co”', $this->signals(['names' => ['trading co']], ['name_key' => 'legal name ltd', 'trading_key' => 'trading co'])[0]['detail']);

        // A similar name (ac0me is not a look-alike once normalised) loses to a later exact one.
        $this->assertSame(['name_exact'], array_column($this->signals(['names' => ['ac0me', 'acme']], ['name_key' => 'acme']), 'type'));

        // Too different: nothing.
        $this->assertSame([], $this->signals(['names' => ['zebra crossing']], ['name_key' => 'acme boreholes']));
    }

    public function test_the_contact_domain_matches_their_website_or_their_email_domain(): void
    {
        $this->assertSame(['contact_domain'], array_column($this->signals(['domains' => ['acme.example']], ['website_host' => 'acme.example']), 'type'));
        $this->assertSame(['contact_domain'], array_column($this->signals(['domains' => ['mail.acme.example']], ['email_domain' => 'mail.acme.example']), 'type'));
        $this->assertSame([], $this->signals(['domains' => ['other.example']], ['website_host' => 'acme.example']));
    }

    public function test_images_count_only_within_the_distance_and_the_country_only_with_something_else(): void
    {
        $this->assertSame(['logo'], array_column($this->signals(['logo' => '00000000000000ff'], ['logo_hash' => '0000000000000000']), 'type'));
        $this->assertSame([], $this->signals(['logo' => '0000000000000fff'], ['logo_hash' => '0000000000000000']));
        $this->assertSame([], $this->signals(['cover' => '0000000000000000'], ['logo_hash' => '0000000000000000']));
        $this->assertSame([], $this->signals(['country' => 'south africa'], ['registration_country' => 'south africa']));
        $this->assertSame(['website'], array_column($this->signals(['hosts' => ['acme.example'], 'country' => 'kenya'], ['website_host' => 'acme.example', 'registration_country' => 'south africa']), 'type'));
    }
}
