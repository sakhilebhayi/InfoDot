<?php

namespace Tests\Unit;

use App\Support\Processes\Rhythm;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Guided onboarding G4: the dates a process comes round on. */
class RhythmTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> rhythm, first chosen, after, next */
    public static function dates(): array
    {
        return [
            'the next day, over a year end' => ['daily', '2026-12-01', '2026-12-31', '2027-01-01'],
            'a weekday after a Friday' => ['weekdays', '2027-01-01', '2027-01-01', '2027-01-04'],
            'a Saturday, for six days' => ['six_days', '2027-01-01', '2027-01-01', '2027-01-02'],
            'never a Sunday, for six days' => ['six_days', '2027-01-01', '2027-01-02', '2027-01-04'],
            'a week, over a year end' => ['weekly', '2026-12-28', '2026-12-28', '2027-01-04'],
            'a week, late by days' => ['weekly', '2027-01-04', '2027-01-13', '2027-01-18'],
            'missed weeks count once' => ['weekly', '2027-01-04', '2027-03-01', '2027-03-08'],
            'the 31st in a short month' => ['monthly', '2027-01-31', '2027-01-31', '2027-02-28'],
            'the 31st stays the 31st' => ['monthly', '2027-01-31', '2027-02-28', '2027-03-31'],
            'a leap day' => ['yearly', '2028-02-29', '2028-02-29', '2029-02-28'],
            'back to the leap day' => ['yearly', '2028-02-29', '2031-03-01', '2032-02-29'],
            'two months, over a year end' => ['two_monthly', '2026-11-30', '2026-12-15', '2027-01-30'],
            'three months, missed ones once' => ['quarterly', '2026-03-31', '2027-01-02', '2027-03-31'],
            'still to come' => ['monthly', '2027-05-05', '2027-01-01', '2027-05-05'],
        ];
    }

    #[DataProvider('dates')]
    public function test_the_next_date(string $rhythm, string $from, string $after, string $next): void
    {
        $this->assertSame($next, Rhythm::next($rhythm, CarbonImmutable::parse($from), CarbonImmutable::parse($after))->toDateString());
    }

    public function test_a_weekend_day_moves_to_monday_only_for_weekdays(): void
    {
        $saturday = CarbonImmutable::parse('2027-01-02');
        $this->assertSame('2027-01-04', Rhythm::first('weekdays', $saturday)->toDateString());
        $this->assertSame('2027-01-02', Rhythm::first('weekly', $saturday)->toDateString());
    }

    public function test_the_day_and_the_week_are_south_african(): void
    {
        // Sunday 23:30 in Johannesburg, then half past midnight on Monday there while it is still Sunday in UTC.
        $this->travelTo(CarbonImmutable::parse('2027-01-03 21:30', 'UTC'));
        $this->assertSame(['2027-01-03', '2026-12-28'], [Rhythm::today()->toDateString(), Rhythm::monday()->toDateString()]);
        $this->travelTo(CarbonImmutable::parse('2027-01-03 22:30', 'UTC'));
        $this->assertSame(['2027-01-04', '2027-01-04'], [Rhythm::today()->toDateString(), Rhythm::monday()->toDateString()]);
    }
}
