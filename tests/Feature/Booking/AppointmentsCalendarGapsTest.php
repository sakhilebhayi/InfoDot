<?php

namespace Tests\Feature\Booking;

use App\Models\BookingClosure;

/**
 * Characterisation of BusinessAppointmentsController::calendar() behaviour the main calendar test leaves open: the month view's far edges, a block
 * that crosses local midnight, the closed-appointments toggle with a provider filter, and the days each view covers. "Today" is Friday 20 November
 * 2026 in Johannesburg (UTC+2), so the calendar runs from 20 November 2024 to 20 November 2028.
 */
class AppointmentsCalendarGapsTest extends AppointmentsTestCase
{
    private function calendarPage(string $query)
    {
        return $this->actingAs($this->owner)->get($this->url('/calendar?'.$query));
    }

    private function calendarRoute(array $query): string
    {
        return route('business.appointments.calendar', ['team' => $this->team] + $query);
    }

    public function test_the_month_view_stops_offering_next_in_the_last_month_of_the_range(): void
    {
        // October 2028: next is November 2028, the month that holds the last day of the range.
        $this->calendarPage('view=month&date=2028-10-15')->assertOk()->assertSee('October 2028')
            ->assertSee('href="'.e($this->calendarRoute(['view' => 'month', 'date' => '2028-11-01'])).'" rel="next"', false);

        // November 2028: December would start after the range ends, so there is no next link.
        $this->calendarPage('view=month&date=2028-11-15')->assertOk()->assertSee('November 2028')
            ->assertDontSee('rel="next"', false)->assertSee('rel="prev"', false);

        // A date past the end is clamped to 20 November 2028: the same month, still no next.
        $this->calendarPage('view=month&date=2028-12-15')->assertOk()->assertSee('November 2028')->assertDontSee('rel="next"', false);
    }

    public function test_the_month_view_stops_offering_previous_in_the_first_month_of_the_range(): void
    {
        // December 2024: previous is November 2024, the month that holds the first day of the range.
        $this->calendarPage('view=month&date=2024-12-10')->assertOk()->assertSee('December 2024')
            ->assertSee('href="'.e($this->calendarRoute(['view' => 'month', 'date' => '2024-11-01'])).'" rel="prev"', false);

        // November 2024 (a day after the first day of the range): October would be before it, so there is no previous link.
        $this->calendarPage('view=month&date=2024-11-25')->assertOk()->assertSee('November 2024')
            ->assertDontSee('rel="prev"', false)->assertSee('rel="next"', false);

        // A date before the start is clamped to 20 November 2024: the same month, still no previous.
        $this->calendarPage('view=month&date=2024-10-01')->assertOk()->assertSee('November 2024')->assertDontSee('rel="prev"', false);
    }

    public function test_a_block_that_crosses_local_midnight_is_clipped_to_each_day(): void
    {
        // 20:00Z on 24 November to 00:00Z on 25 November is 22:00 to 02:00 in Johannesburg.
        BookingClosure::forceCreate(['team_id' => $this->team->id, 'booking_provider_id' => $this->a->id, 'kind' => 'block', 'starts_at' => '2026-11-24 20:00:00', 'ends_at' => '2026-11-25 00:00:00', 'reason' => 'Late shift']);

        $this->calendarPage('view=day&date=2026-11-24')->assertOk()
            ->assertSee('Blocked 22:00 to 00:00 (Thandi): Late shift')->assertDontSee('Blocked 00:00 to 02:00');
        $this->calendarPage('view=day&date=2026-11-25')->assertOk()
            ->assertSee('Blocked 00:00 to 02:00 (Thandi): Late shift')->assertDontSee('Blocked 22:00 to 00:00');
        $this->calendarPage('view=day&date=2026-11-23')->assertOk()->assertDontSee('Late shift');
        $this->calendarPage('view=day&date=2026-11-26')->assertOk()->assertDontSee('Late shift');

        // The week shows the same block twice, once per day, in day order.
        $week = $this->calendarPage('view=week&date=2026-11-24')->assertOk()->assertSeeInOrder(['Blocked 22:00 to 00:00', 'Blocked 00:00 to 02:00']);
        $this->assertSame(2, substr_count($week->getContent(), 'Late shift'));
    }

    public function test_a_block_covering_a_whole_middle_day_reads_midnight_to_midnight(): void
    {
        // 22 November 20:00 local to 24 November 08:00 local: the middle day is covered end to end.
        BookingClosure::forceCreate(['team_id' => $this->team->id, 'booking_provider_id' => null, 'kind' => 'block', 'starts_at' => '2026-11-22 18:00:00', 'ends_at' => '2026-11-24 06:00:00', 'reason' => 'Move']);

        $this->calendarPage('view=day&date=2026-11-22')->assertSee('Blocked 20:00 to 00:00 (whole business): Move');
        $this->calendarPage('view=day&date=2026-11-23')->assertSee('Blocked 00:00 to 00:00 (whole business): Move');
        $this->calendarPage('view=day&date=2026-11-24')->assertSee('Blocked 00:00 to 08:00 (whole business): Move');
    }

    public function test_the_closed_toggle_keeps_the_provider_and_adds_or_drops_closed(): void
    {
        $provider = (string) $this->a->id;

        $showUrl = $this->calendarRoute(['view' => 'day', 'date' => '2026-11-23', 'provider' => $provider, 'closed' => '1']);
        $this->assertSame('http://localhost'.$this->url('/calendar').'?view=day&date=2026-11-23&provider='.$provider.'&closed=1', $showUrl);
        $this->calendarPage('view=day&date=2026-11-23&provider='.$provider)->assertOk()
            ->assertSee('href="'.e($showUrl).'">Show closed appointments too</a>', false);

        $hideUrl = $this->calendarRoute(['view' => 'day', 'date' => '2026-11-23', 'provider' => $provider]);
        $this->assertSame('http://localhost'.$this->url('/calendar').'?view=day&date=2026-11-23&provider='.$provider, $hideUrl);
        $open = $this->calendarPage('view=day&date=2026-11-23&provider='.$provider.'&closed=1')->assertOk()
            ->assertSee('href="'.e($hideUrl).'">Hide closed appointments</a>', false);

        // While closed ones are shown, the other links carry closed=1 on (previous, next, today), after the provider.
        $open->assertSee('href="'.e($this->calendarRoute(['view' => 'day', 'date' => '2026-11-22', 'provider' => $provider, 'closed' => '1'])).'" rel="prev"', false)
            ->assertSee('href="'.e($this->calendarRoute(['view' => 'day', 'date' => '2026-11-24', 'provider' => $provider, 'closed' => '1'])).'" rel="next"', false)
            ->assertSee('href="'.e($this->calendarRoute(['view' => 'day', 'date' => '2026-11-20', 'provider' => $provider, 'closed' => '1'])).'">Today</a>', false);
    }

    public function test_the_closed_toggle_without_a_provider_and_with_an_unknown_provider(): void
    {
        $this->calendarPage('view=week&date=2026-11-23')
            ->assertSee('href="'.e($this->calendarRoute(['view' => 'week', 'date' => '2026-11-23', 'closed' => '1'])).'">Show closed appointments too</a>', false);

        // A provider id that is not one of this business's is dropped, not carried on.
        $this->calendarPage('view=week&date=2026-11-23&provider=999999')
            ->assertSee('href="'.e($this->calendarRoute(['view' => 'week', 'date' => '2026-11-23', 'closed' => '1'])).'">Show closed appointments too</a>', false)
            ->assertDontSee('provider=999999', false);
    }

    public function test_the_day_view_covers_only_the_given_day(): void
    {
        $days = $this->calendarPage('view=day&date=2026-11-30')->assertOk()->assertSee('Monday 30 November 2026')->viewData('days');

        $this->assertSame(['2026-11-30'], array_keys($days));
    }

    public function test_the_week_view_covers_monday_to_sunday_across_a_month_boundary(): void
    {
        // Wednesday 2 December 2026: the week runs Monday 30 November to Sunday 6 December.
        $response = $this->calendarPage('view=week&date=2026-12-02')->assertOk()->assertSee('30 Nov to 6 Dec 2026');
        $days = $response->viewData('days');

        $this->assertSame(['2026-11-30', '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06'], array_keys($days));
        $this->assertSame(0, $response->viewData('leading'));
        $response->assertSee('id="d-2026-11-30"', false)->assertSee('id="d-2026-12-06"', false)
            ->assertDontSee('id="d-2026-11-29"', false)->assertDontSee('id="d-2026-12-07"', false);

        // A Sunday belongs to the week that started the Monday before.
        $this->assertSame('2026-11-23', array_key_first($this->calendarPage('view=week&date=2026-11-29')->viewData('days')));
    }

    public function test_the_month_view_covers_the_first_to_the_last_day_with_leading_blanks_to_monday(): void
    {
        // November 2026 starts on a Sunday: six blank cells before it, 30 days, then six to fill the last row.
        $response = $this->calendarPage('view=month&date=2026-11-10')->assertOk()->assertSee('November 2026');
        $days = $response->viewData('days');

        $this->assertCount(30, $days);
        $this->assertSame('2026-11-01', array_key_first($days));
        $this->assertSame('2026-11-30', array_key_last($days));
        $this->assertSame(6, $response->viewData('leading'));
        $this->assertSame(12, substr_count($response->getContent(), '<td></td>'));
        $response->assertDontSee('view=day&amp;date=2026-10-31', false)->assertDontSee('view=day&amp;date=2026-12-01', false);

        // February 2027 (28 days, starting on a Monday) has no leading blanks.
        $feb = $this->calendarPage('view=month&date=2027-02-14');
        $this->assertSame(['2027-02-01', '2027-02-28', 28, 0], [array_key_first($feb->viewData('days')), array_key_last($feb->viewData('days')), count($feb->viewData('days')), $feb->viewData('leading')]);
    }
}
