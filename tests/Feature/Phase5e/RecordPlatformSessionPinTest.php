<?php

namespace Tests\Feature\Phase5e;

use App\Listeners\Sso\RecordPlatformSession;
use App\Models\DotPlatform;
use App\Models\SsoPlatformSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Events\AccessTokenCreated;
use Tests\TestCase;

/**
 * Refactoring Phase 5e: pins the RecordPlatformSession listener as it behaves today: what it records for each AccessTokenCreated shape,
 * the events it ignores (no user, unknown or empty client), and a repeated token moving last_issued_at on the same row.
 */
class RecordPlatformSessionPinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow('2026-12-12 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makePlatform(string $slug, array $values = []): DotPlatform
    {
        return DotPlatform::create($values + [
            'name' => 'Dot.'.ucfirst($slug), 'slug' => $slug, 'domain' => "https://$slug.test", 'oauth_client_id' => 'client-'.$slug,
            'redirect_uris' => [], 'scopes' => ['openid'], 'status' => 'active',
        ]);
    }

    private function fire(?string $userId, string $clientId): void
    {
        (new RecordPlatformSession)->handle(new AccessTokenCreated('token-1', $userId, $clientId));
    }

    public function test_the_listener_is_wired_to_access_token_created(): void
    {
        Event::fake();
        Event::assertListening(AccessTokenCreated::class, RecordPlatformSession::class);
    }

    public function test_a_known_platform_and_user_records_a_session_and_platform_health(): void
    {
        $user = User::factory()->create();
        $platform = $this->makePlatform('pin');
        $other = $this->makePlatform('other');

        $this->fire((string) $user->id, 'client-pin');

        $session = SsoPlatformSession::query()->sole();
        $this->assertSame($user->id, (int) $session->user_id);
        $this->assertSame($platform->id, (int) $session->dot_platform_id);
        $this->assertSame('2026-12-12 10:00:00', $session->last_issued_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 10:00:00', $platform->fresh()->last_authenticated_at->format('Y-m-d H:i:s'));
        $this->assertNull($other->fresh()->last_authenticated_at);
    }

    public function test_dispatching_the_event_runs_the_listener(): void
    {
        $user = User::factory()->create();
        $platform = $this->makePlatform('pin');

        event(new AccessTokenCreated('token-2', (string) $user->id, 'client-pin'));

        $this->assertTrue(SsoPlatformSession::where('user_id', $user->id)->where('dot_platform_id', $platform->id)->exists());
    }

    public function test_a_repeated_token_updates_the_same_row(): void
    {
        $user = User::factory()->create();
        $platform = $this->makePlatform('pin');

        $this->fire((string) $user->id, 'client-pin');
        $first = SsoPlatformSession::query()->sole();

        Carbon::setTestNow('2026-12-13 11:30:00');
        $this->fire((string) $user->id, 'client-pin');

        $again = SsoPlatformSession::query()->sole();
        $this->assertSame($first->id, $again->id);
        $this->assertSame('2026-12-13 11:30:00', $again->last_issued_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 10:00:00', $again->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 11:30:00', $platform->fresh()->last_authenticated_at->format('Y-m-d H:i:s'));
    }

    public function test_one_user_on_two_platforms_and_two_users_on_one_platform_make_separate_rows(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->makePlatform('pin');
        $this->makePlatform('other');

        $this->fire((string) $first->id, 'client-pin');
        $this->fire((string) $first->id, 'client-other');
        $this->fire((string) $second->id, 'client-pin');

        $this->assertSame(3, SsoPlatformSession::query()->count());
    }

    public function test_an_event_with_no_user_records_nothing(): void
    {
        $platform = $this->makePlatform('pin');

        foreach ([null, '', '0'] as $userId) {
            $this->fire($userId, 'client-pin');
        }

        $this->assertSame(0, SsoPlatformSession::query()->count());
        $this->assertNull($platform->fresh()->last_authenticated_at);
    }

    public function test_an_unknown_or_empty_client_records_nothing(): void
    {
        $user = User::factory()->create();
        $platform = $this->makePlatform('pin');

        $this->fire((string) $user->id, 'client-unknown');
        $this->fire((string) $user->id, '');

        $this->assertSame(0, SsoPlatformSession::query()->count());
        $this->assertNull($platform->fresh()->last_authenticated_at);
    }

    public function test_a_switched_off_platform_is_still_recorded_so_signing_out_everywhere_reaches_it_once_it_is_back(): void
    {
        $user = User::factory()->create();
        $platform = $this->makePlatform('pin', ['status' => 'inactive']);

        $this->fire((string) $user->id, 'client-pin');

        $this->assertSame($platform->id, (int) SsoPlatformSession::query()->sole()->dot_platform_id);
        $this->assertNotNull($platform->fresh()->last_authenticated_at);
    }

    public function test_a_user_id_with_no_account_records_nothing(): void
    {
        $platform = $this->makePlatform('pin');

        $this->fire('999999', 'client-pin');

        $this->assertSame(0, SsoPlatformSession::query()->count());
        $this->assertNull($platform->fresh()->last_authenticated_at);
    }
}
