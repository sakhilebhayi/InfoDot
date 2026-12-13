<?php

namespace Tests\Feature\CommandsActions;

use App\Mail\JourneyMail;
use App\Models\EmailSuppression;
use App\Models\JourneyEmail;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Refactoring Phase 5d: pins journey:mail-check as it is today: the readiness table row by row, each warning word for word, the exit
 * code with and without problems, and the --send-to sample (who it goes to, its subject, the unsubscribe link, and the failure line).
 */
class JourneyMailCheckPinTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = ['Check', 'Value'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow('2026-12-10 10:00:00');
        Mail::fake();
    }

    /** A host that would really send: smtp to a named server from a real address. */
    private function readyHost(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.infodot-mail.co.za', 'mail.from.address' => 'no-reply@infodot.co.za']);
    }

    private function unconfirmedNewcomer(): User
    {
        $user = User::factory()->unverified()->create(['created_at' => now()->subHours(25), 'last_active_at' => now()]);
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => true]);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user->fresh();
    }

    public function test_the_test_host_shows_the_full_table_two_warnings_and_fails(): void
    {
        config(['journey_mail.enabled' => false]);

        $this->artisan('journey:mail-check')
            ->expectsTable(self::HEADERS, [
                ['Journey emails switched on', 'no (JOURNEY_MAIL_ENABLED)'],
                ['Mailer', 'array / array'],
                ['From', 'noreply@infodot.test'],
                ['Addresses suppressed', 0],
                ['People opted out', 0],
                ['Due on the first run', '0 (cap 60 per run)'],
                ['...by sequence', 'none'],
            ])
            ->expectsOutput("Mailer is 'array': nothing would leave the server.")
            ->expectsOutput("From address 'noreply@infodot.test' does not look like a real sending address.")
            ->assertExitCode(1);

        Mail::assertNothingSent();
    }

    public function test_a_ready_host_with_people_due_lists_them_by_sequence_and_succeeds(): void
    {
        $this->readyHost();
        config(['journey_mail.enabled' => true]);
        $this->unconfirmedNewcomer();
        $this->unconfirmedNewcomer();
        User::factory()->create(['journey_emails_off_at' => now()]);
        EmailSuppression::create(['email' => 'bounced@infodot.co.za', 'reason' => 'bounce']);

        $this->artisan('journey:mail-check')
            ->expectsTable(self::HEADERS, [
                ['Journey emails switched on', 'yes'],
                ['Mailer', 'smtp / smtp / smtp.infodot-mail.co.za'],
                ['From', 'no-reply@infodot.co.za'],
                ['Addresses suppressed', 1],
                ['People opted out', 1],
                ['Due on the first run', '2 (cap 60 per run)'],
                ['...by sequence', 'verify: 2'],
            ])
            ->doesntExpectOutputToContain('does not look like')
            ->doesntExpectOutputToContain('nothing would leave')
            ->assertExitCode(0);

        Mail::assertNothingSent();
        $this->assertSame(0, JourneyEmail::count(), 'The check records nothing.');
    }

    public function test_the_dry_count_runs_even_while_the_emails_are_switched_off_and_respects_the_cap(): void
    {
        $this->readyHost();
        config(['journey_mail.enabled' => false, 'journey_mail.per_run' => 1]);
        $this->unconfirmedNewcomer();
        $this->unconfirmedNewcomer();

        $this->artisan('journey:mail-check')
            ->expectsTable(self::HEADERS, [
                ['Journey emails switched on', 'no (JOURNEY_MAIL_ENABLED)'],
                ['Mailer', 'smtp / smtp / smtp.infodot-mail.co.za'],
                ['From', 'no-reply@infodot.co.za'],
                ['Addresses suppressed', 0],
                ['People opted out', 0],
                ['Due on the first run', '1 (cap 1 per run)'],
                ['...by sequence', 'verify: 1'],
            ])
            ->assertExitCode(0);
    }

    public function test_an_smtp_host_that_is_not_a_real_server_is_warned_about(): void
    {
        foreach (['mailpit', 'localhost', '127.0.0.1'] as $host) {
            config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => $host, 'mail.from.address' => 'no-reply@infodot.co.za']);

            $this->artisan('journey:mail-check')
                ->expectsOutput("SMTP host is '$host': set MAIL_HOST to the real mail server.")
                ->assertExitCode(1);
        }
    }

    public function test_an_empty_smtp_host_is_warned_about_and_left_out_of_the_mailer_line(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '', 'mail.from.address' => 'no-reply@infodot.co.za']);

        $this->artisan('journey:mail-check')
            ->expectsOutputToContain('smtp / smtp')
            ->expectsOutput("SMTP host is '': set MAIL_HOST to the real mail server.")
            ->assertExitCode(1);
    }

    public function test_the_log_mailer_is_warned_about(): void
    {
        config(['mail.default' => 'log', 'mail.from.address' => 'no-reply@infodot.co.za']);

        $this->artisan('journey:mail-check')
            ->expectsOutput("Mailer is 'log': nothing would leave the server.")
            ->assertExitCode(1);
    }

    public function test_from_addresses_that_do_not_look_real_are_warned_about(): void
    {
        foreach (['', 'hello@example.com', 'someone@shop.test'] as $from) {
            config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.infodot-mail.co.za', 'mail.from.address' => $from]);

            $this->artisan('journey:mail-check')
                ->expectsOutput("From address '$from' does not look like a real sending address.")
                ->assertExitCode(1);
        }
    }

    public function test_every_reserved_placeholder_domain_is_warned_about_and_a_real_one_that_merely_ends_alike_is_not(): void
    {
        // The names set aside for examples and tests (RFC 2606 and RFC 6761): no mail sent from them reaches anyone.
        foreach (['hello@example.org', 'hello@example.net', 'hello@mail.example.com', 'hello@shop.example', 'hello@shop.invalid', 'hello@box.localhost', 'not-an-address'] as $from) {
            config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.infodot-mail.co.za', 'mail.from.address' => $from]);

            $this->artisan('journey:mail-check')
                ->expectsOutput("From address '$from' does not look like a real sending address.")
                ->assertExitCode(1);
        }

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.infodot-mail.co.za', 'mail.from.address' => 'hello@myexample.com']);
        $this->artisan('journey:mail-check')
            ->doesntExpectOutput("From address 'hello@myexample.com' does not look like a real sending address.")
            ->assertExitCode(0);
    }

    public function test_an_invalid_sample_address_is_refused_and_nothing_is_sent(): void
    {
        $this->readyHost();

        $this->artisan('journey:mail-check', ['--send-to' => 'not-an-address'])
            ->expectsOutput('That is not a valid email address.')
            ->assertExitCode(1);

        Mail::assertNothingSent();
    }

    public function test_a_blank_sample_address_is_ignored(): void
    {
        $this->readyHost();

        $this->artisan('journey:mail-check', ['--send-to' => '   '])
            ->doesntExpectOutputToContain('Sample')
            ->doesntExpectOutputToContain('not a valid email')
            ->assertExitCode(0);

        Mail::assertNothingSent();
    }

    public function test_a_sample_to_an_unknown_address_has_the_test_subject_and_no_unsubscribe_link(): void
    {
        $this->readyHost();

        $this->artisan('journey:mail-check', ['--send-to' => ' owner@infodot.co.za '])
            ->expectsOutput('Sample handed to the mailer for owner@infodot.co.za. Check the inbox and spam folder, and that the unsubscribe link works.')
            ->assertExitCode(0);

        Mail::assertSent(JourneyMail::class, 1);
        Mail::assertSent(JourneyMail::class, function (JourneyMail $mail) {
            return $mail->hasTo('owner@infodot.co.za')
                && $mail->recipient->exists === false
                && $mail->recipient->name === 'there'
                && $mail->copy === [
                    'subject' => '[Test] Your business deserves a place to grow',
                    'heading' => 'Give your business a home on InfoDot',
                    'lines' => ['A business profile is how customers, partners and InfoDot know who you are. A name and a sentence about what you do is enough to start.'],
                    'action' => 'Continue setting up',
                ]
                && $mail->url === route('dashboard')
                && $mail->unsubscribeUrl === null;
        });
        $this->assertSame(0, JourneyEmail::count());
    }

    public function test_a_sample_to_an_existing_account_carries_a_signed_unsubscribe_link(): void
    {
        $this->readyHost();
        $user = User::factory()->create(['email' => 'member@infodot.co.za']);

        $this->artisan('journey:mail-check', ['--send-to' => 'member@infodot.co.za'])->assertExitCode(0);

        Mail::assertSent(JourneyMail::class, fn (JourneyMail $mail) => $mail->recipient->is($user)
            && is_string($mail->unsubscribeUrl)
            && str_contains($mail->unsubscribeUrl, 'signature='));
    }

    public function test_a_sample_is_still_sent_when_there_are_problems_but_the_exit_code_stays_a_failure(): void
    {
        $this->artisan('journey:mail-check', ['--send-to' => 'owner@infodot.co.za'])
            ->expectsOutputToContain('Sample handed to the mailer for owner@infodot.co.za.')
            ->assertExitCode(1);

        Mail::assertSent(JourneyMail::class, 1);
    }

    public function test_a_failed_sample_names_the_exception_and_cuts_the_message_at_two_hundred_characters(): void
    {
        $this->readyHost();
        $message = str_repeat('x', 250);
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException($message));

        $this->artisan('journey:mail-check', ['--send-to' => 'owner@infodot.co.za'])
            ->expectsOutput('Sample failed: RuntimeException '.str_repeat('x', 200))
            ->doesntExpectOutputToContain('Sample handed')
            ->assertExitCode(1);
    }
}
