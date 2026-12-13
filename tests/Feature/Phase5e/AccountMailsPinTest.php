<?php

namespace Tests\Feature\Phase5e;

use App\Mail\AccountClosed;
use App\Mail\LicenceNotice;
use App\Mail\SecurityNotice;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Refactoring Phase 5e: pins the AccountClosed and SecurityNotice mailables as they are today: subject, view, every variable the view gets,
 * queue settings, the failure log line and the rendered text word for word for each kind and branch.
 */
class AccountMailsPinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
    }

    /** The rendered message as plain words, from the greeting to the line before the shared footer. */
    private function bodyOf(string $html): string
    {
        $html = (string) preg_replace('~<(style|head)[^>]*>.*?</\1>~s', '', $html);
        $flat = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));
        $start = strpos($flat, 'Hello');
        $end = strpos($flat, ' ©');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);

        return substr($flat, $start, $end - $start);
    }

    private function person(array $values = []): User
    {
        return User::factory()->create($values + ['name' => 'Zodwa Dlamini', 'email_verified_at' => now()]);
    }

    public function test_account_closed_subject_view_queue_settings_and_data(): void
    {
        $mail = new AccountClosed('Zodwa Dlamini', '12 December 2026 at 10:00');

        $this->assertInstanceOf(ShouldQueue::class, $mail);
        $this->assertSame(3, $mail->tries);
        $this->assertSame([60, 300], $mail->backoff());
        $this->assertSame('Your InfoDot account was deleted', $mail->envelope()->subject);

        $content = $mail->content();
        $this->assertSame('emails.account-closed', $content->markdown);
        $this->assertSame(['name' => 'Zodwa Dlamini', 'at' => '12 December 2026 at 10:00', 'contactUrl' => route('contact')], $content->with);

        config(['app.name' => 'Other']);
        $this->assertSame('Your Other account was deleted', $mail->envelope()->subject);
    }

    public function test_account_closed_shows_the_cleaned_name_in_the_email(): void
    {
        $mail = new AccountClosed('Zodwa <b>Dl</b> *star*', 'when');

        $this->assertSame('Zodwa Dl star', $mail->content()->with['name']);
        $this->assertSame('', (new AccountClosed('<i></i>', 'when'))->content()->with['name']);

        $html = $mail->render();
        $this->assertSame('Zodwa Dl star', $mail->buildViewData()['name']);
        $this->assertStringContainsString('Hello Zodwa Dl star,', $html);
        $this->assertStringNotContainsString('&lt;b&gt;', $html);
    }

    public function test_account_closed_renders_word_for_word(): void
    {
        $expected = 'Hello Zodwa Dlamini, Your InfoDot account was deleted on 12 December 2026 at 10:00. Your profile, your sign-in and the companies you owned'
            .' alone are gone, and you were signed out of InfoDot and every Dot platform. If you did not ask for this, contact us straight away and say which'
            .' address the account used. Contact InfoDot If the button does not work, copy this link into your browser:http://localhost/contact You get this'
            .' message because it confirms a change to your account. It is the last one we send to this address.';

        $this->assertSame($expected, $this->bodyOf((new AccountClosed('Zodwa Dlamini', '12 December 2026 at 10:00'))->render()));
        $this->assertStringStartsWith('Hello, Your InfoDot account was deleted on x.', $this->bodyOf((new AccountClosed('', 'x'))->render()));
    }

    public function test_account_closed_failure_logs_at_error_level(): void
    {
        Log::spy();

        (new AccountClosed('A', 'B'))->failed(new RuntimeException('boom'));

        Log::shouldHaveReceived('error')->once()->with('account.mail_failed', ['category' => 'mail', 'mail' => AccountClosed::class, 'exception' => RuntimeException::class]);
    }

    public function test_security_notice_constants_and_queue_settings(): void
    {
        $this->assertSame('password_changed', SecurityNotice::PASSWORD_CHANGED);
        $this->assertSame('two_factor_on', SecurityNotice::TWO_FACTOR_ON);
        $this->assertSame('two_factor_off', SecurityNotice::TWO_FACTOR_OFF);
        $this->assertSame('new_sign_in', SecurityNotice::NEW_SIGN_IN);
        $this->assertSame('suspended', SecurityNotice::SUSPENDED);
        $this->assertSame('restored', SecurityNotice::RESTORED);
        $this->assertSame('password_change_refused', SecurityNotice::PASSWORD_CHANGE_REFUSED);
        $this->assertSame('recovery_codes', SecurityNotice::RECOVERY_CODES);
        $this->assertSame('other_browsers', SecurityNotice::OTHER_BROWSERS);

        $mail = new SecurityNotice(SecurityNotice::PASSWORD_CHANGED, $this->person(), 'AT');
        $this->assertSame(3, $mail->tries);
        $this->assertTrue($mail->deleteWhenMissingModels);
        $this->assertSame([60, 300], $mail->backoff());
        $this->assertSame('', $mail->detail);
        $this->assertSame('emails.security-notice', $mail->content()->markdown);
    }

    public function test_security_notice_subject_for_every_kind(): void
    {
        $person = $this->person();
        $subjects = [
            SecurityNotice::PASSWORD_CHANGED => 'Your InfoDot password was changed',
            SecurityNotice::TWO_FACTOR_ON => 'Two-factor sign-in was turned on for your InfoDot account',
            SecurityNotice::TWO_FACTOR_OFF => 'Two-factor sign-in was turned off for your InfoDot account',
            SecurityNotice::NEW_SIGN_IN => 'A new sign-in to your InfoDot account',
            SecurityNotice::SUSPENDED => 'Your InfoDot account has been suspended',
            SecurityNotice::RESTORED => 'Your InfoDot account is open again',
            SecurityNotice::PASSWORD_CHANGE_REFUSED => 'Someone tried to change your InfoDot password',
            SecurityNotice::RECOVERY_CODES => 'New two-factor recovery codes were made for your InfoDot account',
            SecurityNotice::OTHER_BROWSERS => 'Your other browsers were signed out of InfoDot',
        ];

        foreach ($subjects as $kind => $subject) {
            $this->assertSame($subject, (new SecurityNotice($kind, $person, 'AT'))->envelope()->subject, $kind);
        }
    }

    /** Defect fix: a kind the mail does not know is refused, instead of being sent as "two-factor sign-in was turned off". */
    public function test_an_unknown_security_notice_kind_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SecurityNotice('unknown_kind', $this->person(), 'AT');
    }

    public function test_security_notice_view_data_for_every_kind(): void
    {
        $person = $this->person();
        $rows = [
            SecurityNotice::PASSWORD_CHANGED => ['The password for your account was changed', '', true],
            SecurityNotice::TWO_FACTOR_ON => ['Two-factor sign-in was turned on for your account', '', false],
            SecurityNotice::TWO_FACTOR_OFF => ['Two-factor sign-in was turned off for your account', '', false],
            SecurityNotice::NEW_SIGN_IN => ['Someone signed in to your account from Chrome on Windows', '', false],
            SecurityNotice::SUSPENDED => ['Your account was suspended by InfoDot', 'Chrome on Windows', false],
            SecurityNotice::RESTORED => ['Your account was opened again by InfoDot', 'Chrome on Windows', false],
            SecurityNotice::PASSWORD_CHANGE_REFUSED => ['Someone signed in as you tried to change your password but did not know the current one', '', true],
            SecurityNotice::RECOVERY_CODES => ['New two-factor recovery codes were made for your account', '', false],
            SecurityNotice::OTHER_BROWSERS => ['Your account was signed out of every other browser', '', false],
        ];

        foreach ($rows as $kind => [$what, $reason, $wasPassword]) {
            $this->assertSame([
                'name' => 'Zodwa Dlamini', 'what' => $what, 'kind' => $kind, 'reason' => $reason, 'at' => 'AT',
                'resetUrl' => route('password.request'), 'wasPassword' => $wasPassword,
            ], (new SecurityNotice($kind, $person, 'AT', 'Chrome on Windows'))->content()->with, $kind);
        }
    }

    public function test_security_notice_name_detail_and_reason_cleaning(): void
    {
        $unconfirmed = $this->person(['email_verified_at' => null]);
        $this->assertSame('', (new SecurityNotice(SecurityNotice::PASSWORD_CHANGED, $unconfirmed, 'AT'))->content()->with['name']);

        $odd = $this->person(['name' => 'Zodwa *Dl* [x](y)']);
        $this->assertSame('Zodwa Dl xy', (new SecurityNotice(SecurityNotice::PASSWORD_CHANGED, $odd, 'AT'))->content()->with['name']);

        $this->assertSame('Someone signed in to your account from a new browser', (new SecurityNotice(SecurityNotice::NEW_SIGN_IN, $odd, 'AT'))->content()->with['what']);
        $this->assertSame('Someone signed in to your account from a new browser', (new SecurityNotice(SecurityNotice::NEW_SIGN_IN, $odd, 'AT', '<b></b>'))->content()->with['what']);

        $long = str_repeat('a', 500);
        $this->assertSame(str_repeat('a', 400), (new SecurityNotice(SecurityNotice::SUSPENDED, $odd, 'AT', $long))->content()->with['reason']);
        $this->assertSame(str_repeat('a', 80), mb_substr((new SecurityNotice(SecurityNotice::NEW_SIGN_IN, $odd, 'AT', $long))->content()->with['what'], 39));
        $this->assertSame("see www.\u{200B}x.com", (new SecurityNotice(SecurityNotice::RESTORED, $odd, 'AT', 'see www.x.com'))->content()->with['reason']);
    }

    public function test_security_notice_password_kinds_render_word_for_word(): void
    {
        $person = $this->person();
        $tail = ' on AT. If this was you, there is nothing more to do. If it was not you, someone else may have your password. Reset it now, and every device'
            .' that was signed in will be signed out: Reset your password If the button does not work, copy this link into your browser:http://localhost/forgot-password'
            .' You get this message because it protects your account, so it cannot be switched off.';

        $this->assertSame('Hello Zodwa Dlamini, The password for your account was changed'.$tail, $this->bodyOf((new SecurityNotice(SecurityNotice::PASSWORD_CHANGED, $person, 'AT'))->render()));
        $this->assertSame('Hello Zodwa Dlamini, Someone signed in as you tried to change your password but did not know the current one'.$tail, $this->bodyOf((new SecurityNotice(SecurityNotice::PASSWORD_CHANGE_REFUSED, $person, 'AT'))->render()));
        $this->assertSame('Hello Zodwa Dlamini, Someone signed in to your account from Detail x'.$tail, $this->bodyOf((new SecurityNotice(SecurityNotice::NEW_SIGN_IN, $person, 'AT', 'Detail [x]'))->render()));
        $this->assertSame('Hello Zodwa Dlamini, Your account was signed out of every other browser'.$tail, $this->bodyOf((new SecurityNotice(SecurityNotice::OTHER_BROWSERS, $person, 'AT'))->render()));
    }

    public function test_security_notice_other_kinds_render_word_for_word(): void
    {
        $person = $this->person();
        $tail = ' on AT. If this was you, there is nothing more to do. If it was not you, sign in, check your account settings and change your password.'
            .' You get this message because it protects your account, so it cannot be switched off.';

        $this->assertSame('Hello Zodwa Dlamini, Two-factor sign-in was turned on for your account'.$tail, $this->bodyOf((new SecurityNotice(SecurityNotice::TWO_FACTOR_ON, $person, 'AT'))->render()));
        $this->assertSame('Hello Zodwa Dlamini, Two-factor sign-in was turned off for your account'.$tail, $this->bodyOf((new SecurityNotice(SecurityNotice::TWO_FACTOR_OFF, $person, 'AT'))->render()));
        $this->assertSame('Hello Zodwa Dlamini, New two-factor recovery codes were made for your account'.str_replace('on AT.', 'on AT. The old codes no longer work.', $tail), $this->bodyOf((new SecurityNotice(SecurityNotice::RECOVERY_CODES, $person, 'AT'))->render()));

        $unconfirmed = $this->person(['email_verified_at' => null]);
        $this->assertSame('Hello, Two-factor sign-in was turned on for your account'.$tail, $this->bodyOf((new SecurityNotice(SecurityNotice::TWO_FACTOR_ON, $unconfirmed, 'AT'))->render()));
    }

    public function test_security_notice_suspended_renders_word_for_word_with_and_without_reason(): void
    {
        $person = $this->person();
        $head = 'Hello Zodwa Dlamini, Your account was suspended by InfoDot on AT. While it is suspended you cannot sign in to InfoDot or the Dot platforms.';
        $foot = ' If you think this is a mistake, reply through the contact page and say which account it is about. Contact InfoDot If the button does not work,'
            .' copy this link into your browser:http://localhost/contact You get this message because it protects your account, so it cannot be switched off.';

        $this->assertSame($head.' The reason given: Spam links'.$foot, $this->bodyOf((new SecurityNotice(SecurityNotice::SUSPENDED, $person, 'AT', 'Spam links'))->render()));
        $this->assertSame($head.$foot, $this->bodyOf((new SecurityNotice(SecurityNotice::SUSPENDED, $person, 'AT'))->render()));
    }

    public function test_security_notice_restored_renders_word_for_word_with_and_without_note(): void
    {
        $person = $this->person();
        $head = 'Hello Zodwa Dlamini, Your account was opened again by InfoDot on AT. You can sign in again as before.';
        $foot = ' You get this message because it protects your account, so it cannot be switched off.';

        $this->assertSame($head.' The note given: Checked'.$foot, $this->bodyOf((new SecurityNotice(SecurityNotice::RESTORED, $person, 'AT', 'Checked'))->render()));
        $this->assertSame($head.$foot, $this->bodyOf((new SecurityNotice(SecurityNotice::RESTORED, $person, 'AT'))->render()));
    }

    public function test_security_notice_failure_logs_at_error_level(): void
    {
        Log::spy();

        (new SecurityNotice(SecurityNotice::PASSWORD_CHANGED, $this->person(), 'AT'))->failed(new RuntimeException('boom'));

        Log::shouldHaveReceived('error')->once()->with('account.mail_failed', ['category' => 'mail', 'mail' => SecurityNotice::class, 'exception' => RuntimeException::class]);
    }

    public function test_the_recovery_codes_notice_gives_the_date_before_saying_the_old_codes_stopped(): void
    {
        $html = (new SecurityNotice(SecurityNotice::RECOVERY_CODES, $this->person(), '12 December 2026, 10:00'))->render();

        $this->assertStringContainsString('New two-factor recovery codes were made for your account on 12 December 2026, 10:00. The old codes no longer work.', $this->bodyOf($html));
        $this->assertStringNotContainsString('stopped working on', $html);
    }

    public function test_emails_that_cannot_be_switched_off_do_not_offer_to_manage_notifications(): void
    {
        foreach ([
            (new SecurityNotice(SecurityNotice::PASSWORD_CHANGED, $this->person(), 'when'))->render(),
            (new AccountClosed('Zodwa Dlamini', 'when'))->render(),
        ] as $html) {
            $this->assertStringNotContainsString('Manage your notifications', $html);
            $this->assertStringNotContainsString(route('notices.preferences'), $html);
            $this->assertStringContainsString('All rights reserved.', $html, 'the rest of the footer stays');
        }

        // An email people can switch off still offers the link.
        $html = (new LicenceNotice('A licence payment failed', ['One line.'], Team::factory()->create(), $this->person()))->render();
        $this->assertStringContainsString('Manage your notifications', $html);
        $this->assertStringContainsString(route('notices.preferences'), $html);
    }
}
