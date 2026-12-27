<?php

namespace Tests\Feature\Auth;

use App\Actions\Fortify\ThrottledConfirmPassword;
use App\Http\Controllers\Auth\ResendVerificationEmailController;
use App\Http\Responses\GenericPasswordResetLinkResponse;
use App\Http\Responses\VerifiedEmailResponse;
use App\Models\User;
use App\Services\Accounts\AccountSuspension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Actions\ConfirmPassword;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController;
use Tests\TestCase;

/**
 * Refactoring Phase 4i: pins what FortifyServiceProvider sets up: the bindings, the sign-in check, each page's view and
 * the two rate limits, so splitting boot() into smaller methods cannot change any of it.
 */
class FortifyServiceProviderPinTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_binds_the_four_replacements(): void
    {
        $this->assertInstanceOf(ResendVerificationEmailController::class, app(EmailVerificationNotificationController::class));
        $this->assertInstanceOf(VerifiedEmailResponse::class, app(VerifyEmailResponse::class));
        $this->assertSame(app(VerifyEmailResponse::class), app(VerifyEmailResponse::class));
        $this->assertInstanceOf(GenericPasswordResetLinkResponse::class, app(FailedPasswordResetLinkRequestResponse::class));
        $this->assertInstanceOf(ThrottledConfirmPassword::class, app(ConfirmPassword::class));
    }

    public function test_each_guest_page_uses_its_view(): void
    {
        $this->get('/login')->assertOk()->assertViewIs('auth.login');
        $this->get('/register')->assertOk()->assertViewIs('auth.register');
        $this->get('/forgot-password')->assertOk()->assertViewIs('auth.forgot-password');
        $this->get('/reset-password/some-token?email=a@example.org')->assertOk()->assertViewIs('auth.reset-password')->assertViewHas('request');
    }

    public function test_the_signed_in_pages_use_their_views(): void
    {
        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->get('/email/verify')->assertOk()->assertViewIs('auth.verify-email');

        $this->actingAs(User::factory()->create())->get('/user/confirm-password')->assertOk()->assertViewIs('auth.confirm-password');
    }

    public function test_the_register_page_keeps_only_known_sources(): void
    {
        $this->get('/register?from=processes')->assertOk();
        $this->assertSame('processes', session('signup.from'));

        session()->forget('signup.from');
        $this->get('/register?from=elsewhere')->assertOk();
        $this->assertNull(session('signup.from'));

        $this->get('/register?from[]=hero')->assertOk();
        $this->assertNull(session('signup.from'));
    }

    public function test_a_wrong_password_gets_the_usual_answer_even_for_a_suspended_account(): void
    {
        $user = User::factory()->create(['email' => 'held@example.org']);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->post('/login', ['email' => 'held@example.org', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->assertStringNotContainsString(AccountSuspension::MESSAGE, (string) session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_a_suspended_account_with_the_right_password_is_told_and_stays_out(): void
    {
        $user = User::factory()->create(['email' => 'held@example.org']);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->post('/login', ['email' => 'held@example.org', 'password' => 'password'])->assertSessionHasErrors(['email' => AccountSuspension::MESSAGE]);
        $this->assertGuest();
    }

    public function test_a_right_password_signs_in_and_an_old_hash_is_upgraded(): void
    {
        $old = password_hash('password', PASSWORD_BCRYPT, ['cost' => 5]);
        $user = User::factory()->create(['email' => 'fine@example.org']);
        $user->forceFill(['password' => $old])->save();

        $this->post('/login', ['email' => 'fine@example.org', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $fresh = (string) $user->fresh()->password;
        $this->assertNotSame($old, $fresh);
        $this->assertTrue(Hash::check('password', $fresh));
    }

    public function test_the_login_limiter_sets_three_limits_with_a_cleaned_email(): void
    {
        $request = Request::create('/login', 'POST', ['email' => '  A@Example.org ']);
        $request->server->set('REMOTE_ADDR', '10.0.0.9');

        $limits = RateLimiter::limiter('login')($request);

        $this->assertCount(3, $limits);
        $this->assertSame(['login:email:'.sha1('a@example.org').'|10.0.0.9', 'login-address:10.0.0.9', 'login-account:email:'.sha1('a@example.org')], array_map(fn ($l) => $l->key, $limits));
        $this->assertSame([5, 30, 20], array_map(fn ($l) => $l->maxAttempts, $limits));
        $this->assertSame([60, 60, 900], array_map(fn ($l) => $l->decaySeconds, $limits));
    }

    public function test_the_login_limiter_counts_an_existing_account_by_its_id(): void
    {
        $user = User::factory()->create(['email' => 'a@example.org']);
        $limits = RateLimiter::limiter('login')(Request::create('/login', 'POST', ['email' => ' A@Example.org'], server: ['REMOTE_ADDR' => '10.0.0.9']));

        $this->assertSame(['login:user:'.$user->id.'|10.0.0.9', 'login-address:10.0.0.9', 'login-account:user:'.$user->id], array_map(fn ($l) => $l->key, $limits));
    }

    public function test_the_two_factor_limiter_is_five_a_minute_per_pending_sign_in(): void
    {
        $request = Request::create('/two-factor-challenge', 'POST');
        $request->setLaravelSession($session = app('session.store'));
        $session->put('login.id', 42);

        $limit = RateLimiter::limiter('two-factor')($request);

        $this->assertSame(42, $limit->key);
        $this->assertSame(5, $limit->maxAttempts);
        $this->assertSame(60, $limit->decaySeconds);
    }
}
