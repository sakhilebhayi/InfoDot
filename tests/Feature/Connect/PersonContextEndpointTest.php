<?php

namespace Tests\Feature\Connect;

use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneySetup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Platforms\PlatformTestCase;

/**
 * GET /api/connect/v1/people/{uuid}/context (R-81): one person's companies, roles, active business and business
 * profile, for the platform that asks with its own secret. A company that may not use the caller is named and nothing more.
 */
class PersonContextEndpointTest extends PlatformTestCase
{
    private const FORMS = 'forms-service-secret-for-tests';

    protected function setUp(): void
    {
        parent::setUp();

        config(['connect.enabled' => true, 'ecosystem.service_secrets' => ['forms' => self::FORMS, 'hr' => 'hr-secret'], 'ecosystem.service_secrets_next' => []]);
    }

    private function read(string $uuid, ?string $platform = 'forms', ?string $secret = self::FORMS)
    {
        return $this->flushHeaders()->withHeaders(($secret === null ? [] : ['Authorization' => 'Bearer '.$secret]) + ($platform === null ? [] : ['X-Dot-Platform' => $platform]))
            ->getJson('/api/connect/v1/people/'.$uuid.'/context');
    }

    /** @return array<string, mixed> */
    private function companyIn(array $body, Team $team): array
    {
        return collect($body['companies'])->firstWhere('uuid', $team->uuid);
    }

    public function test_it_is_not_there_until_it_is_switched_on(): void
    {
        config(['connect.enabled' => false]);

        $this->read($this->person()->uuid)->assertNotFound();
    }

    public function test_it_gives_the_person_their_companies_roles_and_active_business(): void
    {
        $team = $this->company('Northwind Freight');
        $this->activatePlatforms($team, 'forms');
        $team->profileOrNew()->fill(['trading_name' => 'Northwind', 'registration_number' => '2020/123456/07', 'vat_number' => '4123456789', 'contact_email' => 'hello@northwind.test'])->save();
        $member = $this->memberOf($team, 'manager');

        $body = $this->read($member->uuid)->assertOk()->assertJsonPath('contract', 1)->assertJsonPath('platform', 'forms')->json();

        $this->assertSame(['uuid' => $member->uuid, 'status' => 'active', 'name' => $member->name, 'email' => $member->email, 'email_verified' => true, 'two_factor' => false], $body['person']);
        $this->assertSame($team->uuid, $body['active_company_uuid']);
        $this->assertCount(2, $body['companies']);

        $company = $this->companyIn($body, $team);
        $this->assertSame('Northwind Freight', $company['name']);
        $this->assertFalse($company['personal']);
        // A manager is `editor` to a platform that only knows three roles, and `manager` to one that knows four.
        $this->assertSame('editor', $company['role']);
        $this->assertSame('manager', $company['infodot_role']);
        $this->assertSame(['allowed' => true, 'reason' => null], $company['access']);
        $this->assertSame('Northwind', $company['profile']['trading_name']);
        $this->assertSame('2020/123456/07', $company['profile']['registration_number']);
        $this->assertSame('4123456789', $company['profile']['vat_number']);
        $this->assertSame('hello@northwind.test', $company['profile']['contact_email']);
        $this->assertContains('forms', $company['platforms']);
        $this->assertContains('finance', $company['platforms']);
        $this->assertNotContains('hr', $company['platforms']);
        $this->assertNotContains('memory', $company['platforms']);
        $this->assertNotContains('infodot', $company['platforms']);
    }

    public function test_the_owner_is_the_owner(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');

        $company = $this->companyIn($this->read($team->owner->uuid)->assertOk()->json(), $team);

        $this->assertSame('owner', $company['role']);
        $this->assertSame('owner', $company['infodot_role']);
    }

    public function test_a_company_that_may_not_use_the_caller_is_named_and_nothing_more(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'hr');
        $team->profileOrNew()->fill(['trading_name' => 'Northwind', 'registration_number' => '2020/123456/07'])->save();

        $body = $this->read($team->owner->uuid)->assertOk();
        $company = $this->companyIn($body->json(), $team);

        $this->assertFalse($company['access']['allowed']);
        $this->assertSame('not_activated', $company['access']['reason']);
        $this->assertArrayNotHasKey('profile', $company);
        $this->assertArrayNotHasKey('platforms', $company);
        $this->assertStringNotContainsString('2020/123456/07', $body->getContent());
    }

    public function test_the_active_business_follows_the_person(): void
    {
        $team = $this->company();
        $member = $this->memberOf($team);
        $personal = $member->ownedTeams()->where('personal_team', true)->firstOrFail();

        $this->assertSame($team->uuid, $this->read($member->uuid)->json('active_company_uuid'));

        $member->forceFill(['current_team_id' => $personal->id])->save();

        $this->assertSame($personal->uuid, $this->read($member->uuid)->json('active_company_uuid'));
    }

    public function test_a_person_with_a_second_sign_in_step_is_marked(): void
    {
        $person = $this->person();
        $person->forceFill(['two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now()])->save();

        $this->read($person->uuid)->assertOk()->assertJsonPath('person.two_factor', true);
    }

    public function test_a_suspended_person_has_no_context(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');
        $member = $this->memberOf($team);
        $member->forceFill(['suspended_at' => now()])->save();

        $body = $this->read($member->uuid)->assertOk()->json();

        $this->assertSame(['uuid' => $member->uuid, 'status' => 'suspended'], $body['person']);
        $this->assertNull($body['active_company_uuid']);
        $this->assertSame([], $body['companies']);
    }

    public function test_an_unverified_person_has_no_context(): void
    {
        $person = User::factory()->create(['email_verified_at' => null]);

        $this->read($person->uuid)->assertOk()->assertJsonPath('person.status', 'unverified')->assertJsonPath('companies', []);
    }

    public function test_an_unknown_person_is_not_found(): void
    {
        $this->read((string) Str::uuid())->assertNotFound()->assertExactJson(['error' => 'not_found']);
        $this->read('not-a-uuid')->assertNotFound();
    }

    public function test_a_caller_without_its_secret_is_refused(): void
    {
        $uuid = $this->person()->uuid;

        $this->read($uuid, secret: null)->assertUnauthorized()->assertExactJson(['error' => 'invalid_request']);
        $this->read($uuid, secret: 'wrong')->assertUnauthorized();
        $this->read($uuid, platform: null)->assertUnauthorized();
        $this->read($uuid, platform: 'hr')->assertUnauthorized();
    }

    public function test_a_platform_that_is_switched_off_is_refused(): void
    {
        config(['ecosystem.platforms.forms.active' => false]);

        $this->read($this->person()->uuid)->assertForbidden();
    }

    public function test_the_answer_differs_by_calling_platform(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'hr');

        $forHr = $this->companyIn($this->read($team->owner->uuid, 'hr', 'hr-secret')->assertOk()->json(), $team);
        $forForms = $this->companyIn($this->read($team->owner->uuid)->assertOk()->json(), $team);

        $this->assertTrue($forHr['access']['allowed']);
        $this->assertFalse($forForms['access']['allowed']);
    }

    public function test_the_profile_carries_the_description_and_whether_there_is_a_logo(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');
        $team->profileOrNew()->fill(['description' => '  Freight between Durban and Gauteng.  '])->save();

        $profile = $this->companyIn($this->read($team->owner->uuid)->assertOk()->json(), $team)['profile'];
        $this->assertSame('Freight between Durban and Gauteng.', $profile['description']);
        $this->assertNull($profile['logo']);

        $this->uploadLogo($team);
        $profile = $this->companyIn($this->read($team->owner->uuid)->assertOk()->json(), $team)['profile'];
        $this->assertIsString($profile['logo']['updated_at']);
    }

    public function test_the_profile_carries_the_journey_stage_and_level_the_business_desk_shows(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');

        // No processes published and no level chosen: the first level, in Start.
        $journey = $this->companyIn($this->read($team->owner->uuid)->assertOk()->json(), $team)['profile']['journey'];
        $this->assertSame(['stage' => 'start', 'stage_name' => 'Start', 'level' => 1, 'level_name' => 'Business foundations'], $journey);

        // The owner's chosen level wins, and brings its stage.
        app(JourneySetup::class)->chooseLevel($team, $team->owner, 5);
        $journey = $this->companyIn($this->read($team->owner->uuid)->assertOk()->json(), $team)['profile']['journey'];
        $this->assertSame(['stage' => 'manage', 'stage_name' => 'Manage', 'level' => 5, 'level_name' => 'Improving performance'], $journey);

        app(JourneySetup::class)->chooseLevel($team, $team->owner, 6);
        $this->assertSame('grow', $this->companyIn($this->read($team->owner->uuid)->assertOk()->json(), $team)['profile']['journey']['stage']);
    }

    public function test_the_journey_is_not_given_for_a_company_that_may_not_use_the_caller(): void
    {
        $team = $this->company();
        app(JourneySetup::class)->chooseLevel($team, $team->owner, 6);

        $company = $this->companyIn($this->read($team->owner->uuid)->assertOk()->json(), $team);

        $this->assertFalse($company['access']['allowed']);
        $this->assertArrayNotHasKey('profile', $company);
        $this->assertStringNotContainsString('journey', json_encode($company));
    }

    public function test_the_logo_is_handed_to_a_platform_the_person_may_use_for_the_company(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');
        $this->uploadLogo($team);
        $member = $this->memberOf($team);

        $response = $this->logo($member->uuid, $team->uuid)->assertOk();
        $this->assertContains($response->headers->get('Content-Type'), ['image/png', 'image/jpeg', 'image/webp']);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertNotSame('', $response->getContent());
    }

    public function test_the_logo_is_not_found_where_the_person_or_platform_may_not_have_it(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'hr');
        $this->uploadLogo($team);
        $outsider = $this->person();

        // The company does not use the calling platform.
        $this->logo($team->owner->uuid, $team->uuid)->assertNotFound();
        // The person is not in the company, even where the platform is allowed.
        $this->logo($outsider->uuid, $team->uuid, 'hr', 'hr-secret')->assertNotFound();
        $this->logo($team->owner->uuid, $team->uuid, 'hr', 'hr-secret')->assertOk();
        // Unknown ids and a company without a logo.
        $this->logo((string) Str::uuid(), $team->uuid, 'hr', 'hr-secret')->assertNotFound();
        $this->logo($team->owner->uuid, 'not-a-uuid', 'hr', 'hr-secret')->assertNotFound();
        $bare = $this->company('Bare Ltd');
        $this->activatePlatforms($bare, 'hr');
        $this->logo($bare->owner->uuid, $bare->uuid, 'hr', 'hr-secret')->assertNotFound();
    }

    public function test_the_logo_needs_the_platform_secret_and_connect_switched_on(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');
        $this->uploadLogo($team);

        $this->logo($team->owner->uuid, $team->uuid, secret: 'wrong')->assertUnauthorized();
        $this->logo($team->owner->uuid, $team->uuid, platform: null)->assertUnauthorized();
        config(['connect.enabled' => false]);
        $this->logo($team->owner->uuid, $team->uuid)->assertNotFound();
    }

    private function logo(string $person, string $company, ?string $platform = 'forms', ?string $secret = self::FORMS)
    {
        return $this->flushHeaders()->withHeaders(($secret === null ? [] : ['Authorization' => 'Bearer '.$secret]) + ($platform === null ? [] : ['X-Dot-Platform' => $platform]))
            ->get('/api/connect/v1/people/'.$person.'/companies/'.$company.'/logo');
    }

    private function uploadLogo(Team $team): void
    {
        Storage::fake('local');
        $this->actingAs($team->owner)->post('/business/'.$team->uuid.'/media', ['role' => 'logo', 'file' => UploadedFile::fake()->image('logo.png', 300, 300)])->assertRedirect();
        $team->unsetRelation('logo');
        auth()->forgetGuards();
    }
}
