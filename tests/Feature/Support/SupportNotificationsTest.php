<?php

namespace Tests\Feature\Support;

use App\Mail\Support\Assigned;
use App\Mail\Support\StaffReplied;
use App\Mail\Support\StatusChanged;
use App\Models\SupportEnquiry;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The support desk tells people in two ways, email and the bell with its pop-ups, and each message carries the reference and never the words. */
class SupportNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['support.general_to' => 'desk@example.org', 'support.limits.min_fill_seconds' => 0]);

        $this->me = User::factory()->withPersonalTeam()->create(['email' => 'me@example.org', 'email_verified_at' => now()]);
        $this->staff = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->staff->forceFill(['is_platform_admin' => true, 'two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
    }

    private function send(?User $as = null): SupportEnquiry
    {
        $this->actingAs($as ?? $this->me)->post('/contact-send', [
            'name' => 'Me', 'email' => 'me@example.org', 'department' => 'technical', 'subject' => 'Blank page', 'message' => 'SECRET-WORDS the invoice page is blank when I save.',
            'submission_token' => (string) Str::uuid(), 'started' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ]);

        return SupportEnquiry::latest('id')->firstOrFail();
    }

    private function notices(User $user, string $kind)
    {
        return UserNotice::where('user_id', $user->id)->where('kind', $kind)->get();
    }

    public function test_a_new_enquiry_tells_the_person_and_staff_in_the_app(): void
    {
        $enquiry = $this->send();

        $this->assertCount(1, $this->notices($this->me, UserNotice::SUPPORT_RECEIVED));
        $this->assertCount(1, $this->notices($this->staff, UserNotice::SUPPORT_NEW));

        $mine = app(InAppNotices::class)->describe($this->notices($this->me, UserNotice::SUPPORT_RECEIVED)->first());
        $this->assertStringContainsString($enquiry->reference, $mine['text']);
        $this->assertStringNotContainsString('SECRET-WORDS', $mine['text']);
        $this->assertSame(route('support.show', $enquiry), $mine['url']);

        $theirs = app(InAppNotices::class)->describe($this->notices($this->staff, UserNotice::SUPPORT_NEW)->first());
        $this->assertSame(route('admin.support.show', $enquiry), $theirs['url']);
        $this->assertStringNotContainsString('SECRET-WORDS', $theirs['text']);
    }

    public function test_the_thank_you_page_pops_up_for_a_signed_in_person_and_the_bell_lists_it(): void
    {
        $this->actingAs($this->me);
        $location = $this->send()->reference;

        $page = $this->actingAs($this->me)->post('/contact-send', [
            'name' => 'Me', 'email' => 'me@example.org', 'department' => 'billing', 'message' => 'A second and different message about a charge.',
            'submission_token' => (string) Str::uuid(), 'started' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ]);
        $second = SupportEnquiry::latest('id')->first();
        $this->actingAs($this->me)->get($page->headers->get('Location'))->assertOk()->assertSee('ix-toasts', false)->assertSee('Your message was sent. Your reference is '.$second->reference);

        $this->actingAs($this->me)->get('/notifications')->assertOk()->assertSee('We received your enquiry '.$location);
        $this->actingAs($this->staff)->get('/notifications')->assertOk()->assertDontSee('We received your enquiry');
    }

    public function test_a_staff_reply_reaches_the_person_by_email_and_in_the_app(): void
    {
        $enquiry = $this->send();
        $this->actingAs($this->staff)->post('/admin/support/'.$enquiry->reference.'/reply', ['body' => 'We fixed the page. Please try again.'])->assertRedirect();

        Mail::assertSent(StaffReplied::class, fn ($m) => $m->hasTo('me@example.org'));
        $notice = $this->notices($this->me, UserNotice::SUPPORT_REPLY)->sole();
        $this->assertSame('InfoDot replied to your enquiry '.$enquiry->reference.'.', app(InAppNotices::class)->describe($notice)['text']);
        $this->assertCount(0, $this->notices($this->staff, UserNotice::SUPPORT_REPLY), 'nobody is told of their own act');
    }

    public function test_the_persons_reply_tells_the_assignee_or_every_administrator(): void
    {
        $enquiry = $this->send();
        $other = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $other->forceFill(['is_platform_admin' => true, 'two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($this->me)->post('/support/'.$enquiry->reference.'/reply', ['body' => 'It is still blank for me.'])->assertRedirect();
        $this->assertCount(1, $this->notices($this->staff, UserNotice::SUPPORT_PERSON_REPLIED));
        $this->assertCount(1, $this->notices($other, UserNotice::SUPPORT_PERSON_REPLIED));

        $this->actingAs($this->staff)->post('/admin/support/'.$enquiry->reference.'/assign', ['assignee' => $other->id]);
        $this->actingAs($this->me)->post('/support/'.$enquiry->reference.'/reply', ['body' => 'Any news? It is still blank.'])->assertRedirect();
        $this->assertCount(2, $this->notices($other, UserNotice::SUPPORT_PERSON_REPLIED));
        $this->assertCount(1, $this->notices($this->staff, UserNotice::SUPPORT_PERSON_REPLIED), 'only the assignee hears once it is assigned');
    }

    public function test_assigning_tells_the_assignee_and_resolving_tells_the_person_in_both_ways(): void
    {
        $enquiry = $this->send();
        $other = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $other->forceFill(['is_platform_admin' => true, 'two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($this->staff)->post('/admin/support/'.$enquiry->reference.'/assign', ['assignee' => $other->id]);
        $this->assertCount(1, $this->notices($other, UserNotice::SUPPORT_ASSIGNED));
        Mail::assertSent(Assigned::class, fn ($m) => $m->hasTo($other->email));

        $this->actingAs($this->staff)->post('/admin/support/'.$enquiry->reference.'/assign', ['assignee' => $this->staff->id]);
        $this->assertCount(0, $this->notices($this->staff, UserNotice::SUPPORT_ASSIGNED), 'assigning to yourself is not news');
        Mail::assertSent(Assigned::class, 1);

        $this->actingAs($this->staff)->post('/admin/support/'.$enquiry->reference.'/status', ['status' => 'in_progress']);
        Mail::assertNotSent(StatusChanged::class);
        $this->assertCount(1, $this->notices($this->me, UserNotice::SUPPORT_STATUS));

        $this->actingAs($this->staff)->post('/admin/support/'.$enquiry->reference.'/status', ['status' => 'resolved']);
        Mail::assertSent(StatusChanged::class, fn ($m) => $m->hasTo('me@example.org') && str_contains($m->render(), $enquiry->reference));
        $this->assertCount(2, $this->notices($this->me, UserNotice::SUPPORT_STATUS));
        $this->assertStringContainsString('resolved', app(InAppNotices::class)->describe($this->notices($this->me, UserNotice::SUPPORT_STATUS)->last())['text']);
    }

    public function test_a_staff_notice_is_not_readable_by_someone_who_is_no_longer_staff(): void
    {
        $enquiry = $this->send();
        $notice = $this->notices($this->staff, UserNotice::SUPPORT_NEW)->sole();

        $this->staff->forceFill(['is_platform_admin' => false])->save();

        $described = app(InAppNotices::class)->describe($notice->fresh());
        $this->assertTrue($described['gone'] ?? false);
        $this->assertStringNotContainsString($enquiry->reference, $described['text']);
    }

    public function test_the_notification_settings_page_offers_the_support_category(): void
    {
        $this->actingAs($this->me)->get('/notifications/settings')->assertOk()->assertSee('Support')->assertSee('Your enquiries to InfoDot');
    }

    /** Refactoring Phase 2f: the staff notices that no test read, and a notice whose enquiry is gone. */
    public function test_each_staff_support_notice_names_only_the_reference(): void
    {
        $enquiry = $this->send();
        $notices = app(InAppNotices::class);
        $say = fn (string $kind, int $id) => $notices->describe(UserNotice::create(['user_id' => $this->staff->id, 'kind' => $kind, 'subject_type' => 'support', 'subject_id' => $id, 'ref' => 'sp:'.$kind.':'.$id, 'created_at' => now()]));

        $this->assertSame(['text' => "The person replied on enquiry {$enquiry->reference}.", 'url' => route('admin.support.show', $enquiry)], $say(UserNotice::SUPPORT_PERSON_REPLIED, $enquiry->id));
        $this->assertSame(['text' => "Enquiry {$enquiry->reference} was assigned to you.", 'url' => route('admin.support.show', $enquiry)], $say(UserNotice::SUPPORT_ASSIGNED, $enquiry->id));
        $this->assertSame(['text' => 'A support enquiry that is no longer available.', 'url' => null, 'gone' => true], $say(UserNotice::SUPPORT_ASSIGNED, $enquiry->id + 999));
    }
}
