<?php

namespace App\Services\Seminars;

use App\Models\Seminar;
use App\Models\SeminarRegistration;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;

/**
 * Refactoring Phase 2h, from SeminarService: telling the people of a seminar. Many people are told with a few queries however many there are,
 * and each person gets one notice per seminar, kind and reference.
 */
final class SeminarAudience
{
    public function __construct(private readonly InAppNotices $notices) {}

    /** Day-before and hour-before reminders to people who registered. Safe to run often: one notice per person, seminar and kind of reminder. */
    public function sendReminders(): int
    {
        $sent = 0;

        foreach (Seminar::where('status', Seminar::PUBLISHED)->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDay())->get() as $seminar) {
            $window = $seminar->starts_at->lte(now()->addHour()) ? 'hour' : 'day';

            $ids = SeminarRegistration::where('seminar_id', $seminar->id)->where('status', SeminarRegistration::REGISTERED)->pluck('user_id')->all();
            $sent += $this->noticeMany(UserNotice::SEMINAR_REMINDER, $ids, $seminar, 'seminar:'.$seminar->id.':'.$window);
        }

        return $sent;
    }

    /** Tells everyone registered or waiting, as the host (so the host is not told of their own change). */
    public function tell(string $kind, Seminar $seminar, string $suffix): void
    {
        $ids = SeminarRegistration::where('seminar_id', $seminar->id)->whereIn('status', [SeminarRegistration::REGISTERED, SeminarRegistration::WAITLIST])->pluck('user_id')->all();
        $this->noticeMany($kind, $ids, $seminar, 'seminar:'.$seminar->id.':'.$suffix, User::find($seminar->host_id));
    }

    /**
     * Tells many people the same thing with three queries however many there are (it was two per person, every ten minutes for reminders):
     * who already has this notice, then the people who do not. @param  list<int>  $userIds @return int how many were told
     */
    public function noticeMany(string $kind, array $userIds, Seminar $seminar, string $ref, ?User $actor = null): int
    {
        if ($userIds === []) {
            return 0;
        }

        $already = UserNotice::where('kind', $kind)->where('ref', mb_substr($ref, 0, 96))->whereIn('user_id', $userIds)->pluck('user_id')->all();
        $told = 0;

        foreach (User::whereIn('id', array_diff($userIds, $already))->get() as $person) {
            $told += (int) $this->notices->record($kind, $person, 'seminar', $seminar->id, $ref, $actor);
        }

        return $told;
    }
}
