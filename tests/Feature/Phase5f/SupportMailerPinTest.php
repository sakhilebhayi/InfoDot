<?php

namespace Tests\Feature\Phase5f;

use App\Mail\Support\Assigned;
use App\Mail\Support\EnquiryConfirmation;
use App\Mail\Support\EnquiryReceived;
use App\Mail\Support\PersonReplied;
use App\Mail\Support\StaffReplied;
use App\Mail\Support\StatusChanged;
use App\Models\SupportEnquiry;
use App\Models\SupportEvent;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Support\SupportMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins SupportMailer as it is today: what deliver() sends and records on the enquiry (the two mail columns, the
 * attempt count, the last problem as a class name, the mail_sent or mail_failed event), when needsSending() is true, and the four tell
 * methods: who each emails, when they stay silent, and that a failure is logged by exception class and never thrown.
 */
class SupportMailerPinTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> addresses a mocked mailer was asked to send to */
    private array $sentTo = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        config([
            'support.general_to' => 'general@desk.example.org',
            'support.departments.technical.to' => 'tech@desk.example.org',
            'support.departments.other.to' => null,
        ]);
    }

    private function mailer(): SupportMailer
    {
        return app(SupportMailer::class);
    }

    private function enquiry(array $values = []): SupportEnquiry
    {
        return SupportEnquiry::create($values + [
            'reference' => SupportEnquiry::newReference(),
            'submission_token' => (string) Str::uuid(),
            'name' => 'Thandi Nkosi',
            'email' => 'thandi@example.org',
            'department' => 'technical',
            'routed_to' => 'technical',
            'message' => 'The invoice page is blank.',
        ])->fresh();
    }

    private function reply(SupportEnquiry $enquiry, string $kind = 'staff'): SupportMessage
    {
        return SupportMessage::create(['support_enquiry_id' => $enquiry->id, 'author_kind' => $kind, 'body' => 'We are looking at it.']);
    }

    /**
     * Mail::to() answers a sender that throws the given exception for the listed addresses and sends for any other.
     *
     * @param  array<string, \Throwable>  $failures  address => what its send throws
     */
    private function mailFailsFor(array $failures): void
    {
        Mail::shouldReceive('to')->andReturnUsing(function ($to) use ($failures) {
            $sender = Mockery::mock();
            $sender->shouldReceive('sendNow')->andReturnUsing(function () use ($to, $failures) {
                if (isset($failures[$to])) {
                    throw $failures[$to];
                }
                $this->sentTo[] = $to;

                return null;
            });

            return $sender;
        });
    }

    private function assertFailureLogged(string $class, int $times = 1): void
    {
        Log::shouldHaveReceived('error')->with('support.mail_failed', ['category' => 'mail', 'exception' => $class])->times($times);
    }

    public function test_deliver_sends_both_mails_and_records_success(): void
    {
        $enquiry = $this->enquiry();

        $this->mailer()->deliver($enquiry);

        Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo('tech@desk.example.org') && $m->enquiry->is($enquiry));
        Mail::assertSent(EnquiryConfirmation::class, fn ($m) => $m->hasTo('thandi@example.org'));
        Mail::assertNothingQueued();
        $fresh = $enquiry->fresh();
        $this->assertSame('sent', $fresh->department_mail);
        $this->assertSame('sent', $fresh->confirmation_mail);
        $this->assertSame(1, $fresh->mail_attempts);
        $this->assertNull($fresh->last_mail_problem);
        $event = SupportEvent::sole();
        $this->assertSame('mail_sent', $event->type);
        $this->assertNull($event->detail);
        $this->assertNull($event->actor_user_id);
    }

    public function test_deliver_sends_only_what_has_not_gone_and_counts_every_attempt(): void
    {
        $enquiry = $this->enquiry(['department_mail' => 'sent', 'mail_attempts' => 2]);

        $this->mailer()->deliver($enquiry);

        Mail::assertNotSent(EnquiryReceived::class);
        Mail::assertSent(EnquiryConfirmation::class, 1);
        $this->assertSame(3, $enquiry->fresh()->mail_attempts);

        $this->mailer()->deliver($enquiry->fresh());

        Mail::assertSent(EnquiryConfirmation::class, 1);
        $this->assertSame(4, $enquiry->fresh()->mail_attempts);
        $this->assertSame(['mail_sent', 'mail_sent'], SupportEvent::orderBy('id')->pluck('type')->all());
    }

    public function test_deliver_falls_back_to_the_general_mailbox(): void
    {
        $enquiry = $this->enquiry(['department' => 'other', 'routed_to' => 'other']);

        $this->mailer()->deliver($enquiry);

        Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo('general@desk.example.org'));
    }

    public function test_deliver_with_no_mailbox_marks_the_department_copy_unrouted_and_still_confirms(): void
    {
        config(['support.general_to' => '']);
        $enquiry = $this->enquiry(['department' => 'other', 'routed_to' => 'other']);

        $this->mailer()->deliver($enquiry);

        Mail::assertNotSent(EnquiryReceived::class);
        Mail::assertSent(EnquiryConfirmation::class, 1);
        $fresh = $enquiry->fresh();
        $this->assertSame('unrouted', $fresh->department_mail);
        $this->assertSame('sent', $fresh->confirmation_mail);
        $this->assertNull($fresh->last_mail_problem);
        $this->assertSame('mail_sent', SupportEvent::sole()->type);
        $this->assertFalse($this->mailer()->needsSending($fresh));
    }

    public function test_deliver_records_a_failed_confirmation_by_class_name(): void
    {
        Log::spy();
        $this->mailFailsFor(['thandi@example.org' => new RuntimeException('smtp said no to thandi@example.org')]);
        $enquiry = $this->enquiry();

        $this->mailer()->deliver($enquiry);

        $this->assertSame(['tech@desk.example.org'], $this->sentTo);
        $fresh = $enquiry->fresh();
        $this->assertSame('sent', $fresh->department_mail);
        $this->assertSame('failed', $fresh->confirmation_mail);
        $this->assertSame('RuntimeException', $fresh->last_mail_problem);
        $event = SupportEvent::sole();
        $this->assertSame('mail_failed', $event->type);
        $this->assertSame(['problem' => 'RuntimeException'], $event->detail);
        $this->assertFailureLogged(RuntimeException::class);
    }

    public function test_deliver_keeps_the_department_problem_when_the_confirmation_goes(): void
    {
        Log::spy();
        $this->mailFailsFor(['tech@desk.example.org' => new InvalidArgumentException('no')]);
        $enquiry = $this->enquiry();

        $this->mailer()->deliver($enquiry);

        $fresh = $enquiry->fresh();
        $this->assertSame('failed', $fresh->department_mail);
        $this->assertSame('sent', $fresh->confirmation_mail);
        $this->assertSame('InvalidArgumentException', $fresh->last_mail_problem);
        $this->assertTrue($this->mailer()->needsSending($fresh));
        $this->assertFailureLogged(InvalidArgumentException::class);
    }

    public function test_deliver_records_the_confirmation_problem_when_both_fail(): void
    {
        Log::spy();
        $this->mailFailsFor(['tech@desk.example.org' => new InvalidArgumentException('a'), 'thandi@example.org' => new RuntimeException('b')]);
        $enquiry = $this->enquiry();

        $this->mailer()->deliver($enquiry);

        $fresh = $enquiry->fresh();
        $this->assertSame('failed', $fresh->department_mail);
        $this->assertSame('failed', $fresh->confirmation_mail);
        $this->assertSame('RuntimeException', $fresh->last_mail_problem);
        $this->assertSame(['problem' => 'RuntimeException'], SupportEvent::sole()->detail);
        Log::shouldHaveReceived('error')->with('support.mail_failed', Mockery::any())->twice();
    }

    public function test_a_later_good_delivery_clears_the_last_problem(): void
    {
        $enquiry = $this->enquiry(['confirmation_mail' => 'failed', 'department_mail' => 'sent', 'last_mail_problem' => 'RuntimeException']);

        $this->mailer()->deliver($enquiry);

        $this->assertNull($enquiry->fresh()->last_mail_problem);
        $this->assertSame('sent', $enquiry->fresh()->confirmation_mail);
    }

    public function test_needs_sending_is_true_only_for_pending_or_failed(): void
    {
        $cases = [
            ['pending', 'sent', true], ['failed', 'sent', true], ['sent', 'pending', true], ['sent', 'failed', true],
            ['sent', 'sent', false], ['unrouted', 'sent', false], ['unrouted', 'pending', true],
        ];

        foreach ($cases as [$department, $confirmation, $expected]) {
            $enquiry = new SupportEnquiry(['department_mail' => $department, 'confirmation_mail' => $confirmation]);
            $this->assertSame($expected, $this->mailer()->needsSending($enquiry), $department.'/'.$confirmation);
        }
    }

    public function test_tell_the_person_sends_the_reply_and_stamps_it(): void
    {
        $this->freezeSecond();
        $enquiry = $this->enquiry();
        $reply = $this->reply($enquiry);

        $this->assertTrue($this->mailer()->tellThePerson($enquiry, $reply));

        Mail::assertSent(StaffReplied::class, fn ($m) => $m->hasTo('thandi@example.org') && $m->reply->is($reply));
        $this->assertTrue($reply->fresh()->emailed_at->equalTo(now()));
    }

    public function test_tell_the_person_answers_false_and_leaves_the_reply_unstamped_on_failure(): void
    {
        Log::spy();
        $this->mailFailsFor(['thandi@example.org' => new RuntimeException('down')]);
        $enquiry = $this->enquiry();
        $reply = $this->reply($enquiry);

        $this->assertFalse($this->mailer()->tellThePerson($enquiry, $reply));

        $this->assertNull($reply->fresh()->emailed_at);
        $this->assertFailureLogged(RuntimeException::class);
    }

    public function test_tell_status_emails_only_resolved_and_closed(): void
    {
        foreach ([SupportEnquiry::RECEIVED, SupportEnquiry::OPEN, SupportEnquiry::IN_PROGRESS, SupportEnquiry::AWAITING_USER] as $status) {
            $this->mailer()->tellStatus($this->enquiry(['status' => $status]));
        }
        Mail::assertNotSent(StatusChanged::class);

        $this->mailer()->tellStatus($this->enquiry(['status' => SupportEnquiry::RESOLVED]));
        $this->mailer()->tellStatus($this->enquiry(['status' => SupportEnquiry::CLOSED]));

        Mail::assertSent(StatusChanged::class, 2);
        Mail::assertSent(StatusChanged::class, fn ($m) => $m->hasTo('thandi@example.org'));
    }

    public function test_tell_status_logs_a_failure_and_does_not_throw(): void
    {
        Log::spy();
        $this->mailFailsFor(['thandi@example.org' => new RuntimeException('down')]);

        $this->mailer()->tellStatus($this->enquiry(['status' => SupportEnquiry::CLOSED]));

        $this->assertFailureLogged(RuntimeException::class);
    }

    public function test_tell_assignee_skips_nobody_and_self_assignment(): void
    {
        $staff = User::factory()->create(['email' => 'agent@example.org']);
        $enquiry = $this->enquiry();

        $this->mailer()->tellAssignee($enquiry, null, $staff);
        $this->mailer()->tellAssignee($enquiry, $staff, $staff->fresh());

        Mail::assertNotSent(Assigned::class);
    }

    public function test_tell_assignee_emails_someone_else_or_when_there_is_no_actor(): void
    {
        $staff = User::factory()->create(['email' => 'agent@example.org']);
        $boss = User::factory()->create();
        $enquiry = $this->enquiry();

        $this->mailer()->tellAssignee($enquiry, $staff, $boss);
        $this->mailer()->tellAssignee($enquiry, $staff, null);

        Mail::assertSent(Assigned::class, 2);
        Mail::assertSent(Assigned::class, fn ($m) => $m->hasTo('agent@example.org'));
    }

    public function test_tell_assignee_logs_a_failure_and_does_not_throw(): void
    {
        Log::spy();
        $this->mailFailsFor(['agent@example.org' => new RuntimeException('down')]);
        $staff = User::factory()->create(['email' => 'agent@example.org']);

        $this->mailer()->tellAssignee($this->enquiry(), $staff, null);

        $this->assertFailureLogged(RuntimeException::class);
    }

    public function test_tell_staff_emails_the_assignee_first(): void
    {
        $staff = User::factory()->create(['email' => 'agent@example.org']);
        $enquiry = $this->enquiry(['assigned_to' => $staff->id]);

        $this->mailer()->tellStaff($enquiry, $this->reply($enquiry, 'person'));

        Mail::assertSent(PersonReplied::class, 1);
        Mail::assertSent(PersonReplied::class, fn ($m) => $m->hasTo('agent@example.org'));
    }

    public function test_tell_staff_without_an_assignee_emails_the_routed_mailbox_or_nobody(): void
    {
        $enquiry = $this->enquiry();
        $this->mailer()->tellStaff($enquiry, $this->reply($enquiry, 'person'));
        Mail::assertSent(PersonReplied::class, fn ($m) => $m->hasTo('tech@desk.example.org'));

        config(['support.general_to' => '']);
        $unrouted = $this->enquiry(['department' => 'other', 'routed_to' => 'other']);
        $this->mailer()->tellStaff($unrouted, $this->reply($unrouted, 'person'));
        Mail::assertSent(PersonReplied::class, 1);
    }

    public function test_tell_staff_logs_a_failure_and_does_not_throw(): void
    {
        Log::spy();
        $this->mailFailsFor(['tech@desk.example.org' => new RuntimeException('down')]);
        $enquiry = $this->enquiry();

        $this->mailer()->tellStaff($enquiry, $this->reply($enquiry, 'person'));

        $this->assertFailureLogged(RuntimeException::class);
    }

    public function test_an_enquiry_left_without_a_mailbox_goes_once_a_mailbox_is_set(): void
    {
        config(['support.general_to' => '']);
        $enquiry = $this->enquiry(['department' => 'other', 'routed_to' => 'other']);
        $this->mailer()->deliver($enquiry);
        $this->assertSame('unrouted', $enquiry->fresh()->department_mail);

        $this->artisan('support:retry-mail')->assertSuccessful();
        Mail::assertNotSent(EnquiryReceived::class);

        config(['support.general_to' => 'general@desk.example.org']);
        $this->artisan('support:retry-mail')->assertSuccessful();

        Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo('general@desk.example.org'));
        Mail::assertSent(EnquiryConfirmation::class, 1);
        $this->assertSame('sent', $enquiry->fresh()->department_mail);
    }
}
