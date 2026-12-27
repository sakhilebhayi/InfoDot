<?php

namespace Tests\Feature\Booking;

use App\Models\AppointmentType;
use App\Models\Booking;
use App\Models\BookingSetting;
use App\Models\Team;
use App\Models\User;
use App\Models\WorkingHour;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\Bookings;
use App\Services\Booking\BookingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Refactoring Phase 4e: the exact words and order of the opening-hours check, and the cap on requests waiting for an
 * answer (including the share kept back from new accounts), pinned before both are moved into methods of their own.
 */
class BookingServicesPinTest extends TestCase
{
    use BuildsBookingBusinesses;
    use RefreshDatabase;

    private Team $team;

    private AppointmentType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 08:00:00', 'UTC'));
        Mail::fake();
        [$this->team] = $this->business('available');
        BookingSetting::forceCreate(['team_id' => $this->team->id, 'enabled' => true, 'calendar_published' => true, 'approval_mode' => 'approval', 'timezone' => 'Africa/Johannesburg', 'min_notice_minutes' => 0, 'horizon_days' => 365, 'cancel_cutoff_hours' => 24]);
        WorkingHour::forceCreate(['team_id' => $this->team->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '17:00']);
        $this->type = $this->type($this->team, ['name' => 'Initial consultation']);
    }

    /** @return list<string> */
    private function hoursErrors(mixed $week): array
    {
        try {
            app(BookingSchedule::class)->parseWeek($week);
        } catch (ValidationException $e) {
            return $e->errors()['hours'];
        }

        return [];
    }

    public function test_each_day_is_checked_on_its_own_and_every_mistake_is_named(): void
    {
        $days = WorkingHour::DAYS;
        $errors = $this->hoursErrors([
            1 => [['from' => '08:00', 'to' => '']],
            2 => [['from' => '12:00', 'to' => '08:00']],
            3 => [['from' => '08:00', 'to' => '12:00'], ['from' => '11:00', 'to' => '15:00']],
            4 => array_map(fn ($i) => ['from' => sprintf('%02d:00', $i * 3), 'to' => sprintf('%02d:30', $i * 3)], range(0, 6)),
            5 => [['from' => '09:00', 'to' => '10:00']],
        ]);

        $this->assertSame([
            "{$days[1]}: give both a start and an end time, like 08:30.",
            "{$days[2]}: 12:00 to 08:00 ends before it starts. A stretch must end the same day, after it starts.",
            "{$days[3]}: 08:00 to 12:00 overlaps 11:00 to 15:00.",
            "{$days[4]}: at most 6 stretches a day.",
        ], $errors);
    }

    public function test_a_bad_row_is_named_and_the_good_rows_of_that_day_are_still_checked(): void
    {
        $days = WorkingHour::DAYS;
        $errors = $this->hoursErrors([1 => [['from' => 'x', 'to' => '10:00'], ['from' => '12:00', 'to' => '08:00'], ['from' => '13:00', 'to' => '14:00']]]);

        $this->assertSame([
            "{$days[1]}: give both a start and an end time, like 08:30.",
            "{$days[1]}: 12:00 to 08:00 ends before it starts. A stretch must end the same day, after it starts.",
        ], $errors);
    }

    public function test_good_hours_come_back_in_day_order_and_sorted_within_the_day_and_blank_rows_are_skipped(): void
    {
        $rows = app(BookingSchedule::class)->parseWeek([
            3 => [['from' => ' 14:00 ', 'to' => '17:00'], ['from' => '', 'to' => ''], ['from' => '08:00', 'to' => '12:00']],
            1 => [['from' => '09:00', 'to' => '10:00'], 'not a row'],
            'junk' => [['from' => '01:00', 'to' => '02:00']],
        ]);

        $this->assertSame([
            ['weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '10:00'],
            ['weekday' => 3, 'starts_at' => '08:00', 'ends_at' => '12:00'],
            ['weekday' => 3, 'starts_at' => '14:00', 'ends_at' => '17:00'],
        ], $rows);
        $this->assertSame([], app(BookingSchedule::class)->parseWeek('not an array'));
    }

    private function request(User $who, string $start): Booking
    {
        return app(Bookings::class)->book($who, $this->team, $this->type, CarbonImmutable::parse($start, 'UTC'), null, ['name' => 'Pinned Customer', 'email' => 'pinned@example.test']);
    }

    private function customer(string $email, ?CarbonImmutable $joined = null): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'email' => $email]);
        if ($joined !== null) {
            $user->forceFill(['created_at' => $joined])->save();
        }

        return $user->fresh();
    }

    public function test_new_accounts_may_hold_only_their_share_of_the_waiting_places(): void
    {
        config(['booking.limits.pending_per_business' => 4, 'booking.limits.pending_new_account_share' => 0.5, 'booking.limits.new_account_hours' => 24, 'booking.limits.new_per_day' => 50, 'booking.limits.new_per_business_day' => 50, 'booking.limits.active_per_business' => 50]);

        $this->request($this->customer('new1@example.test'), '2026-11-30 07:00:00');
        $this->request($this->customer('new2@example.test'), '2026-11-30 09:00:00');

        $refused = null;
        try {
            $this->request($this->customer('new3@example.test'), '2026-11-30 11:00:00');
        } catch (BookingRefused $refused) {
        }
        $this->assertSame(BookingRefused::LIMIT, $refused?->reason);
        $this->assertSame($this->team->name.' has a lot of requests waiting for an answer right now. Please try again a little later.', $refused?->getMessage());

        // An account older than a day still gets one of the remaining places.
        $old = $this->request($this->customer('old@example.test', now()->subDays(3)->toImmutable()), '2026-11-30 11:00:00');
        $this->assertSame(Booking::PENDING, $old->status);
        $this->assertSame(3, Booking::where('status', Booking::PENDING)->count());
    }
}
