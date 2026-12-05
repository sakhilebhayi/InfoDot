<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * R-79 INF-SEC-003: a server-side trail of sign-in security events (failed sign-ins, lockouts, sign-ins, password and two-factor changes),
 * written to its own log channel (`auth_audit`, kept 90 days). Holds the event, the account id when there is one, the address of the
 * request and a short hash of the email tried; never a password, a code or the email itself. Recording must never break sign-in.
 */
class RecordAuthEvents
{
    public function subscribe(Dispatcher $events): array
    {
        return [
            Failed::class => 'failed',
            Lockout::class => 'lockout',
            Login::class => 'login',
            PasswordReset::class => 'passwordReset',
            PasswordUpdatedViaController::class => 'passwordChanged',
            TwoFactorAuthenticationFailed::class => 'twoFactorFailed',
            TwoFactorAuthenticationEnabled::class => 'twoFactorEnabled',
            TwoFactorAuthenticationDisabled::class => 'twoFactorDisabled',
            RecoveryCodeReplaced::class => 'recoveryCodeUsed',
        ];
    }

    public function failed(Failed $e): void
    {
        $this->write('login.failed', $e->user?->getAuthIdentifier(), (string) ($e->credentials['email'] ?? ''));
    }

    public function lockout(Lockout $e): void
    {
        $this->write('login.lockout', null, (string) $e->request->input('email', ''));
    }

    public function login(Login $e): void
    {
        $this->write('login.success', $e->user->getAuthIdentifier());
    }

    public function passwordReset(PasswordReset $e): void
    {
        $this->write('password.reset', $e->user->getAuthIdentifier());
    }

    public function passwordChanged(PasswordUpdatedViaController $e): void
    {
        $this->write('password.changed', $e->user->getAuthIdentifier());
    }

    public function twoFactorFailed(TwoFactorAuthenticationFailed $e): void
    {
        $this->write('two_factor.failed', $e->user->getAuthIdentifier());
    }

    public function twoFactorEnabled(TwoFactorAuthenticationEnabled $e): void
    {
        $this->write('two_factor.enabled', $e->user->getAuthIdentifier());
    }

    public function twoFactorDisabled(TwoFactorAuthenticationDisabled $e): void
    {
        $this->write('two_factor.disabled', $e->user->getAuthIdentifier());
    }

    public function recoveryCodeUsed(RecoveryCodeReplaced $e): void
    {
        $this->write('two_factor.recovery_code_used', $e->user->getAuthIdentifier());
    }

    private function write(string $event, int|string|null $userId, string $emailTried = ''): void
    {
        try {
            Log::channel('auth_audit')->info($event, array_filter([
                'user' => $userId,
                'ip' => request()->ip(),
                'email_hash' => $emailTried !== '' ? substr(hash('sha256', mb_strtolower(trim($emailTried))), 0, 12) : null,
            ], fn ($v) => $v !== null));
        } catch (\Throwable) {
            // Recording is best effort: a full disk must never stop someone signing in.
        }
    }
}
