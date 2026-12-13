<?php

namespace Tests\Feature\Platforms;

use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlementEvent;
use App\Services\Knowledge\InAppNotices;
use App\Services\Platforms\CatalogueAdmin;
use App\Services\Platforms\EntitlementRefused;
use App\Services\Platforms\PlatformNotices;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;

/**
 * Refactoring Phase 4d: the words and edges of the platform services, pinned before CatalogueAdmin's repeated "a company
 * switches this on here" check gets one name and CompanyCatalogue's action and label become their own small methods.
 */
class PlatformServicesPinTest extends PlatformTestCase
{
    private const WHY = 'Pinning the refusal wording for the refactor.';

    private function refusalOf(callable $attempt): string
    {
        try {
            $attempt();
        } catch (EntitlementRefused $e) {
            return $e->getMessage();
        }
        $this->fail('nothing was refused');
    }

    public function test_a_plan_is_refused_for_a_core_platform_one_with_its_own_sign_in_and_an_unknown_one(): void
    {
        $admin = app(CatalogueAdmin::class);
        $actor = $this->administrator();
        $words = 'Plans belong to platforms a company switches on here. This one is core, has its own sign-in, or is not in the catalogue.';

        foreach (['files', 'charts', 'nonsense'] as $key) {
            $this->assertSame($words, $this->refusalOf(fn () => $admin->createPlan($key, ['name' => 'Team'], $actor, self::WHY)), $key);
        }
    }

    public function test_a_bundle_needs_two_platforms_a_company_switches_on_here(): void
    {
        $admin = app(CatalogueAdmin::class);
        $actor = $this->administrator();

        $this->assertSame('A bundle holds at least two platforms.', $this->refusalOf(fn () => $admin->createBundle(['name' => 'Office'], ['hr', 'hr'], $actor, self::WHY)));
        foreach ([['hr', 'files'], ['hr', 'charts'], ['hr', 'nonsense']] as $keys) {
            $this->assertSame(
                'A bundle holds platforms a company switches on here: not the core platforms, and not a platform with its own sign-in.',
                $this->refusalOf(fn () => $admin->createBundle(['name' => 'Office'], $keys, $actor, self::WHY)),
                implode('+', $keys),
            );
        }
    }

    public function test_a_member_left_out_of_a_platform_under_maintenance_sees_it_as_unavailable(): void
    {
        $team = $this->company();
        $member = $this->memberOf($team);
        $this->activatePlatforms($team, 'forms');
        $this->entitlements()->setAccessMode($team, 'forms', 'selected', $team->owner);
        PlatformCatalogue::where('key', 'forms')->update(['operational_status' => 'maintenance']);

        $html = $this->actingAs($member->fresh())->get('/platforms')->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<li class="ix-catrow" data-platform="forms".*?</li>#s', $html, $m));
        $this->assertStringNotContainsString('Active for selected people', $m[0]);
        $this->assertStringContainsString('data-platform-action="details"', $m[0]);
    }

    public function test_a_member_left_out_of_a_platform_being_got_ready_sees_it_as_getting_ready(): void
    {
        $team = $this->company();
        $member = $this->memberOf($team);
        $this->activatePlatforms($team, 'forms');
        $this->entitlements()->setAccessMode($team, 'forms', 'selected', $team->owner);
        PlatformCatalogue::where('key', 'forms')->update(['operational_status' => PlatformCatalogue::DEVELOPMENT]);

        $html = $this->actingAs($member->fresh())->get('/platforms')->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<li class="ix-catrow" data-platform="forms".*?</li>#s', $html, $m));
        $this->assertStringNotContainsString('Active for selected people', $m[0]);
        $this->assertStringNotContainsString('with selected people', $m[0]);
        $this->assertStringContainsString('Getting ready', $m[0]);
    }

    public function test_each_kind_of_notice_has_its_own_words(): void
    {
        $team = $this->company();
        $name = (string) PlatformCatalogue::where('key', 'forms')->value('name');
        $say = fn (string $type) => PlatformNotices::describe("pe:1:forms:{$type}", $team, 'Northwind')['text'];

        $this->assertSame("The period in which Northwind had {$name} at no charge has ended. Nothing was deleted.", $say('complimentary_ended'));
        $this->assertSame("Northwind's trial of {$name} has ended. What the company made is kept.", $say('trial_ended'));
        $this->assertSame("Northwind asked for a paid plan of {$name}. It opens when the payment is confirmed.", $say('subscription_requested'));
        $this->assertSame("The payment for {$name} was confirmed. Northwind can use it now.", $say('payment_confirmed'));
        $this->assertSame("Northwind's plan for {$name} was renewed.", $say('renewal_confirmed'));
        $this->assertSame("A payment for {$name} did not go through. Northwind keeps access for a short while so it can be settled in Dot.Finance.", $say('payment_failed'));
        $this->assertSame("Northwind's access to {$name} has stopped because the payment was not settled. Nothing was deleted.", $say('grace_ended'));
        $this->assertSame("The payment for {$name} was refunded, and Northwind's access has ended. Nothing was deleted.", $say('refunded'));
        $this->assertSame("Northwind's paid period for {$name} has ended. Nothing was deleted.", $say('period_ended'));
        $this->assertSame("Northwind's access to {$name} changed.", $say('something_new'));

        $unknown = PlatformNotices::describe('pe:1:nokey:weird', $team, 'Northwind');
        $this->assertSame("Northwind's access to A platform changed.", $unknown['text']);
        $this->assertSame(route('platforms.show', ['platform' => 'nokey']), $unknown['url']);
        $this->assertNull(PlatformNotices::describe('pe:1', $team, 'Northwind')['url']);
    }

    public function test_nobody_is_told_about_a_personal_workspace_or_a_missing_company(): void
    {
        $notices = app(PlatformNotices::class);
        $personal = $this->person()->personalTeam();

        foreach ([$personal?->id, 999999] as $teamId) {
            $event = new PlatformEntitlementEvent(['team_id' => $teamId, 'platform_key' => 'forms', 'type' => 'activated']);
            $this->assertSame(0, $notices->tell($event));
        }
    }

    public function test_a_notice_that_cannot_be_recorded_is_logged_and_the_change_stands(): void
    {
        $this->mock(InAppNotices::class, fn (MockInterface $m) => $m->shouldReceive('record')->andThrow(new \RuntimeException('notices table is busy')));
        Log::spy();

        $team = $this->company();
        $admin = $this->memberOf($team, 'admin');
        $this->actingAs($admin)->post('/platforms/forms/switch-on', ['company' => $team->uuid])->assertRedirect();

        Log::shouldHaveReceived('warning')->with('Platform entitlement notice was not recorded.', \Mockery::on(fn ($c) => $c['error'] === 'notices table is busy' && is_int($c['event'])))->atLeast()->once();
        $this->assertTrue($this->access()->companyHolds($team, 'forms'));
    }
}
