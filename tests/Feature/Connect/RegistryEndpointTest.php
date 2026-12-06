<?php

namespace Tests\Feature\Connect;

use App\Models\DotPlatform;
use App\Models\PlatformCatalogue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Platforms\PlatformTestCase;

/**
 * GET /api/connect/v1/registry (R-81): the one list of Dot platforms, for the platform that asks with its own secret.
 * Off until CONNECT_ENABLED; never anything secret, never anything about a person or a company.
 */
class RegistryEndpointTest extends PlatformTestCase
{
    private const SHEET = 'sheet-service-secret-for-tests';

    protected function setUp(): void
    {
        parent::setUp();

        config(['connect.enabled' => true, 'ecosystem.service_secrets' => ['sheet' => self::SHEET], 'ecosystem.service_secrets_next' => []]);
    }

    private function read(?string $platform = 'sheet', ?string $secret = self::SHEET, array $headers = [])
    {
        return $this->flushHeaders()->withHeaders($headers + ($secret === null ? [] : ['Authorization' => 'Bearer '.$secret]) + ($platform === null ? [] : ['X-Dot-Platform' => $platform]))
            ->getJson('/api/connect/v1/registry');
    }

    public function test_it_is_not_there_until_it_is_switched_on(): void
    {
        config(['connect.enabled' => false]);

        $this->read()->assertNotFound();
    }

    public function test_it_lists_every_platform_in_the_registry_once(): void
    {
        $response = $this->read()->assertOk()->assertJsonPath('contract', 1);

        $keys = collect($response->json('platforms'))->pluck('key')->all();

        $this->assertSame(array_keys(config('ecosystem.platforms')), $keys);
    }

    public function test_one_entry_joins_the_address_the_sign_in_registration_and_the_catalogue(): void
    {
        PlatformCatalogue::where('key', 'files')->update(['operational_status' => PlatformCatalogue::MAINTENANCE, 'tagline' => 'Every file in one place']);
        DotPlatform::create(['name' => 'Dot.Files', 'slug' => 'files', 'domain' => 'https://files.infodot.co.za', 'oauth_client_id' => 'client-files', 'redirect_uris' => [], 'scopes' => ['openid'], 'status' => 'active']);

        $platforms = collect($this->read()->assertOk()->json('platforms'))->keyBy('key');

        $files = $platforms['files'];
        $this->assertSame('Dot.Files', $files['name']);
        $this->assertSame(rtrim(config('ecosystem.platforms.files.url'), '/'), $files['url']);
        $this->assertTrue($files['active']);
        $this->assertFalse($files['internal']);
        $this->assertSame('central', $files['sign_in']);
        $this->assertTrue($files['sign_in_registered']);
        $this->assertSame('central', $files['access']);
        $this->assertSame('Every file in one place', $files['tagline']);
        $this->assertSame('maintenance', $files['state']);
        $this->assertFalse($files['available']);
        $this->assertSame(['files', 'file_versions', 'file_shares'], $files['owns']);
        $this->assertSame(['connect' => 1], $files['api']);

        $this->assertFalse($platforms['sheet']['sign_in_registered']);
        $this->assertTrue($platforms['memory']['internal']);
        $this->assertSame('own', $platforms['charts']['sign_in']);
        $this->assertSame('own', $platforms['mines']['access']);
        $this->assertSame('operational', $platforms['infodot']['state']);
        $this->assertTrue($platforms['infodot']['available']);
    }

    public function test_nothing_secret_is_in_the_answer(): void
    {
        DotPlatform::create(['name' => 'Dot.Sheet', 'slug' => 'sheet', 'domain' => 'https://sheets.infodot.co.za', 'oauth_client_id' => 'client-id-that-must-not-leak', 'redirect_uris' => ['https://sheets.infodot.co.za/sso/callback'], 'scopes' => ['openid'], 'status' => 'active']);

        $body = $this->read()->assertOk()->getContent();

        $this->assertStringNotContainsString(self::SHEET, $body);
        $this->assertStringNotContainsString('client-id-that-must-not-leak', $body);
        $this->assertStringNotContainsString('sso/callback', $body);
        $this->assertStringNotContainsString('secret', strtolower($body));
    }

    public function test_a_caller_without_its_secret_is_refused(): void
    {
        $this->read(secret: null)->assertUnauthorized()->assertExactJson(['error' => 'invalid_request']);
        $this->read(secret: 'wrong')->assertUnauthorized();
        $this->read(platform: null)->assertUnauthorized();
        // Another platform's name with this platform's secret proves nothing.
        $this->read(platform: 'files')->assertUnauthorized();
    }

    public function test_the_replacement_secret_is_accepted_during_a_rotation(): void
    {
        config(['ecosystem.service_secrets_next' => ['sheet' => 'the-next-sheet-secret']]);

        $this->read(secret: 'the-next-sheet-secret')->assertOk();
    }

    public function test_a_platform_that_is_switched_off_is_refused(): void
    {
        config(['ecosystem.platforms.sheet.active' => false]);

        $this->read()->assertForbidden();
    }

    public function test_an_unchanged_registry_answers_not_modified(): void
    {
        $first = $this->read()->assertOk();
        $etag = $first->headers->get('ETag');

        $this->assertNotEmpty($etag);
        $this->assertStringContainsString('max-age=300', (string) $first->headers->get('Cache-Control'));

        $this->read(headers: ['If-None-Match' => $etag])->assertStatus(304);

        PlatformCatalogue::where('key', 'files')->update(['operational_status' => PlatformCatalogue::DEGRADED]);

        $this->read(headers: ['If-None-Match' => $etag])->assertOk();
    }

    public function test_each_platform_has_its_own_allowance(): void
    {
        config(['connect.registry_per_minute' => 2, 'ecosystem.service_secrets' => ['sheet' => self::SHEET, 'files' => 'files-secret']]);
        RateLimiter::clear('connect-registry:sheet');

        $this->read()->assertOk();
        $this->read()->assertOk();
        $this->read()->assertStatus(429);

        $this->read(platform: 'files', secret: 'files-secret')->assertOk();
    }

    public function test_every_platform_that_owns_records_is_in_the_registry(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys(config('connect.owns')), array_keys(config('ecosystem.platforms')))));
    }
}
