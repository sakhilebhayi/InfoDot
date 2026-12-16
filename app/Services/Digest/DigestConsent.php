<?php

namespace App\Services\Digest;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who has agreed to the Business Growth Digest, and how they want it (D2, owner decisions 2026-12-15: opt-in only). Opting in, changing
 * how it arrives and unsubscribing all go through here, so each change is also written to `digest_consents`, the record of consent.
 * Unsubscribing from the digest changes nothing else: account, security and the other emails stay as they were.
 */
class DigestConsent
{
    public const SOURCES = ['signup', 'settings', 'invite', 'unsubscribe'];

    public function optIn(User $user, string $source, bool $email = true, bool $inApp = true): void
    {
        if (! $email && ! $inApp) {
            $this->optOut($user, $source);

            return;
        }
        $changed = $user->digest_opted_in_at === null || $user->digest_email !== $email || $user->digest_in_app !== $inApp;
        $user->forceFill([
            'digest_opted_in_at' => $user->digest_opted_in_at ?? now(),
            'digest_email' => $email,
            'digest_in_app' => $inApp,
            'digest_asked_at' => $user->digest_asked_at ?? now(),
        ])->save();
        if ($changed) {
            $this->log($user, 'opt_in', $source, $email, $inApp);
        }
    }

    public function optOut(User $user, string $source): void
    {
        $was = $user->digest_opted_in_at !== null;
        $user->forceFill(['digest_opted_in_at' => null, 'digest_asked_at' => $user->digest_asked_at ?? now()])->save();
        if ($was) {
            $this->log($user, 'opt_out', $source, false, false);
        }
    }

    /** The invitation was answered "No thanks": it is not shown again. */
    public function declined(User $user, string $source): void
    {
        if ($user->digest_asked_at === null) {
            $user->forceFill(['digest_asked_at' => now()])->save();
            $this->log($user, 'declined', $source, false, false);
        }
    }

    public function shouldInvite(User $user): bool
    {
        return $user->digest_opted_in_at === null && $user->digest_asked_at === null;
    }

    /** @return Builder<User> people who opted in to the digest by email and confirmed their address (suppression is checked at sending) */
    public static function emailReaders(): Builder
    {
        return User::query()->whereNotNull('digest_opted_in_at')->where('digest_email', true)->whereNotNull('email_verified_at');
    }

    private function log(User $user, string $action, string $source, bool $email, bool $inApp): void
    {
        DB::table('digest_consents')->insert([
            'user_id' => $user->id, 'action' => $action, 'source' => in_array($source, self::SOURCES, true) ? $source : 'settings',
            'email' => $email, 'in_app' => $inApp, 'created_at' => now(),
        ]);
    }
}
