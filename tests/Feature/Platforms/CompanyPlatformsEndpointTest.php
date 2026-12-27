<?php

namespace Tests\Feature\Platforms;

use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlement;
use App\Models\PlatformPlan;
use App\Support\Platforms;
use Illuminate\Support\Str;

/**
 * GET /api/ecosystem/companies/{uuid}/platforms: what a company holds, for the platform that asks with its own
 * secret (R-50). About the company only: never a person, never a price.
 */
class CompanyPlatformsEndpointTest extends PlatformTestCase
{
    private const FORMS = 'forms-service-secret-for-tests';

    private const ANALYTICS = 'analytics-service-secret-for-tests';

    protected function setUp(): void
    {
        parent::setUp();

        config(['ecosystem.service_secrets' => ['forms' => self::FORMS, 'analytics' => self::ANALYTICS]]);
    }

    private function read(string $uuid, ?string $platform = 'forms', ?string $secret = self::FORMS, bool $header = false)
    {
        $headers = ($secret === null ? [] : ['Authorization' => 'Bearer '.$secret]) + ($header && $platform !== null ? ['X-Dot-Platform' => $platform] : []);

        return $this->withHeaders($headers)->getJson('/api/ecosystem/companies/'.$uuid.'/platforms'.($header || $platform === null ? '' : '?platform='.$platform));
    }

    public function test_it_lists_every_discoverable_platform_with_its_state_for_the_company(): void
    {
        // These tests are about other states: open the platforms held as getting ready since 2026-12-11.
        PlatformCatalogue::whereIn('key', ['mines', 'emall', 'ehail', 'auction'])->update(['operational_status' => 'operational']);
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');

        $response = $this->read($team->uuid)->assertOk()->assertJsonPath('platform', 'forms')->assertJsonPath('company.uuid', $team->uuid);
        $platforms = collect($response->json('platforms'))->keyBy('key');

        $expected = array_keys(Platforms::visible());
        sort($expected);
        $this->assertSame($expected, $platforms->keys()->sort()->values()->all());

        $this->assertSame(['key' => 'forms', 'name' => 'Dot.Forms', 'status' => 'active', 'entitled' => true, 'is_core' => false, 'available' => true, 'state' => 'operational', 'message' => null, 'access_mode' => 'everyone', 'features' => []], $platforms['forms']);
        $this->assertSame(['key' => 'finance', 'name' => 'Dot.Finance', 'status' => 'included', 'entitled' => true, 'is_core' => true, 'available' => true, 'state' => 'operational', 'message' => null], $platforms['finance']);
        $this->assertSame(['key' => 'hr', 'name' => 'Dot.HR', 'status' => 'free_while_pricing_finalised', 'entitled' => false, 'is_core' => false, 'available' => true, 'state' => 'operational', 'message' => null], $platforms['hr']);
        $this->assertSame('managed_in_platform', $platforms['mines']['status']);
        $this->assertSame('included', $platforms['infodot']['status']);
        $this->assertArrayNotHasKey('memory', $platforms->all());
    }

    public function test_the_states_follow_the_records(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');
        $state = fn (string $key) => collect($this->read($team->uuid)->json('platforms'))->firstWhere('key', $key)['status'];
        $row = fn (array $values) => PlatformEntitlement::updateOrCreate(['team_id' => $team->id, 'platform_key' => 'hr'], $values + ['source' => 'paid', 'access_mode' => 'everyone']);

        PlatformPlan::create(['platform_key' => 'projects', 'slug' => 'free', 'name' => 'Free', 'model' => 'free', 'amount_minor' => 0, 'currency' => 'ZAR', 'approved_at' => now(), 'active' => true]);
        $this->assertSame('free_to_activate', $state('projects'));

        PlatformPlan::create(['platform_key' => 'agents', 'slug' => 'team', 'name' => 'Team', 'model' => 'subscription', 'amount_minor' => 9900, 'currency' => 'ZAR', 'approved_at' => now(), 'active' => true]);
        $this->assertSame('available_for_purchase', $state('agents'));
        PlatformPlan::where('platform_key', 'agents')->update(['trial_days' => 14]);
        $this->assertSame('trial_available', $state('agents'));

        foreach ([
            'activation_pending' => ['status' => 'pending'],
            'trial' => ['status' => 'trial', 'trial_ends_at' => now()->addDay()],
            'payment_required' => ['status' => 'payment_required'],
            'subscription_expired' => ['status' => 'expired'],
            'suspended' => ['status' => 'suspended'],
        ] as $expected => $values) {
            $row($values);
            $this->assertSame($expected, $state('hr'), $expected);
        }

        PlatformCatalogue::where('key', 'hr')->update(['operational_status' => 'maintenance']);
        $this->assertSame('temporarily_unavailable', $state('hr'));
        PlatformCatalogue::where('key', 'hr')->update(['operational_status' => 'not_launched']);
        $this->assertSame('not_launched', $state('hr'));
        PlatformCatalogue::where('key', 'hr')->update(['discoverable' => false]);
        $this->assertNull(collect($this->read($team->uuid)->json('platforms'))->firstWhere('key', 'hr'), 'a hidden platform is not listed');
    }

    public function test_access_mode_is_given_only_for_the_callers_own_platform(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms', 'analytics');
        $this->entitlements()->setAccessMode($team, 'forms', 'selected', $team->owner);

        $asForms = collect($this->read($team->uuid)->json('platforms'))->keyBy('key');
        $this->assertSame('selected', $asForms['forms']['access_mode']);
        $this->assertArrayNotHasKey('access_mode', $asForms['analytics']);

        $asAnalytics = collect($this->read($team->uuid, 'analytics', self::ANALYTICS, header: true)->assertOk()->assertJsonPath('platform', 'analytics')->json('platforms'))->keyBy('key');
        $this->assertSame('everyone', $asAnalytics['analytics']['access_mode']);
        $this->assertArrayNotHasKey('access_mode', $asAnalytics['forms']);
        $this->assertTrue($asAnalytics['forms']['entitled']);
    }

    public function test_it_never_returns_people_or_prices(): void
    {
        $team = $this->company();
        $member = $this->memberOf($team);
        $this->activatePlatforms($team, 'forms');
        $this->entitlements()->setAccessMode($team, 'forms', 'selected', $team->owner);
        $this->entitlements()->grantUser($team, 'forms', $member, $team->owner);
        PlatformPlan::create(['platform_key' => 'hr', 'slug' => 'team', 'name' => 'Team', 'model' => 'subscription', 'amount_minor' => 123456, 'currency' => 'ZAR', 'approved_at' => now(), 'active' => true]);

        $body = $this->read($team->uuid)->assertOk()->getContent();

        foreach ([$member->email, $member->name, $member->uuid, $team->owner->email, $team->owner->name, '123456', 'ZAR', 'amount', 'granted_by'] as $absent) {
            $this->assertStringNotContainsString((string) $absent, $body);
        }
    }

    public function test_a_wrong_secret_a_missing_one_and_a_secret_for_another_platform_are_refused_alike(): void
    {
        $team = $this->company();

        $this->read($team->uuid, 'forms', 'not-the-secret')->assertStatus(401)->assertExactJson(['error' => 'invalid_request']);
        $this->read($team->uuid, 'forms', null)->assertStatus(401);
        $this->read($team->uuid, 'forms', self::ANALYTICS)->assertStatus(401);
        $this->read($team->uuid, 'analytics', self::FORMS)->assertStatus(401);
        $this->read($team->uuid, null, self::FORMS)->assertStatus(401);
        $this->read($team->uuid, 'hr', self::FORMS)->assertStatus(401);
        $this->read($team->uuid, 'no-such-platform', self::FORMS)->assertStatus(401);

        // An unknown company is not revealed to someone without the secret either.
        $this->read((string) Str::uuid(), 'forms', 'not-the-secret')->assertStatus(401);
    }

    public function test_an_unknown_company_is_a_404_and_a_platform_that_is_switched_off_cannot_ask(): void
    {
        $this->read((string) Str::uuid())->assertNotFound();
        $this->read('not-a-uuid')->assertNotFound();

        config(['ecosystem.platforms.forms.active' => false]);
        $this->read($this->company()->uuid)->assertForbidden();
    }

    public function test_a_personal_workspace_holds_the_core_only_and_forms_hears_only_about_itself(): void
    {
        $person = $this->person();

        // Forms is not core, so a personal workspace does not hold it: Forms is told "not entitled" and nothing else (no list, no roles).
        $platforms = collect($this->read($person->currentTeam->uuid)->assertOk()->assertJsonPath('company.personal', true)->json('platforms'))->keyBy('key');

        $this->assertSame(['forms'], $platforms->keys()->all());
        $this->assertFalse($platforms['forms']['entitled']);
        $this->assertSame('company_required', $platforms['forms']['status']);
    }

    public function test_a_platform_learns_nothing_more_about_a_company_that_does_not_hold_it(): void
    {
        $team = $this->company();
        $member = $this->memberOf($team, 'member');

        $answer = $this->readMember($team->uuid, $member->uuid)->assertOk();

        $this->assertSame(['forms'], collect($answer->json('platforms'))->pluck('key')->all());
        $answer->assertJsonPath('member', null);
    }

    public function test_it_has_its_own_named_limiter_and_none_of_the_shared_ones(): void
    {
        $route = app('router')->getRoutes()->getByName('api.ecosystem.companies.platforms');

        $this->assertContains('throttle:platform-companies', $route->gatherMiddleware());
        $this->assertNotContains('throttle:ecosystem-redeem', $route->gatherMiddleware());
        $this->assertNotContains('throttle:api', $route->gatherMiddleware(), 'the api group limit is shared with sign-in redemption');
        $this->assertContains('throttle:ecosystem-redeem', app('router')->getRoutes()->getByName('api.ecosystem.redeem')->gatherMiddleware());
        $this->assertSame(['GET', 'HEAD'], $route->methods());
    }

    public function test_the_read_has_its_own_limit_per_calling_platform_and_the_redeem_limit_is_untouched(): void
    {
        $team = $this->company();
        config(['ecosystem.companies_read_per_minute' => 3]);

        foreach (range(1, 3) as $n) {
            $this->read($team->uuid)->assertOk();
        }
        $this->read($team->uuid)->assertStatus(429);

        // Another platform has its own allowance, from the same address.
        $this->read($team->uuid, 'analytics', self::ANALYTICS)->assertOk();

        // Sign-in redemption is a different bucket: exhausted reads do not touch it.
        $redeem = fn () => $this->withHeaders(['Authorization' => 'Bearer '.self::FORMS])->postJson('/api/ecosystem/redeem', ['token' => 'unknown', 'platform' => 'forms']);
        $this->assertNotSame(429, $redeem()->status());
        $this->assertSame(58, (int) $redeem()->headers->get('X-RateLimit-Remaining'), 'the redeem bucket has only counted its own calls');
    }

    public function test_exhausting_the_redeem_limit_does_not_stop_the_read(): void
    {
        $team = $this->company();

        foreach (range(1, 60) as $n) {
            $this->withHeaders(['Authorization' => 'Bearer '.self::FORMS])->postJson('/api/ecosystem/redeem', ['token' => 'unknown', 'platform' => 'forms']);
        }
        $this->withHeaders(['Authorization' => 'Bearer '.self::FORMS])->postJson('/api/ecosystem/redeem', ['token' => 'unknown', 'platform' => 'forms'])->assertStatus(429);

        $this->read($team->uuid)->assertOk();
    }

    public function test_calls_that_do_not_prove_themselves_use_a_small_bucket_that_cannot_spend_a_platforms_allowance(): void
    {
        $team = $this->company();
        config(['ecosystem.companies_read_unproven_per_minute' => 2]);

        foreach (range(1, 2) as $n) {
            $this->read($team->uuid, 'forms', 'a-wrong-secret')->assertStatus(401);
        }
        $this->read($team->uuid, 'forms', 'a-wrong-secret')->assertStatus(429);
        $this->read($team->uuid, null, null)->assertStatus(429);

        // The real platform, from the same address, is not throttled by the guesses.
        $this->read($team->uuid)->assertOk();
    }

    public function test_a_platform_in_maintenance_is_unavailable_to_everyone_whatever_they_hold(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');
        $platform = fn (string $key) => collect($this->read($team->uuid)->assertOk()->json('platforms'))->firstWhere('key', $key);

        $this->assertTrue($platform('forms')['available']);

        PlatformCatalogue::where('key', 'forms')->update(['operational_status' => PlatformCatalogue::MAINTENANCE]);
        $forms = $platform('forms');
        $this->assertFalse($forms['available']);
        $this->assertSame('maintenance', $forms['state']);
        $this->assertStringContainsString('under maintenance', $forms['message']);
        $this->assertTrue($forms['entitled'], 'the purchase is untouched: maintenance is not a commercial state');
        $this->assertSame('temporarily_unavailable', $forms['status']);

        PlatformCatalogue::where('key', 'forms')->update(['operational_status' => PlatformCatalogue::OPERATIONAL]);
        $this->assertTrue($platform('forms')['available']);
        $this->assertNull($platform('forms')['message']);
    }

    public function test_each_state_says_whether_the_platform_can_be_used(): void
    {
        $team = $this->company();
        $expect = ['operational' => [true, false], 'degraded' => [true, false], 'maintenance' => [false, true], 'unavailable' => [false, true], 'development' => [false, true], 'not_launched' => [false, true]];

        foreach ($expect as $state => [$available, $hasMessage]) {
            PlatformCatalogue::where('key', 'forms')->update(['operational_status' => $state]);
            $row = collect($this->read($team->uuid)->json('platforms'))->firstWhere('key', 'forms');
            $this->assertSame($available, $row['available'], $state);
            $this->assertSame($hasMessage, $row['message'] !== null, $state);
        }
    }

    public function test_the_answer_carries_the_contract_version(): void
    {
        $this->read($this->company()->uuid)->assertOk()->assertJsonPath('contract', 2);
    }

    // ---- member= : is this person still in the company? (Dot.Sheet R-1) --------------------------------------------

    private function readMember(string $uuid, string $member, ?string $secret = self::FORMS)
    {
        return $this->withHeaders($secret === null ? [] : ['Authorization' => 'Bearer '.$secret])
            ->getJson('/api/ecosystem/companies/'.$uuid.'/platforms?platform=forms&member='.$member);
    }

    public function test_without_the_question_the_answer_says_nothing_about_a_person(): void
    {
        $team = $this->company();

        $this->assertArrayNotHasKey('member', $this->read($team->uuid)->assertOk()->json());
    }

    public function test_a_member_is_answered_with_their_role(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');
        $member = $this->memberOf($team, 'member');
        $admin = $this->memberOf($team, 'admin');

        $this->readMember($team->uuid, $member->uuid)->assertOk()->assertJsonPath('member', ['role' => 'editor', 'infodot_role' => 'member']);
        $manager = $this->memberOf($team, 'manager');
        $this->readMember($team->uuid, $manager->uuid)->assertOk()->assertJsonPath('member', ['role' => 'editor', 'infodot_role' => 'manager']);
        $this->readMember($team->uuid, $admin->uuid)->assertOk()->assertJsonPath('member', ['role' => 'admin', 'infodot_role' => 'admin']);
        $this->readMember($team->uuid, $team->owner->uuid)->assertOk()->assertJsonPath('member', ['role' => 'owner', 'infodot_role' => 'owner']);
    }

    public function test_someone_not_in_the_company_is_answered_with_null(): void
    {
        $team = $this->company();
        $removed = $this->memberOf($team, 'member');
        $team->removeUser($removed);
        $outsider = $this->person();

        $this->readMember($team->uuid, $removed->uuid)->assertOk()->assertJsonPath('member', null);
        $this->readMember($team->uuid, $outsider->uuid)->assertOk()->assertJsonPath('member', null);
        $this->readMember($team->uuid, (string) Str::uuid())->assertOk()->assertJsonPath('member', null);
    }

    public function test_a_suspended_member_is_answered_with_null(): void
    {
        $team = $this->company();
        $member = $this->memberOf($team, 'member', ['suspended_at' => now()]);

        $this->readMember($team->uuid, $member->uuid)->assertOk()->assertJsonPath('member', null);
    }

    public function test_the_member_question_needs_the_platform_secret_and_a_uuid(): void
    {
        $team = $this->company();
        $member = $this->memberOf($team, 'member');

        $this->readMember($team->uuid, $member->uuid, null)->assertUnauthorized()->assertJsonMissingPath('member');
        $this->readMember($team->uuid, $member->uuid, 'wrong')->assertUnauthorized();
        $this->readMember($team->uuid, 'not-a-uuid')->assertUnprocessable()->assertJsonMissingPath('member');
    }

    public function test_a_replacement_secret_is_accepted_alongside_the_current_one_during_a_rotation(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');
        config(['ecosystem.service_secrets_next' => ['forms' => 'replacement-secret-for-forms-0123456789abcdef']]);

        $this->read($team->uuid, 'forms', self::FORMS)->assertOk();
        $this->read($team->uuid, 'forms', 'replacement-secret-for-forms-0123456789abcdef')->assertOk();
        $this->read($team->uuid, 'forms', 'a-secret-that-is-neither')->assertUnauthorized();
    }
}
