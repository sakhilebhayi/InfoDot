<?php

namespace Tests\Feature\Workspace;

use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Workspace\Yard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Between midnight and two in the morning it is already the next day in South Africa, while universal time is still on the day before. */
class OfficeDayAroundMidnightTest extends TestCase
{
    use RefreshDatabase;

    private const JUST_AFTER_MIDNIGHT = '2026-12-28 22:49:00'; // Tuesday 29 December, 00:49, in South Africa

    public function test_the_week_marks_the_same_day_as_the_greeting(): void
    {
        $this->travelTo(self::JUST_AFTER_MIDNIGHT);
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->update(['state' => 'available']);
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($owner)->get(route('dashboard', ['view' => 'office']))->assertOk()
            ->assertSee('Tuesday 29 December')->assertSee('Today, Tue 29')->assertDontSee('Today, Mon 28');
    }

    public function test_the_week_turns_over_at_midnight_on_sunday(): void
    {
        $this->travelTo('2027-01-03 21:59:00');
        $this->assertSame('2026-12-28', app(Yard::class)->week([])['from']->toDateString());
        $this->travelTo('2027-01-03 22:01:00');
        $week = app(Yard::class)->week([['due' => Carbon::parse('2027-01-03')], ['due' => Carbon::parse('2027-01-04')]]);

        $this->assertSame('2027-01-04', $week['from']->toDateString());
        $this->assertSame(1, $week['before']);
        $this->assertSame([true, 1, false], [$week['days'][0]['today'], $week['days'][0]['due'], $week['days'][0]['past']]);
    }

    public function test_what_was_due_yesterday_is_overdue_and_what_is_due_today_says_so(): void
    {
        $this->travelTo(self::JUST_AFTER_MIDNIGHT);

        $this->assertTrue((new ProcessRunStep)->forceFill(['due_on' => '2026-12-28'])->isOverdue());
        $this->assertFalse((new ProcessRunStep)->forceFill(['due_on' => '2026-12-29'])->isOverdue());

        $said = fn (string $day, bool $overdue): string => trim(strip_tags(Blade::render("@include('office._when')", ['item' => ['due' => Carbon::parse($day), 'what' => 'A task', 'overdue' => $overdue]])));
        $this->assertSame('Due today', $said('2026-12-29', false));
        $this->assertSame('Overdue since 28 Dec', $said('2026-12-28', true));
    }
}
