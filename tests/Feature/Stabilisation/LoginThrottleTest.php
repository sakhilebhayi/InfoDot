<?php

namespace Tests\Feature\Stabilisation;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Sign-in was limited per email-and-address pair only, so one address could keep trying as long as
 * it changed the email each time. There are now two limits: the pair, and the address on its own.
 */
class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_in_has_a_limit_for_the_pair_and_one_for_the_address(): void
    {
        $request = Request::create('/login', 'POST', ['email' => 'pat@example.com'], server: ['REMOTE_ADDR' => '203.0.113.9']);

        $limits = RateLimiter::limiter('login')($request);

        $this->assertIsArray($limits);
        $this->assertCount(3, $limits); // R-54 added the account-wide limit
        $this->assertContainsOnlyInstancesOf(Limit::class, $limits);

        [$pair, $address, $account] = $limits;
        $this->assertSame(5, $pair->maxAttempts);
        // The pair is counted by the account, not by the text typed for it (AccountLimitKey), and never holds the email in clear.
        $this->assertStringNotContainsString('pat@example.com', (string) $pair->key);
        $this->assertStringContainsString('203.0.113.9', (string) $pair->key);
        $other = RateLimiter::limiter('login')(Request::create('/login', 'POST', ['email' => 'sam@example.com'], server: ['REMOTE_ADDR' => '203.0.113.9']));
        $this->assertNotSame($pair->key, $other[0]->key);
        $this->assertSame(30, $address->maxAttempts);
        $this->assertStringNotContainsString('pat@example.com', (string) $address->key);
        $this->assertStringContainsString('203.0.113.9', (string) $address->key);
        $this->assertNotSame($pair->key, $address->key);

        // R-54: the account on its own, across every address: twenty in fifteen minutes, keyed by a hash (never the address in clear).
        $this->assertSame(20, $account->maxAttempts);
        $this->assertSame(900, $account->decaySeconds);
        $this->assertStringNotContainsString('pat@example.com', (string) $account->key);
    }

    public function test_the_sixth_try_for_one_email_is_refused(): void
    {
        User::factory()->create(['email' => 'pat@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'pat@example.com', 'password' => Str::random(16)])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => 'pat@example.com', 'password' => Str::random(16)])->assertStatus(429);
    }

    public function test_one_address_cannot_keep_going_by_changing_the_email(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->post('/login', ['email' => "person{$i}@example.com", 'password' => Str::random(16)])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => 'another@example.com', 'password' => Str::random(16)])->assertStatus(429);
        $this->assertGuest();
    }
}
