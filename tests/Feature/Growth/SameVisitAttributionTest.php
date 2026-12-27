<?php

namespace Tests\Feature\Growth;

use App\Models\AcquisitionTouch;
use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * R-71 with same-visit attribution: a visitor who arrives through a tagged link (from InfoDot's social posts, say) and registers in that
 * same visit without answering the cookie banner is counted, from the arrival waiting in the session, with no cookie set. Decline still
 * discards it, the cookie still wins when both exist, and the waiting arrival is removed once the account's row is written.
 */
class SameVisitAttributionTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email): ?AcquisitionTouch
    {
        $password = 'Pw-'.bin2hex(random_bytes(10)).'-Aa1';
        $response = $this->post('/register', ['name' => 'Lerato Mokoena', 'email' => $email, 'password' => $password, 'password_confirmation' => $password, 'terms' => 'on']);
        $response->assertCookieMissing((string) config('acquisition.cookie'));

        $user = User::where('email', $email)->first();
        $this->assertNotNull($user, 'the account was created');

        return AcquisitionTouch::where('user_id', $user->id)->first();
    }

    public function test_a_tagged_social_arrival_then_registration_in_the_same_visit_is_counted_without_a_cookie(): void
    {
        $this->get('/?utm_source=tiktok&utm_medium=social&utm_campaign=december')->assertOk()->assertCookieMissing((string) config('acquisition.cookie'));

        $touch = $this->register('lerato@example.org');

        $this->assertNotNull($touch);
        $this->assertSame('social', $touch->channel);
        $this->assertSame('tiktok', $touch->utm_source);
        $this->assertSame('social', $touch->utm_medium);
        $this->assertSame('december', $touch->utm_campaign);
        $this->assertSame('/', $touch->landing_path);
        $this->assertNotNull($touch->touched_at);
        $this->assertFalse(session()->has((string) config('acquisition.pending_key')), 'the waiting arrival is removed once recorded');
    }

    public function test_a_social_referrer_with_no_tags_is_social_and_a_search_referrer_stays_organic(): void
    {
        $this->withHeader('Referer', 'https://www.instagram.com/infodot/')->get('/')->assertOk();
        $touch = $this->register('social@example.org');
        $this->assertSame('social', $touch?->channel);
        $this->assertSame('www.instagram.com', $touch?->referrer_host);

        auth()->logout();
        session()->flush();

        $this->withHeader('Referer', 'https://www.google.com/search?q=business')->get('/')->assertOk();
        $this->assertSame('organic', $this->register('search@example.org')?->channel);
    }

    public function test_after_decline_the_arrival_is_not_used(): void
    {
        $this->get('/?utm_source=facebook&utm_medium=social')->assertOk();
        $this->post(route('cookie-consent'), ['choice' => 'declined'])->assertCookie((string) config('acquisition.consent_cookie'), 'declined');

        $this->withCookie((string) config('acquisition.consent_cookie'), 'declined');
        $touch = $this->register('declined@example.org');

        $this->assertSame('direct', $touch?->channel);
        $this->assertNull($touch?->utm_source);
        $this->assertNull($touch?->touched_at);
    }

    public function test_a_waiting_arrival_is_ignored_when_the_browser_says_declined(): void
    {
        // Normally Decline removes the waiting arrival; even if one were left behind, a declined browser is never attributed.
        $this->withSession([(string) config('acquisition.pending_key') => ['r' => null, 'u' => ['source' => 'x', 'medium' => 'social'], 'h' => null, 'p' => '/', 'at' => time()]]);
        $this->withCookie((string) config('acquisition.consent_cookie'), 'declined');

        $this->assertSame('direct', $this->register('stale@example.org')?->channel);
        $this->assertFalse(session()->has((string) config('acquisition.pending_key')));
    }

    public function test_the_cookie_wins_over_a_waiting_arrival(): void
    {
        $this->withCookie((string) config('acquisition.consent_cookie'), 'accepted');
        $cookie = $this->get('/?ref=KHANYI-7&utm_source=newsletter&utm_medium=email')->getCookie((string) config('acquisition.cookie'), false);
        $this->assertNotNull($cookie);

        $this->withSession([(string) config('acquisition.pending_key') => ['r' => null, 'u' => ['source' => 'tiktok', 'medium' => 'social'], 'h' => null, 'p' => '/', 'at' => time()]]);
        $this->withCookie((string) config('acquisition.cookie'), CookieValuePrefix::remove(decrypt($cookie->getValue(), false)));

        $touch = $this->register('both@example.org');

        $this->assertSame('referral', $touch?->channel);
        $this->assertSame('newsletter', $touch?->utm_source);
        $this->assertFalse(session()->has((string) config('acquisition.pending_key')));
    }

    public function test_a_tampered_waiting_arrival_is_checked_like_the_cookie(): void
    {
        $this->withSession([(string) config('acquisition.pending_key') => ['r' => 'bad code!', 'u' => ['source' => '<b>', 'medium' => 'social', 'evil' => 'x'], 'h' => 'Not A Host!', 'p' => 'nope', 'at' => time()]]);

        $touch = $this->register('tampered@example.org');

        $this->assertSame('social', $touch?->channel);
        $this->assertNull($touch?->referral_code);
        $this->assertNull($touch?->utm_source);
        $this->assertNull($touch?->referrer_host);
        $this->assertNull($touch?->landing_path);
    }

    public function test_an_old_or_oversized_waiting_arrival_is_read_as_nothing(): void
    {
        $this->withSession([(string) config('acquisition.pending_key') => ['r' => 'GOODCODE', 'u' => [], 'h' => null, 'p' => '/', 'at' => time() - 40 * 86400]]);
        $this->assertSame('direct', $this->register('old@example.org')?->channel);

        auth()->logout();
        session()->flush();

        $this->withSession([(string) config('acquisition.pending_key') => ['r' => 'GOODCODE', 'u' => ['source' => str_repeat('a', 2000)], 'h' => null, 'p' => '/', 'at' => time()]]);
        $this->assertSame('direct', $this->register('big@example.org')?->channel);
    }
}
