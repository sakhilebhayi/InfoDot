<?php

namespace Tests\Feature\Workspace;

use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\Team;
use App\Models\User;
use App\Services\Workspace\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Booking\AppointmentsTestCase;

/**
 * Business workspace, W1: the home as the company's workspace behind the `workspace` switch. Today's work, customers waiting and processes
 * come from InfoDot's own records, cut to what each person may open, and only ever for the company in view.
 */
class WorkspaceHomeTest extends AppointmentsTestCase
{
    private function open(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->update(['state' => 'available']);
    }

    private function enquiry(Team $team, array $attrs = []): Enquiry
    {
        return Enquiry::forceCreate($attrs + [
            'uuid' => (string) Str::uuid(), 'team_id' => $team->id, 'subject' => 'Quote for 40 pallets', 'category' => 'general', 'status' => Enquiry::NEW,
            'last_customer_message_at' => now()->subHours(3),
        ]);
    }

    private function home(User $user): TestResponse
    {
        $user->forceFill(['current_team_id' => $this->team->id])->save();

        return $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_the_switch_is_registered_off_and_the_earlier_home_stays_until_it_is_on(): void
    {
        $this->assertSame('development', DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->value('state'));
        $this->home($this->owner)->assertDontSee('data-workspace', false);

        $this->open();
        $this->home($this->owner)->assertSee('data-workspace', false)->assertSee("Today's work", false)->assertSee('Customers waiting')->assertDontSee('Getting started');
    }

    public function test_the_owner_sees_every_appointment_and_customer_and_a_member_only_their_own(): void
    {
        $this->open();
        $this->mk(now()->addHours(3)->toDateTimeString(), Booking::PENDING, $this->a, ['customer_name' => 'Lerato for Thandi']);
        $this->mk(now()->addHours(5)->toDateTimeString(), Booking::CONFIRMED, $this->b, ['customer_name' => 'Musa for Sipho']);
        $this->mk(now()->addDays(4)->toDateTimeString(), Booking::CONFIRMED, $this->a, ['customer_name' => 'Next week']);
        $this->enquiry($this->team, ['subject' => 'Given to Thandi', 'assigned_to' => $this->thandi->id]);
        $this->enquiry($this->team, ['subject' => 'Nobody yet']);
        $this->enquiry($this->team, ['subject' => 'Already answered', 'last_business_message_at' => now()->subHour()]);

        $this->home($this->owner)
            ->assertSee('Appointment with Lerato for Thandi')->assertSee('waiting for you to confirm')
            ->assertSee('Appointment with Musa for Sipho')->assertDontSee('Next week')
            ->assertSee('Given to Thandi')->assertSee('Nobody yet')->assertDontSee('Already answered')
            ->assertSee('data-workspace-people', false);

        $this->home($this->thandi)
            ->assertSee('Appointment with Lerato for Thandi')->assertDontSee('Musa for Sipho')
            ->assertSee('Given to Thandi')->assertDontSee('Nobody yet')
            ->assertDontSee('data-workspace-people', false);
    }

    public function test_follow_ups_due_show_as_todays_work_and_late_ones_are_marked(): void
    {
        $this->open();
        $this->enquiry($this->team, ['subject' => 'Due today', 'follow_up_on' => today(), 'last_customer_message_at' => null]);
        $this->enquiry($this->team, ['subject' => 'Late one', 'follow_up_on' => today()->subDays(2), 'last_customer_message_at' => null]);
        $this->enquiry($this->team, ['subject' => 'Later on', 'follow_up_on' => today()->addDays(3), 'last_customer_message_at' => null]);

        $this->home($this->owner)->assertSee('Follow up: Due today')->assertSee('Follow up: Late one')->assertSee('is-urgent', false)->assertDontSee('Later on');
    }

    public function test_another_companys_work_never_shows(): void
    {
        $this->open();
        $other = Team::factory()->create(['personal_team' => false]);
        $this->enquiry($other, ['subject' => 'Not your customer']);

        $this->home($this->owner)->assertDontSee('Not your customer')->assertSee('No customer is waiting for a reply.');
    }

    public function test_an_empty_company_gets_honest_empty_states(): void
    {
        $this->open();

        $this->home($this->owner)
            ->assertSee('Nothing is due today or tomorrow.')
            ->assertSee('No process is running.')
            ->assertSee('No customer is waiting for a reply.');
    }

    public function test_the_front_desk_counts_this_weeks_bookings_each_person_may_see(): void
    {
        $this->open();
        $this->mk(now()->addHours(3)->toDateTimeString(), Booking::PENDING, $this->a, ['customer_name' => 'Lerato for Thandi']);
        $this->mk(now()->addHours(5)->toDateTimeString(), Booking::CONFIRMED, $this->b, ['customer_name' => 'Musa for Sipho']);
        $this->mk(now()->subDays(2)->toDateTimeString(), Booking::CONFIRMED, $this->b, ['customer_name' => 'Earlier this week']);
        $this->mk(now()->addDays(4)->toDateTimeString(), Booking::CONFIRMED, $this->a, ['customer_name' => 'Next week']);

        $owner = app(Workspace::class)->bookedThisWeek($this->team, $this->owner);
        $this->assertSame(3, $owner['count']);
        $this->assertSame('Appointment with Lerato for Thandi', $owner['next']['title']);
        $this->assertSame(1, app(Workspace::class)->bookedThisWeek($this->team, $this->thandi)['count']);

        $this->home($this->owner)->assertSee('Booked this week')->assertSee('Next booking:', false);
    }
}
