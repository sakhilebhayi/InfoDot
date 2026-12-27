<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\ThrottledConfirmPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Controllers\Auth\ResendVerificationEmailController;
use App\Http\Responses\GenericPasswordResetLinkResponse;
use App\Http\Responses\VerifiedEmailResponse;
use App\Models\User;
use App\Services\Accounts\AccountSuspension;
use App\Support\AccountLimitKey;
use App\Support\NextSteps;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmPassword;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController;

/**
 * How InfoDot's sign-in works on top of Fortify: the replaced responses, the suspended-account check, the page for each
 * step and the sign-in limits.
 */
class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Fortify registers the route against its own controller; ours adds the answer for a mail server that is down.
        $this->app->bind(EmailVerificationNotificationController::class, ResendVerificationEmailController::class);
        // R-54: a platform's pending sign-in continues after the address is confirmed.
        $this->app->singleton(VerifyEmailResponse::class, VerifiedEmailResponse::class);
        // R-72 (S-04): "forgot password" never says whether an account uses the address.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, GenericPasswordResetLinkResponse::class);
        // R-72 (S-05): confirming the password is limited per account, on the page and in the settings dialogs.
        $this->app->bind(ConfirmPassword::class, ThrottledConfirmPassword::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Fortify::authenticateUsing(fn (Request $request) => $this->authenticate($request));

        $this->views();
        $this->rateLimits();
    }

    /**
     * A suspended account cannot sign in. The credentials are checked first, exactly as before, so the suspension is
     * only ever mentioned to someone who knows the password: a wrong password gets the usual answer.
     */
    private function authenticate(Request $request): ?Authenticatable
    {
        $guard = Auth::guard(config('fortify.guard'));
        $credentials = $request->only(Fortify::username(), 'password');

        if (! $guard->validate($credentials)) {
            return null;
        }

        $user = $guard->getLastAttempted();

        if ($user instanceof User && $user->isSuspended()) {
            throw ValidationException::withMessages([Fortify::username() => [AccountSuspension::MESSAGE]]);
        }

        // The framework's own sign-in upgrades an old password hash at this point; keep doing so.
        $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);

        return $user;
    }

    /** The page each sign-in step shows. */
    private function views(): void
    {
        Fortify::loginView(fn () => view('auth.login'));

        Fortify::registerView(function () {
            // R-73: which homepage button brought the person here (only these values; anything else is ignored). Kept in the session,
            // which already exists, and stored with the "account created" step, so no new cookie or consent is needed.
            $from = request()->query('from');
            if (is_string($from) && in_array($from, CreateNewUser::SIGNUP_SOURCES, true)) {
                session()->put('signup.from', $from);
            }
            // The situation chosen in the next step page's hero, filled in on the company form for the person to check or change.
            if (($stage = NextSteps::stage(request()->query('stage'))) !== null) {
                session()->put('signup.stage', $stage);
            }

            return view('auth.register');
        });

        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn ($request) => view('auth.reset-password', ['request' => $request]));
        Fortify::verifyEmailView(fn () => view('auth.verify-email'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));
    }

    /** The sign-in and two-step code limits. */
    private function rateLimits(): void
    {
        RateLimiter::for('login', function (Request $request) {
            // R-54 and GHSA-j2hx-42rj-gx4f: every way of writing one account's address is that one account to the limiter, so a guesser
            // cannot multiply the allowance by changing case or adding characters the database ignores.
            $account = AccountLimitKey::for($request->input(Fortify::username()));

            // Three limits: the email-and-address pair, the address on its own (so one address cannot keep trying by
            // changing the email each time), and the account on its own (so a spread of addresses cannot share the
            // guessing of one password out between them).
            return [
                Limit::perMinute(5)->by('login:'.$account.'|'.$request->ip()),
                Limit::perMinute(30)->by('login-address:'.$request->ip()),
                Limit::perMinutes(15, 20)->by('login-account:'.$account),
            ];
        });

        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by($request->session()->get('login.id')));
    }
}
