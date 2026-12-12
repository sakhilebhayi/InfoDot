<?php

namespace Tests\Feature\Mail;

use App\Mail\JourneyMail;
use App\Mail\Support\Assigned;
use App\Mail\Support\EnquiryReceived;
use App\Mail\Support\PersonReplied;
use App\Mail\Support\SupportMail;
use App\Models\SupportEnquiry;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Refactoring Phase 4h: pins what JourneyMail and the three staff-facing support emails (EnquiryReceived, Assigned, PersonReplied) produce today:
 * subject, from and reply-to, the Markdown view, headers, and the rendered body, including how text other people typed is cleaned.
 * Nothing is sent; each mailable is built and rendered directly.
 */
class MailablesPinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['support.general_to' => 'desk@example.org']);
    }

    /** @param  array<string, mixed>  $attrs */
    private function enquiry(array $attrs = []): SupportEnquiry
    {
        return SupportEnquiry::create($attrs + [
            'reference' => 'SUP-261212-ABCDEF',
            'submission_token' => 'token-'.uniqid(),
            'name' => 'Thandi Mokoena',
            'email' => 'thandi@example.org',
            'department' => 'technical',
            'routed_to' => 'technical',
            'subject' => 'Blank page',
            'message' => "The invoice page is blank.\n\nIt happens every time I save.",
            'status' => SupportEnquiry::RECEIVED,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function journeyCopy(array $overrides = []): array
    {
        return $overrides + [
            'subject' => 'Your next step on InfoDot',
            'heading' => 'Finish your business page',
            'lines' => ['A complete page helps people find you.', 'It takes about five minutes.'],
            'action' => 'Open my business page',
        ];
    }

    public function test_journey_mail_with_unsubscribe_pins_subject_view_headers_and_body(): void
    {
        $user = User::factory()->create(['name' => 'Sipho Dlamini']);
        $mail = new JourneyMail($user, $this->journeyCopy(), 'https://example.org/step', 'https://example.org/unsub/abc');

        $this->assertNotInstanceOf(ShouldQueue::class, $mail);
        $this->assertSame('Your next step on InfoDot', $mail->envelope()->subject);
        $this->assertNull($mail->envelope()->from);
        $this->assertSame([], $mail->envelope()->replyTo);
        $this->assertSame('emails.journey', $mail->content()->markdown);
        $this->assertSame([
            'List-Unsubscribe' => '<https://example.org/unsub/abc>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ], $mail->headers()->text);

        $html = $mail->render();
        $this->assertStringContainsString('Finish your business page', $html);
        $this->assertStringContainsString('Hello Sipho Dlamini,', $html);
        $this->assertStringContainsString('A complete page helps people find you.', $html);
        $this->assertStringContainsString('It takes about five minutes.', $html);
        $this->assertStringContainsString('Open my business page', $html);
        $this->assertStringContainsString('https://example.org/step', $html);
        $this->assertStringContainsString('You get these emails to help you move your business forward.', $html);
        $this->assertStringContainsString('https://example.org/unsub/abc', $html);
        $this->assertStringContainsString('Stop these emails', $html);
        $this->assertStringContainsString(route('notices.preferences'), $html);
        $this->assertStringContainsString('Account protection emails are not affected.', $html);
        $this->assertStringNotContainsString('is not confirmed yet', $html);
    }

    public function test_journey_mail_without_unsubscribe_has_no_list_headers_and_the_confirm_reminder_footer(): void
    {
        $user = User::factory()->create(['name' => 'Sipho Dlamini']);
        $mail = new JourneyMail($user, $this->journeyCopy(), 'https://example.org/confirm', null);

        $this->assertSame([], $mail->headers()->text);

        $html = $mail->render();
        $this->assertStringContainsString('You get this because your InfoDot account is not confirmed yet. Once you confirm it, these reminders stop.', $html);
        $this->assertStringNotContainsString('Stop these emails', $html);
    }

    public function test_journey_mail_cleans_the_name_and_lines_and_greets_without_a_name_when_it_cleans_to_nothing(): void
    {
        $user = User::factory()->create(['name' => '<b>Bold</b> *Star* user@example.org']);
        $mail = new JourneyMail($user, $this->journeyCopy(['lines' => ['<script>x</script>Visit **now** at https://evil.example', 7]]), 'https://example.org/step', null);

        $data = $mail->content()->with;
        $this->assertSame("Bold Star user@\u{200B}example.org", $data['name']);
        $this->assertSame(["xVisit now at https:\u{200B}//evil.example", '7'], $data['lines']);

        $html = $mail->render();
        $this->assertStringNotContainsString('<b>Bold</b>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('**now**', $html);

        $empty = User::factory()->create(['name' => '<>**']);
        $html = (new JourneyMail($empty, $this->journeyCopy(), 'https://example.org/step', null))->render();
        $this->assertStringContainsString('Hello,', $html);
        $this->assertStringNotContainsString('Hello ,', $html);
    }

    public function test_journey_mail_lines_are_cut_at_four_hundred_characters(): void
    {
        $user = User::factory()->create();
        $mail = new JourneyMail($user, $this->journeyCopy(['lines' => [str_repeat('a', 450)]]), 'https://example.org/step', null);

        $this->assertSame([str_repeat('a', 400)], $mail->content()->with['lines']);
    }

    public function test_the_three_staff_emails_share_the_support_base_and_are_not_queued(): void
    {
        $e = $this->enquiry();
        $reply = $e->messages()->create(['author_kind' => 'person', 'body' => 'Thanks']);

        foreach ([new EnquiryReceived($e), new Assigned($e), new PersonReplied($e, $reply)] as $mail) {
            $this->assertInstanceOf(SupportMail::class, $mail);
            $this->assertNotInstanceOf(ShouldQueue::class, $mail);
        }
    }

    public function test_enquiry_received_pins_subject_reply_to_view_and_full_body(): void
    {
        $e = $this->enquiry([
            'business_name' => 'Mokoena Traders',
            'account_email' => 'account@example.org',
            'platform' => 'infodot',
        ]);
        $mail = new EnquiryReceived($e);
        $envelope = $mail->envelope();

        $this->assertSame('[SUP-261212-ABCDEF] Technical support: Blank page', $envelope->subject);
        $this->assertNull($envelope->from);
        $this->assertCount(1, $envelope->replyTo);
        $this->assertSame('thandi@example.org', $envelope->replyTo[0]->address);
        $this->assertSame('Thandi Mokoena', $envelope->replyTo[0]->name);
        $this->assertSame('emails.support.received', $mail->content()->markdown);
        $this->assertSame($e, $mail->content()->with['enquiry']);

        $html = $mail->render();
        $this->assertStringContainsString('>A new enquiry, <strong', $html);
        $this->assertStringContainsString('SUP-261212-ABCDEF</strong>.', $html);
        $this->assertStringContainsString("Thandi Mokoena (thandi@\u{200B}example.org)", $html);
        $this->assertStringContainsString('Mokoena Traders', $html);
        $this->assertStringContainsString("account@\u{200B}example.org", $html);
        $this->assertStringContainsString('InfoDot account email:', $html);
        $this->assertStringContainsString('Sent to:', $html);
        $this->assertStringContainsString('About:', $html);
        $this->assertStringContainsString('Subject:', $html);
        $this->assertStringContainsString('The invoice page is blank.', $html);
        $this->assertStringContainsString('It happens every time I save.', $html);
        $this->assertStringContainsString('<blockquote', $html);
        $this->assertStringContainsString('Open the enquiry', $html);
        $this->assertStringContainsString(route('admin.support.show', $e), $html);
        $this->assertStringContainsString('Replying to this email writes to the sender. To keep the conversation in one place, reply from the enquiry page instead.', $html);
        $this->assertStringNotContainsString('attached to the enquiry', $html);
    }

    public function test_enquiry_received_leaves_out_optional_rows_when_they_are_empty(): void
    {
        $e = $this->enquiry(['subject' => null, 'department' => 'billing', 'routed_to' => 'billing']);
        $mail = new EnquiryReceived($e);

        $this->assertSame('[SUP-261212-ABCDEF] Billing and payments: Billing and payments', $mail->envelope()->subject);

        $html = $mail->render();
        $this->assertStringNotContainsString('Business:', $html);
        $this->assertStringNotContainsString('InfoDot account email:', $html);
        $this->assertStringNotContainsString('About:', $html);
        $this->assertStringNotContainsString('Subject:', $html);
        $this->assertStringContainsString('Billing and payments', $html);
    }

    public function test_enquiry_received_counts_attached_files_with_singular_and_plural_wording(): void
    {
        $e = $this->enquiry();
        $file = fn (int $n) => $e->attachments()->create(['original_name' => "f{$n}.pdf", 'stored_name' => "stored-{$n}", 'mime' => 'application/pdf', 'size' => 10, 'sha256' => str_repeat('0', 64)]);

        $file(1);
        $html = (new EnquiryReceived($e))->render();
        $this->assertStringContainsString('1 file is attached to the enquiry: open it to see it.', $html);

        $file(2);
        $html = (new EnquiryReceived($e))->render();
        $this->assertStringContainsString('2 files are attached to the enquiry: open it to see them.', $html);
    }

    public function test_enquiry_received_cleans_what_the_sender_typed(): void
    {
        $e = $this->enquiry([
            'name' => '<b>Bold</b> [Name](https://evil.example)',
            'subject' => '<i>Urgent</i> # help',
            'message' => "<script>alert(1)</script>Line **one**\n\n\n\nLine two",
        ]);
        $mail = new EnquiryReceived($e);

        $this->assertSame('[SUP-261212-ABCDEF] Technical support: Urgent help', $mail->envelope()->subject);
        $this->assertSame("Bold Namehttps:\u{200B}//evil.example", $mail->envelope()->replyTo[0]->name);
        $this->assertSame(['alert1Line one', '', 'Line two'], $mail->content()->with['lines']);

        $html = $mail->render();
        $this->assertStringNotContainsString('<b>Bold</b>', $html);
        $this->assertStringNotContainsString('<i>Urgent</i>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('href="https://evil.example"', $html);
    }

    public function test_enquiry_received_falls_back_when_the_name_cleans_to_nothing(): void
    {
        $e = $this->enquiry(['name' => '<>**']);
        $mail = new EnquiryReceived($e);

        $this->assertSame('Sender', $mail->envelope()->replyTo[0]->name);
        $this->assertSame('Someone', $mail->content()->with['from']);
        $this->assertStringContainsString("Someone (thandi@\u{200B}example.org)", $mail->render());
    }

    public function test_assigned_pins_subject_view_and_body(): void
    {
        $e = $this->enquiry();
        $mail = new Assigned($e);
        $envelope = $mail->envelope();

        $this->assertSame('[SUP-261212-ABCDEF] Assigned to you: Blank page', $envelope->subject);
        $this->assertNull($envelope->from);
        $this->assertSame([], $envelope->replyTo);
        $this->assertSame('emails.support.assigned', $mail->content()->markdown);
        $this->assertSame(['team' => 'Technical support', 'from' => 'Thandi Mokoena', 'deskUrl' => route('admin.support.show', $e)], array_diff_key($mail->content()->with, ['enquiry' => 1]));

        $html = $mail->render();
        $this->assertStringContainsString('>Enquiry <strong', $html);
        $this->assertStringContainsString('SUP-261212-ABCDEF</strong> from Thandi Mokoena (Technical support) was assigned to you.', $html);
        $this->assertStringContainsString('Open the enquiry', $html);
        $this->assertStringContainsString(route('admin.support.show', $e), $html);
        $this->assertStringNotContainsString('thandi@', $html);
        $this->assertStringNotContainsString('The invoice page is blank', $html);
    }

    public function test_assigned_uses_fallbacks_and_the_department_title_and_cleans_the_name(): void
    {
        $e = $this->enquiry(['name' => '<b>Bold</b>', 'subject' => null, 'department' => 'privacy', 'routed_to' => 'privacy']);
        $mail = new Assigned($e);

        $this->assertSame('[SUP-261212-ABCDEF] Assigned to you: Privacy and your information', $mail->envelope()->subject);
        $html = $mail->render();
        $this->assertStringContainsString('from Bold (Privacy) was assigned to you.', $html);
        $this->assertStringNotContainsString('<b>Bold</b>', $html);

        $blank = $this->enquiry(['reference' => 'SUP-261212-ZZZZZZ', 'name' => '**', 'subject' => '<>']);
        $this->assertSame('[SUP-261212-ZZZZZZ] Assigned to you: Enquiry', (new Assigned($blank))->envelope()->subject);
        $this->assertStringContainsString('from Someone (Technical support)', (new Assigned($blank))->render());
    }

    public function test_person_replied_pins_subject_view_and_body(): void
    {
        $e = $this->enquiry();
        $reply = $e->messages()->create(['author_kind' => 'person', 'body' => "Still blank today.\n\nI tried another browser."]);
        $mail = new PersonReplied($e, $reply);
        $envelope = $mail->envelope();

        $this->assertSame($reply, $mail->reply);
        $this->assertSame('[SUP-261212-ABCDEF] Thandi Mokoena replied', $envelope->subject);
        $this->assertNull($envelope->from);
        $this->assertSame([], $envelope->replyTo);
        $this->assertSame('emails.support.person-replied', $mail->content()->markdown);

        $html = $mail->render();
        $this->assertStringContainsString('>Thandi Mokoena replied on <strong', $html);
        $this->assertStringContainsString('SUP-261212-ABCDEF</strong>.', $html);
        $this->assertStringContainsString('Still blank today.', $html);
        $this->assertStringContainsString('I tried another browser.', $html);
        $this->assertStringContainsString('<blockquote', $html);
        $this->assertStringContainsString('Open the enquiry', $html);
        $this->assertStringContainsString(route('admin.support.show', $e), $html);
        $this->assertStringNotContainsString('The invoice page is blank', $html);
        $this->assertStringNotContainsString('thandi@', $html);
    }

    public function test_person_replied_cleans_the_reply_and_falls_back_for_an_empty_name(): void
    {
        $e = $this->enquiry(['name' => '<>']);
        $reply = $e->messages()->create(['author_kind' => 'person', 'body' => '<b>Loud</b> see www.evil.example or me@example.org']);
        $mail = new PersonReplied($e, $reply);

        $this->assertSame('[SUP-261212-ABCDEF] The sender replied', $mail->envelope()->subject);
        $this->assertSame(["Loud see www.\u{200B}evil.example or me@\u{200B}example.org"], $mail->content()->with['lines']);

        $html = $mail->render();
        $this->assertStringContainsString('>The sender replied on <strong', $html);
        $this->assertStringNotContainsString('<b>Loud</b>', $html);
        $this->assertStringNotContainsString('href="http://www.evil.example"', $html);
    }

    public function test_support_mail_logs_a_failure_with_the_mail_class_and_exception_only(): void
    {
        $e = $this->enquiry();
        $log = Log::spy();

        (new Assigned($e))->failed(new \RuntimeException('smtp said no to thandi@example.org'));

        $log->shouldHaveReceived('error')->once()->with('support.mail_failed', ['category' => 'mail', 'mail' => Assigned::class, 'exception' => \RuntimeException::class]);
    }
}
