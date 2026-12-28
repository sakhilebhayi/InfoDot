<?php

namespace App\Support\Processes;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Guided onboarding G4: how often a process comes round, and the dates that follow from it. Every date is a calendar day in South Africa, held
 * as midnight UTC like the other dates of a process, so a page opened after midnight already belongs to the new day.
 */
final class Rhythm
{
    /** How each rhythm reads after "comes round". */
    public const LABELS = [
        'daily' => 'every day',
        'six_days' => 'every day except Sunday',
        'weekdays' => 'every weekday, Monday to Friday',
        'weekly' => 'every week',
        'monthly' => 'every month',
        'two_monthly' => 'every two months',
        'quarterly' => 'every three months',
        'yearly' => 'every year',
    ];

    /** Rhythms that come round on most days of the week. */
    public const DAYS = ['daily', 'six_days', 'weekdays'];

    private const MONTHS = ['monthly' => 1, 'two_monthly' => 2, 'quarterly' => 3, 'yearly' => 12];

    public static function today(): CarbonImmutable
    {
        return self::day(now((string) config('app.display_timezone', 'Africa/Johannesburg')));
    }

    /** Monday of this week, as a day. */
    public static function monday(): CarbonImmutable
    {
        return self::today()->startOfWeek(CarbonInterface::MONDAY);
    }

    /** The first date a process comes round, from the day chosen: a day it does not run on moves to Monday. */
    public static function first(string $rhythm, CarbonInterface $from): CarbonImmutable
    {
        $day = self::day($from);

        return ($rhythm === 'weekdays' && $day->isWeekend()) || ($rhythm === 'six_days' && $day->isSunday()) ? $day->next(CarbonInterface::MONDAY) : $day;
    }

    /**
     * The first date after `$after`. Counted from the day first chosen, never from the last date, so the 31st stays the 31st after a short
     * month, and dates that went by unused are passed over together.
     */
    public static function next(string $rhythm, CarbonInterface $from, CarbonInterface $after): CarbonImmutable
    {
        $from = self::first($rhythm, $from);
        $after = self::day($after);

        if ($from->gt($after)) {
            return $from;
        }

        if (in_array($rhythm, self::DAYS, true)) {
            return self::first($rhythm, $after->addDay());
        }

        if ($rhythm === 'weekly') {
            return $from->addWeeks(intdiv((int) $from->diffInDays($after), 7) + 1);
        }

        $months = self::MONTHS[$rhythm];
        $times = intdiv(($after->year - $from->year) * 12 + $after->month - $from->month, $months);
        $date = $from->addMonthsNoOverflow($times * $months);

        return $date->gt($after) ? $date : $from->addMonthsNoOverflow(($times + 1) * $months);
    }

    private static function day(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString(), 'UTC');
    }
}
