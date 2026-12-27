<?php

namespace Tests\Feature\Workspace;

use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\BookingProvider;
use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\Enquiry;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Booking\AppointmentsTestCase;

/**
 * Business workspace, W3: notices carry the company and a priority; the company's activity folds several updates to one thing into one
 * line, and shows each person only what they may open.
 */
class CompanyActivityTest extends AppointmentsTestCase
{
    private function open(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->update(['state' => 'available']);
    }

    private function booking(?BookingProvider $provider, string $name): Booking
    {
        $b = $this->mk(now()->addDays(2)->toDateTimeString(), Booking::PENDING, $provider, ['customer_name' => $name]);
        BookingEvent::create(['team_id' => $this->team->id, 'booking_id' => $b->id, 'type' => 'booking_created', 'details' => []]);

        return $b;
    }

    public function test_a_notice_keeps_the_company_only_for_its_members_and_gets_a_priority(): void
    {
        $enquiry = Enquiry::forceCreate(['uuid' => (string) Str::uuid(), 'team_id' => $this->team->id, 'subject' => 'Quote', 'category' => 'general', 'status' => Enquiry::NEW]);
        $outsider = User::factory()->create();
        $notices = app(InAppNotices::class);

        $notices->record(UserNotice::ENQUIRY_RECEIVED, $this->owner, 'enquiry', $enquiry->id, 'e:1');
        $notices->record(UserNotice::ENQUIRY_REPLY, $outsider, 'enquiry', $enquiry->id, 'e:2');

        $mine = UserNotice::where('user_id', $this->owner->id)->first();
        $theirs = UserNotice::where('user_id', $outsider->id)->first();
        $this->assertSame($this->team->id, $mine->team_id);
        $this->assertSame('high', $mine->priority);
        $this->assertNull($theirs->team_id);
        $this->assertSame('information', UserNotice::priorityOf(UserNotice::ANSWER_RECEIVED));
        $this->assertSame('critical', UserNotice::priorityOf(UserNotice::IDENTITY_ALERT));
    }

    public function test_updates_to_one_appointment_fold_into_one_line(): void
    {
        $this->open();
        $b = $this->booking($this->a, 'Lerato Mokoena');
        BookingEvent::create(['team_id' => $this->team->id, 'booking_id' => $b->id, 'type' => 'booking_accepted', 'details' => [], 'actor_id' => $this->owner->id]);

        $page = $this->actingAs($this->owner)->get(route('business.activity', $this->team))->assertOk();
        $page->assertSeeText('Appointment confirmed, by '.$this->owner->name)->assertSeeText('and 1 earlier update');
        $this->assertSame(1, substr_count((string) $page->getContent(), 'data-activity-key="booking:'.$b->id.'"'));
    }

    public function test_a_member_sees_only_their_own_appointments_and_processes_they_may_see(): void
    {
        $this->open();
        $this->booking($this->a, 'For Thandi');
        $this->booking($this->b, 'For Sipho');
        $draft = BusinessProcess::forceCreate(['uuid' => (string) Str::uuid(), 'team_id' => $this->team->id, 'name' => 'Secret draft', 'status' => BusinessProcess::DRAFT, 'created_by' => $this->owner->id]);
        $live = BusinessProcess::forceCreate(['uuid' => (string) Str::uuid(), 'team_id' => $this->team->id, 'name' => 'Paying suppliers', 'status' => BusinessProcess::APPROVED, 'created_by' => $this->owner->id]);
        foreach ([$draft, $live] as $p) {
            BusinessProcessEvent::forceCreate(['team_id' => $this->team->id, 'process_id' => $p->id, 'user_id' => $this->owner->id, 'action' => 'created', 'created_at' => now()]);
        }

        $this->actingAs($this->thandi)->get(route('business.activity', $this->team))->assertOk()
            ->assertSee('For Thandi')->assertDontSee('For Sipho')
            ->assertSee('Paying suppliers')->assertDontSee('Secret draft');

        $this->actingAs($this->owner)->get(route('business.activity', $this->team))->assertOk()
            ->assertSee('For Sipho')->assertSee('Secret draft');
    }

    public function test_priority_filter_outsiders_and_the_switch(): void
    {
        $this->booking($this->a, 'Lerato Mokoena');
        $this->actingAs($this->owner)->get(route('business.activity', $this->team))->assertNotFound();

        $this->open();
        $this->actingAs(User::factory()->create())->get(route('business.activity', $this->team))->assertNotFound();
        $this->actingAs($this->owner)->get(route('business.activity', [$this->team, 'priority' => 'information']))->assertOk()->assertDontSee('Lerato Mokoena');
        $this->actingAs($this->owner)->get(route('business.activity', [$this->team, 'priority' => 'high']))->assertOk()->assertSee('Lerato Mokoena');
    }

    public function test_the_home_page_shows_recent_activity_for_the_company_in_view_only(): void
    {
        $this->open();
        $this->booking($this->a, 'Lerato Mokoena');
        $other = Team::factory()->create(['personal_team' => false]);
        $p = BusinessProcess::forceCreate(['uuid' => (string) Str::uuid(), 'team_id' => $other->id, 'name' => 'Other company process', 'status' => BusinessProcess::APPROVED, 'created_by' => $this->owner->id]);
        BusinessProcessEvent::forceCreate(['team_id' => $other->id, 'process_id' => $p->id, 'user_id' => $this->owner->id, 'action' => 'created', 'created_at' => now()]);

        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('data-workspace-activity', false)->assertSee('Lerato Mokoena')->assertDontSee('Other company process');
    }
}
