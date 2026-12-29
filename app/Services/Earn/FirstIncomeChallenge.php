<?php

namespace App\Services\Earn;

use App\Models\ChallengeEnrolment;
use App\Models\User;
use App\Support\Processes\Rhythm;

/**
 * The 30-day first-income challenge (R-76 P5). One task a day; a day opens on its date and stays open, so a missed day can be done later. The
 * streak counts days ticked in a row up to today. Day 30, "first rand earned", is ticked by the person when they have been paid; it records
 * only that it happened, never an amount. Reminders are on the page (the host's cron is essential-only).
 */
class FirstIncomeChallenge
{
    public function for(User $user): ?ChallengeEnrolment
    {
        return ChallengeEnrolment::where('user_id', $user->getKey())->first();
    }

    public function start(User $user, bool $contentConsent): ChallengeEnrolment
    {
        return $this->for($user) ?? ChallengeEnrolment::create(['user_id' => $user->getKey(), 'started_on' => Rhythm::today()->toDateString(), 'done' => [], 'content_consent' => $contentConsent]);
    }

    public function today(ChallengeEnrolment $e): int
    {
        return min(30, (int) $e->started_on->startOfDay()->diffInDays(Rhythm::today()) + 1);
    }

    /** @return list<array{day: int, title: string, body: string, open: bool, done: bool}> */
    public function days(ChallengeEnrolment $e): array
    {
        $today = $this->today($e);
        $done = array_map('intval', (array) $e->done);

        return array_map(fn (int $day, array $task) => ['day' => $day, 'title' => $task[0], 'body' => $task[1], 'open' => $day <= $today, 'done' => in_array($day, $done, true)],
            array_keys(config('earn_challenge.days')), array_values(config('earn_challenge.days')));
    }

    /**
     * The 30 tasks by name, for someone who has not joined yet.
     *
     * @return list<array{day: int, title: string}>
     */
    public function outline(): array
    {
        return array_map(fn (int $day, array $task) => ['day' => $day, 'title' => $task[0]], array_keys(config('earn_challenge.days')), array_values(config('earn_challenge.days')));
    }

    public function streak(ChallengeEnrolment $e): int
    {
        $done = array_map('intval', (array) $e->done);
        $streak = 0;

        for ($day = $this->today($e); $day >= 1; $day--) {
            if (! in_array($day, $done, true)) {
                if ($day === $this->today($e)) {
                    continue;   // today not done yet does not break the streak
                }

                break;
            }

            $streak++;
        }

        return $streak;
    }

    public function tick(ChallengeEnrolment $e, int $day, bool $done): void
    {
        if ($day < 1 || $day > 30 || $day > $this->today($e)) {
            return;
        }

        $days = array_values(array_diff(array_map('intval', (array) $e->done), [$day]));

        if ($done) {
            $days[] = $day;
            sort($days);
        }

        $e->forceFill(['done' => $days, 'first_income_at' => $day === 30 ? ($done ? now() : null) : $e->first_income_at])->save();
    }

    public function leave(User $user): void
    {
        ChallengeEnrolment::where('user_id', $user->getKey())->delete();
    }
}
