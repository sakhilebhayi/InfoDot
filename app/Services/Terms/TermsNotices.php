<?php

namespace App\Services\Terms;

use App\Mail\TermsChangedMail;
use App\Models\EmailSuppression;
use App\Models\TermsNotice;
use App\Models\User;
use App\Support\ReservedEmailDomains;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Tells people who were already members that the terms changed (owner, 2026-12-29). It is about their account, so it does not depend on
 * their marketing choices. The day the new terms apply to a person is counted from the email they were sent, as the terms say.
 */
class TermsNotices
{
    /** @return Builder<User> members from before the change who have not been told yet, whether or not they can be emailed */
    public function waiting(): Builder
    {
        $changed = CarbonImmutable::parse(config('terms.changed_on'), config('app.display_timezone'))->utc();

        return User::query()->where('created_at', '<', $changed)
            ->whereNotIn('id', TermsNotice::query()->where('version', config('terms.version'))->select('user_id'));
    }

    /** Why this person cannot be emailed, or null when they can. */
    public function obstacle(User $user): ?string
    {
        return match (true) {
            $user->email_verified_at === null => 'address not confirmed',
            ReservedEmailDomains::isReserved((string) $user->email) => 'test address',
            EmailSuppression::covers((string) $user->email) => 'address does not accept our email',
            default => null,
        };
    }

    public function appliesOn(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.display_timezone'))->addDays((int) config('terms.days'))->startOfDay();
    }

    /** Emails one person and records it. A message that did not leave is not recorded, so the next run tries that person again. */
    public function send(User $user): bool
    {
        $day = $this->appliesOn();

        try {
            Mail::to($user->email)->sendNow(new TermsChangedMail($user, $day));
        } catch (\Throwable $e) {
            Log::error('terms.notice_failed', ['category' => 'mail', 'exception' => $e::class]);

            return false;
        }
        TermsNotice::create(['user_id' => $user->id, 'version' => config('terms.version'), 'emailed_at' => now(), 'applies_on' => $day->toDateString()]);

        return true;
    }

    /** The message to show this person inside InfoDot: only after the email went out, until they close it. */
    public function open(User $user): ?TermsNotice
    {
        return TermsNotice::query()->where('user_id', $user->id)->where('version', config('terms.version'))
            ->whereNotNull('emailed_at')->whereNull('closed_at')->first();
    }

    public function close(User $user): void
    {
        $this->open($user)?->update(['closed_at' => now()]);
    }
}
