<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * The name an account is counted under when attempts are limited by email address (sign-in, forgot password, reset password). The database
 * matches an address while ignoring capitals, accents and some invisible characters, so counting the typed text would give every spelling its
 * own allowance. The account is therefore looked up the way sign-in looks it up, and counted by its id (Fortify advisory GHSA-j2hx-42rj-gx4f).
 */
final class AccountLimitKey
{
    public static function for(mixed $email): string
    {
        $email = is_string($email) ? mb_strtolower(trim(mb_scrub($email))) : '';
        if ($email === '') {
            return 'none';
        }

        try {
            $user = Auth::createUserProvider(config('auth.guards.'.config('fortify.guard', 'web').'.provider'))?->retrieveByCredentials(['email' => $email]);
        } catch (QueryException) {
            $user = null; // text the database refuses to compare belongs to no account
        }

        // Without an account the spellings are folded together as well, so the limit itself does not say which addresses have one.
        return $user !== null
            ? 'user:'.$user->getAuthIdentifier()
            : 'email:'.sha1(Str::lower(Str::transliterate((string) preg_replace('/[\p{C}\p{M}\p{Z}]+/u', '', $email))));
    }
}
