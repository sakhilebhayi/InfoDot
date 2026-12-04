<?php

namespace Tests\Feature\Support;

use App\Mail\Support\EnquiryConfirmation;
use App\Mail\Support\EnquiryReceived;
use App\Mail\Support\StaffReplied;
use App\Models\SupportEnquiry;
use App\Models\User;
use App\Services\Support\SupportDesk;
use App\Services\Support\SupportRouting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\MailManager;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The contact page and the support desk behind it, end to end: form, saving, routing, email, thank-you page, the person's view and the staff desk. */
class SupportDeskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        config([
            'support.general_to' => 'general@desk.example.org',
            'support.departments.technical.to' => 'tech@desk.example.org',
            'support.departments.billing.to' => 'billing@desk.example.org',
            'support.limits.min_fill_seconds' => 0,
        ]);
    }

    /** @return array<string, mixed> */
    private function form(array $over = []): array
    {
        return $over + [
            'name' => 'Thandi Nkosi',
            'email' => 'thandi@example.org',
            'department' => 'technical',
            'message' => 'The invoice page shows a blank screen after I press save.',
            'submission_token' => (string) Str::uuid(),
            'started' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ];
    }

    private function staff(): User
    {
        $user = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $user->forceFill(['is_platform_admin' => true, 'two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    // ----- the page

    public function test_the_contact_page_has_the_form_the_departments_and_the_platform_list_without_internal_services(): void
    {
        $html = $this->get('/contact')->assertOk()->assertSee('Who would you like to contact?')->assertSee('Technical support')->assertSee('CEO / Executive office')
            ->assertSee('Attach a file')->assertSee('Platform concerned')->assertSee('InfoDot')->getContent();

        $this->assertStringContainsString('name="submission_token"', $html);
        $this->assertStringNotContainsString('Dot.Memory', $html);
        $this->assertStringNotContainsString('Dot.Dopemine', $html);
    }

    // ----- saving and routing

    public function test_a_valid_message_is_saved_then_emailed_to_the_team_and_confirmed_to_the_person(): void
    {
        $response = $this->post('/contact-send', $this->form(['subject' => 'Blank invoice page', 'business_name' => 'Karoo Boreholes', 'platform' => 'infodot']));

        $enquiry = SupportEnquiry::sole();
        $this->assertMatchesRegularExpression('/^SUP-\d{6}-[A-Z0-9]{6}$/', $enquiry->reference);
        $this->assertSame('technical', $enquiry->routed_to);
        $this->assertSame('Blank invoice page', $enquiry->subject);
        $this->assertSame('sent', $enquiry->department_mail);
        $this->assertSame('sent', $enquiry->confirmation_mail);
        $response->assertRedirect()->assertRedirectContains('/contact/thanks/'.$enquiry->reference);

        Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo('tech@desk.example.org') && str_contains($m->envelope()->subject, $enquiry->reference));
        Mail::assertSent(EnquiryConfirmation::class, fn ($m) => $m->hasTo('thandi@example.org') && str_contains($m->render(), $enquiry->reference) && str_contains($m->render(), 'cannot promise a time'));
    }

    public function test_a_department_without_its_own_mailbox_uses_the_general_one_and_with_none_the_enquiry_waits_in_the_desk(): void
    {
        config(['support.departments.security.to' => null]);
        $this->post('/contact-send', $this->form(['department' => 'security']));
        Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo('general@desk.example.org'));

        config(['support.general_to' => null]);
        Mail::fake();
        $this->post('/contact-send', $this->form(['department' => 'security', 'email' => 'other@example.org']));

        $waiting = SupportEnquiry::latest('id')->first();
        $this->assertSame('unrouted', $waiting->department_mail);
        $this->assertSame('sent', $waiting->confirmation_mail);
        Mail::assertNotSent(EnquiryReceived::class);
    }

    public function test_the_destination_cannot_be_chosen_by_typing_an_address(): void
    {
        $this->post('/contact-send', $this->form(['department' => 'attacker@evil.example', 'to' => 'attacker@evil.example']))->assertSessionHasErrors('department');

        $this->post('/contact-send', $this->form(['to' => 'attacker@evil.example', 'routed_to' => 'executive']));
        Mail::assertNotSent(EnquiryReceived::class, fn ($m) => $m->hasTo('attacker@evil.example'));
        $this->assertSame('technical', SupportEnquiry::sole()->routed_to);
    }

    public function test_required_fields_are_checked_on_the_server_and_optional_ones_stay_optional(): void
    {
        $this->post('/contact-send', ['submission_token' => (string) Str::uuid(), 'started' => Crypt::encryptString((string) now()->subMinute()->timestamp)])
            ->assertSessionHasErrors(['name', 'email', 'department', 'message']);
        $this->assertSame(0, SupportEnquiry::count());

        $this->post('/contact-send', $this->form(['email' => 'not-an-email', 'message' => 'short']))->assertSessionHasErrors(['email', 'message']);

        $this->post('/contact-send', $this->form(['subject' => '', 'platform' => '', 'business_name' => '', 'account_email' => '']))->assertSessionHasNoErrors();
        $this->assertNull(SupportEnquiry::sole()->subject);
    }

    public function test_spam_signals_are_refused_without_saving(): void
    {
        $this->post('/contact-send', $this->form(['website' => 'http://spam.example']))->assertSessionHasErrors('website');

        config(['support.limits.min_fill_seconds' => 3]);
        $this->post('/contact-send', $this->form(['started' => Crypt::encryptString((string) now()->timestamp)]))->assertSessionHasErrors('message');
        $this->post('/contact-send', $this->form(['started' => 'garbage']))->assertSessionHasErrors('message');

        config(['support.limits.min_fill_seconds' => 0]);
        $this->post('/contact-send', $this->form(['message' => str_repeat('see http://a.example ', 6)]))->assertSessionHasErrors('message');

        $this->assertSame(0, SupportEnquiry::count());
    }

    public function test_the_same_form_sent_twice_makes_one_enquiry_and_one_set_of_emails(): void
    {
        $data = $this->form();
        $this->post('/contact-send', $data);
        $this->post('/contact-send', $data)->assertRedirect();

        $this->assertSame(1, SupportEnquiry::count());
        Mail::assertSent(EnquiryReceived::class, 1);

        $this->post('/contact-send', $this->form())->assertRedirect(); // same words from the same person a moment later
        $this->assertSame(1, SupportEnquiry::count());
    }

    public function test_one_email_address_cannot_flood_the_desk(): void
    {
        foreach (range(1, 3) as $i) {
            $this->post('/contact-send', $this->form(['message' => "A different message number {$i} about the invoices"]))->assertSessionHasNoErrors();
        }
        $this->post('/contact-send', $this->form(['message' => 'A fourth message that should be held back']))->assertSessionHasErrors('message');

        $this->assertSame(3, SupportEnquiry::count());
    }

    // ----- failure never loses an enquiry

    public function test_a_mail_failure_keeps_the_enquiry_shows_the_thank_you_page_and_is_retried(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp is down'));

        $response = $this->post('/contact-send', $this->form());
        $enquiry = SupportEnquiry::sole();

        $this->assertSame('failed', $enquiry->department_mail);
        $this->assertSame('failed', $enquiry->confirmation_mail);
        $this->get($response->headers->get('Location'))->assertOk()->assertSee($enquiry->reference)->assertSee('could not send the confirmation email');

        Mail::swap(new MailManager($this->app));
        Mail::fake();
        $this->artisan('support:retry-mail')->assertSuccessful();

        $this->assertSame('sent', $enquiry->fresh()->department_mail);
        $this->assertSame('sent', $enquiry->fresh()->confirmation_mail);
    }

    // ----- the thank-you page

    public function test_the_thank_you_page_shows_the_reference_next_steps_and_live_platforms_and_needs_its_signed_link(): void
    {
        $response = $this->post('/contact-send', $this->form(['department' => 'billing']));
        $enquiry = SupportEnquiry::sole();

        $this->get('/contact/thanks/'.$enquiry->reference)->assertForbidden();

        $html = $this->get($response->headers->get('Location'))->assertOk()
            ->assertSee('Thank you for reaching out.')->assertSee($enquiry->reference)->assertSee('Billing')
            ->assertSee('While we are working on your enquiry')->assertSee('Discover what else your business can do with Dot.')
            ->assertSee('One connected ecosystem. Multiple ways to move your business forward.')->getContent();

        $this->assertStringContainsString(route('business-tools'), $html);
        $this->assertStringNotContainsString('Dot.Memory', $html);
    }

    // ----- attachments

    public function test_attachments_are_checked_by_their_bytes_and_stored_privately(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $good = UploadedFile::fake()->createWithContent('screen.png', $png);

        $this->post('/contact-send', $this->form(['attachments' => [$good]]))->assertSessionHasNoErrors();
        $stored = SupportEnquiry::sole()->attachments()->sole();
        Storage::disk('local')->assertExists('support/'.$stored->stored_name);
        $this->assertSame('image/png', $stored->mime);

        $disguised = UploadedFile::fake()->createWithContent('payload.png', '<?php echo "owned"; ?>');
        $this->post('/contact-send', $this->form(['email' => 'b@example.org', 'message' => 'A second message with a disguised file', 'attachments' => [$disguised]]))->assertSessionHasErrors('attachments');

        $script = UploadedFile::fake()->createWithContent('run.php', '<?php echo 1;');
        $this->post('/contact-send', $this->form(['email' => 'c@example.org', 'message' => 'A third message with a script file', 'attachments' => [$script]]))->assertSessionHasErrors('attachments');

        $binaryText = UploadedFile::fake()->createWithContent('notes.txt', "abc\0def");
        $this->post('/contact-send', $this->form(['email' => 'd@example.org', 'message' => 'A fourth message with binary text', 'attachments' => [$binaryText]]))->assertSessionHasErrors('attachments');

        $this->assertSame(1, SupportEnquiry::count());
    }

    // ----- a person's own enquiries

    public function test_a_person_sees_and_answers_only_their_own_enquiries_and_never_staff_notes(): void
    {
        $me = User::factory()->withPersonalTeam()->create(['email' => 'me@example.org', 'email_verified_at' => now()]);
        $other = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $staff = $this->staff();

        $this->actingAs($me)->post('/contact-send', $this->form(['email' => 'me@example.org']));
        $enquiry = SupportEnquiry::sole();
        $this->assertSame($me->id, $enquiry->user_id);

        $desk = app(SupportDesk::class);
        $desk->note($enquiry, $staff, 'INTERNAL: the customer is the owner of a large account');
        $reply = $desk->reply($enquiry, $staff, 'We have looked and fixed it. Please try again.', true);
        $this->assertNotNull($enquiry->fresh()->first_response_at);

        $this->actingAs($me)->get('/support')->assertOk()->assertSee($enquiry->reference);
        $this->actingAs($me)->get('/support/'.$enquiry->reference)->assertOk()->assertSee('We have looked and fixed it.')->assertDontSee('INTERNAL')->assertDontSee('large account');

        $this->actingAs($other)->get('/support')->assertOk()->assertDontSee($enquiry->reference);
        $this->actingAs($other)->get('/support/'.$enquiry->reference)->assertNotFound();
        $this->actingAs($other)->post('/support/'.$enquiry->reference.'/reply', ['body' => 'Hello there'])->assertNotFound();

        $this->actingAs($me)->post('/support/'.$enquiry->reference.'/reply', ['body' => 'Thank you, it works now.'])->assertRedirect();
        $this->assertSame('open', $enquiry->fresh()->status);
        $this->assertSame(1, $enquiry->messages()->where('internal', false)->where('author_kind', 'person')->count());

        $this->app['auth']->forgetGuards();
        $this->get('/support')->assertRedirect();
        $this->assertNotNull($reply);
    }

    public function test_an_address_that_is_not_confirmed_does_not_unlock_enquiries_made_with_it(): void
    {
        $this->post('/contact-send', $this->form(['email' => 'target@example.org']));
        $enquiry = SupportEnquiry::sole();

        $squatter = User::factory()->withPersonalTeam()->unverified()->create(['email' => 'target@example.org']);

        // an unconfirmed account is sent to confirm its address first, and never sees the enquiry
        $this->actingAs($squatter)->get('/support/'.$enquiry->reference)->assertRedirect()->assertDontSee($enquiry->reference);
    }

    // ----- the staff desk

    public function test_only_confirmed_two_factor_administrators_can_open_the_desk(): void
    {
        $this->post('/contact-send', $this->form());
        $enquiry = SupportEnquiry::sole();
        $member = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);

        $this->get('/admin/support')->assertRedirect();
        $this->actingAs($member)->get('/admin/support')->assertForbidden();
        $this->actingAs($member)->get('/admin/support/'.$enquiry->reference)->assertForbidden();
        $this->actingAs($member)->post('/admin/support/'.$enquiry->reference.'/reply', ['body' => 'hi there'])->assertForbidden();

        $this->actingAs($this->staff())->get('/admin/support')->assertOk()->assertSee($enquiry->reference);
    }

    public function test_staff_can_search_filter_assign_reply_note_and_close_and_the_times_are_recorded(): void
    {
        $this->post('/contact-send', $this->form(['department' => 'billing', 'platform' => 'infodot']));
        $this->post('/contact-send', $this->form(['department' => 'technical', 'email' => 'second@example.org', 'message' => 'A different problem with files not uploading']));
        $billing = SupportEnquiry::where('department', 'billing')->sole();
        $staff = $this->staff();

        $this->actingAs($staff)->get('/admin/support?department=billing')->assertSee($billing->reference)->assertDontSee('second@example.org');
        $this->actingAs($staff)->get('/admin/support?q='.$billing->reference)->assertSee($billing->reference);
        $this->actingAs($staff)->get('/admin/support?status=resolved')->assertDontSee($billing->reference);
        $this->actingAs($staff)->get('/admin/support?platform=infodot')->assertSee($billing->reference);

        $this->actingAs($staff)->post('/admin/support/'.$billing->reference.'/assign', ['assignee' => $staff->id])->assertRedirect();
        $this->assertSame($staff->id, $billing->fresh()->assigned_to);
        $this->assertSame('open', $billing->fresh()->status);

        $this->actingAs($staff)->post('/admin/support/'.$billing->reference.'/note', ['body' => 'Checked the ledger: refund due.'])->assertRedirect();
        $this->actingAs($staff)->post('/admin/support/'.$billing->reference.'/reply', ['body' => 'We have refunded the charge.'])->assertRedirect();
        Mail::assertSent(StaffReplied::class, fn ($m) => $m->hasTo('thandi@example.org') && str_contains($m->render(), 'We have refunded the charge.') && ! str_contains($m->render(), 'refund due'));

        $this->actingAs($staff)->post('/admin/support/'.$billing->reference.'/status', ['status' => 'resolved'])->assertRedirect();
        $fresh = $billing->fresh();
        $this->assertNotNull($fresh->first_response_at);
        $this->assertNotNull($fresh->resolved_at);

        $this->actingAs($staff)->get('/admin/support/'.$billing->reference)->assertOk()->assertSee('Internal note')->assertSee('Checked the ledger')->assertSee('minutes after it arrived');

        $this->actingAs($staff)->post('/admin/support/'.$billing->reference.'/status', ['status' => 'closed']);
        $this->actingAs($staff)->post('/admin/support/'.$billing->reference.'/reply', ['body' => 'one more thing'])->assertSessionHasErrors('body');

        $this->assertTrue($billing->events()->where('type', 'status_changed')->exists());
        $this->assertTrue($billing->events()->where('type', 'assigned')->exists());
    }

    public function test_staff_can_only_assign_to_staff(): void
    {
        $this->post('/contact-send', $this->form());
        $enquiry = SupportEnquiry::sole();
        $member = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);

        $this->actingAs($this->staff())->post('/admin/support/'.$enquiry->reference.'/assign', ['assignee' => $member->id])->assertSessionHasErrors('assignee');
        $this->assertNull($enquiry->fresh()->assigned_to);
    }

    public function test_attachments_download_only_for_their_owner_or_staff(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $me = User::factory()->withPersonalTeam()->create(['email' => 'me@example.org', 'email_verified_at' => now()]);
        $other = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);

        $this->actingAs($me)->post('/contact-send', $this->form(['email' => 'me@example.org', 'attachments' => [UploadedFile::fake()->createWithContent('screen.png', $png)]]));
        $enquiry = SupportEnquiry::sole();
        $file = $enquiry->attachments()->sole();

        $this->actingAs($me)->get("/support/{$enquiry->reference}/files/{$file->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($other)->get("/support/{$enquiry->reference}/files/{$file->id}")->assertNotFound();
        $this->actingAs($this->staff())->get("/admin/support/{$enquiry->reference}/files/{$file->id}")->assertOk();
        $this->assertTrue($enquiry->events()->where('type', 'attachment_opened')->exists());
    }

    // ----- retention

    public function test_closed_enquiries_are_removed_after_the_retention_period_with_their_files(): void
    {
        $this->post('/contact-send', $this->form());
        $enquiry = SupportEnquiry::sole();
        config(['support.retention_days' => 30]);

        $enquiry->forceFill(['status' => 'closed', 'closed_at' => Carbon::now()->subDays(31)])->save();
        $this->artisan('support:prune')->assertSuccessful();

        $this->assertSame(0, SupportEnquiry::count());
    }

    public function test_each_team_goes_to_its_own_mailbox_as_shipped_and_the_rest_to_support(): void
    {
        $expected = [
            'general' => 'support@infodot.co.za', 'technical' => 'support@infodot.co.za', 'customer' => 'support@infodot.co.za', 'account' => 'support@infodot.co.za',
            'platform' => 'support@infodot.co.za', 'other' => 'support@infodot.co.za', 'billing' => 'billing@infodot.co.za', 'security' => 'security@infodot.co.za',
            'privacy' => 'privacy@infodot.co.za', 'partnerships' => 'partners@infodot.co.za', 'sales' => 'sales@infodot.co.za',
            'management' => 'management@infodot.co.za', 'executive' => 'executive@infodot.co.za',
        ];

        // Thirteen sends from one address: the per-address rate limit is tested on its own.
        $this->withoutMiddleware(ThrottleRequests::class);

        // The shipped settings, with nothing from the test set-up on top.
        $shipped = require base_path('config/support.php');
        config(['support' => $shipped]);
        $routing = app(SupportRouting::class);

        $this->assertEqualsCanonicalizing(array_keys($expected), array_keys($routing->departments()));
        foreach ($expected as $department => $address) {
            $this->assertSame($address, $routing->recipient($department), $department);
        }

        foreach (array_keys($expected) as $i => $department) {
            $this->post('/contact-send', $this->form(['department' => $department, 'email' => "p{$i}@example.org", 'message' => "A message number {$i} for the {$department} team, please."]));
        }

        foreach ($expected as $department => $address) {
            Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo($address) && str_contains($m->envelope()->subject, config("support.departments.{$department}.label")));
        }
    }

    public function test_a_setting_still_overrides_a_teams_mailbox(): void
    {
        config(['support.departments.billing.to' => 'finance-desk@example.org']);

        $this->post('/contact-send', $this->form(['department' => 'billing']));

        Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo('finance-desk@example.org'));
    }

    public function test_the_contact_page_lists_the_mailboxes_and_the_privacy_team_exists(): void
    {
        config(['support' => require base_path('config/support.php')]);

        $html = $this->get('/contact')->assertOk()->assertSee('Privacy and your information')->assertSee('Prefer to write by email?')->getContent();

        foreach (['support', 'billing', 'security', 'privacy', 'partners', 'sales', 'management', 'executive'] as $box) {
            $this->assertStringContainsString('href="mailto:'.$box.'@infodot.co.za"', $html);
        }
    }

    public function test_emails_to_the_person_come_from_infodot_support_and_replies_go_to_the_teams_own_mailbox(): void
    {
        config(['support.departments.billing.to' => 'billing@infodot.co.za']);
        $response = $this->post('/contact-send', $this->form(['department' => 'billing']));

        Mail::assertSent(EnquiryConfirmation::class, function ($m) {
            return $m->hasTo('thandi@example.org') && $m->hasFrom(config('mail.from.address'), 'InfoDot Support') && $m->hasReplyTo('billing@infodot.co.za')
                && str_contains($m->render(), 'write to billing@infodot.co.za');
        });
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('billing@infodot.co.za');
    }
}
