<?php

namespace Tests\Feature\Phase5g;

use App\Mail\Support\EnquiryConfirmation;
use App\Mail\Support\EnquiryReceived;
use App\Models\SupportEnquiry;
use App\Models\User;
use App\Models\UserNotice;
use App\Rules\DeliverableEmailDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Refactoring Phase 5g: pins ContactController::store() as it is today: every validation rule and custom message, the repeated token,
 * too-quick and too-many-links refusals, the per-email hourly limit (its key and what counts a hit), attachment problems, the ten-minute
 * duplicate check, a good submission (one enquiry, mail, the in-app notice, the toast, the signed thank-you link) and the order of the checks.
 */
class ContactStorePinTest extends TestCase
{
    use RefreshDatabase;

    private const TOO_QUICK = 'That was sent too quickly after the page opened, so it looked automatic. Wait a few seconds and send it again.';

    private const TOO_MANY_LINKS = 'That message has more than four links. Remove some and send it again.';

    private const LIMITED = 'You have sent several messages in the last hour. We have them, so there is no need to send more. Wait a while, or add to an enquiry you already have.';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Storage::fake('local');
        $this->withoutMiddleware(ThrottleRequests::class);
        config([
            'support.general_to' => 'general@desk.example.org',
            'support.departments.technical.to' => 'tech@desk.example.org',
            'support.limits.min_fill_seconds' => 3,
            'support.limits.per_email_per_hour' => 3,
        ]);
        $this->freezeSecond();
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

    private function send(array $data): TestResponse
    {
        return $this->from('/contact')->post('/contact-send', $data);
    }

    private function thanksUrl(SupportEnquiry $enquiry): string
    {
        return URL::temporarySignedRoute('contact.thanks', now()->addHours(2), ['reference' => $enquiry->reference]);
    }

    private function limiterKey(string $email): string
    {
        return 'support-email:'.sha1(mb_strtolower($email));
    }

    private function fillLimiter(string $email): void
    {
        foreach (range(1, 3) as $i) {
            RateLimiter::hit($this->limiterKey($email), 3600);
        }
    }

    private function disguisedFile(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('payload.png', '<?php echo "owned"; ?>');
    }

    private function staff(): User
    {
        $user = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $user->forceFill(['is_platform_admin' => true, 'two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_required_fields_have_their_custom_messages_word_for_word(): void
    {
        $this->send(['submission_token' => (string) Str::uuid(), 'started' => 'x'])->assertRedirect('/contact')->assertSessionHasErrors([
            'name' => 'Tell us your name, so we know who to reply to.',
            'email' => 'Enter the email address we should reply to.',
            'department' => 'Choose who you would like to contact.',
            'message' => 'Write your message so we know how to help.',
        ]);

        $this->send(['name' => 'Thandi'])->assertSessionHasErrors(['submission_token', 'started']);
        $this->assertSame(0, SupportEnquiry::count());
    }

    public function test_format_and_limit_failures_with_custom_messages_word_for_word(): void
    {
        $this->send($this->form(['email' => 'not-an-email']))->assertSessionHasErrors(['email' => 'That email address does not look right. Check it and try again.']);
        $this->send($this->form(['department' => 'attacker@evil.example']))->assertSessionHasErrors(['department' => 'Choose someone from the list.']);
        $this->send($this->form(['platform' => 'not-a-platform']))->assertSessionHasErrors(['platform' => 'Choose a platform from the list, or leave it empty.']);
        $this->send($this->form(['message' => 'too short']))->assertSessionHasErrors(['message' => 'Add a little more detail so we can help: at least 10 characters.']);
        $this->send($this->form(['message' => str_repeat('a', 5001)]))->assertSessionHasErrors(['message' => 'That message is too long. Keep it under 5,000 characters, or attach a file for the rest.']);

        $this->assertSame(0, SupportEnquiry::count());
    }

    public function test_the_other_rules_refuse_on_their_own_fields(): void
    {
        $cases = [
            'name' => ['name' => 'T'],
            'name ' => ['name' => str_repeat('n', 121)],
            'email' => ['email' => str_repeat('a', 180).'@example.org'],
            'business_name' => ['business_name' => str_repeat('b', 121)],
            'account_email' => ['account_email' => 'not-an-email'],
            'account_email ' => ['account_email' => str_repeat('a', 180).'@example.org'],
            'subject' => ['subject' => str_repeat('s', 151)],
            'submission_token' => ['submission_token' => 'not-a-uuid'],
            'attachments' => ['attachments' => array_map(fn ($i) => UploadedFile::fake()->create("f{$i}.txt", 1, 'text/plain'), range(1, 4))],
            'website' => ['website' => 'x'],
        ];

        foreach ($cases as $field => $over) {
            $this->send($this->form($over))->assertSessionHasErrors(trim($field));
        }

        $this->send($this->form(['message' => str_repeat('a', 5000), 'name' => 'Th', 'subject' => str_repeat('s', 150), 'website' => '']))->assertSessionHasNoErrors();
        $this->assertSame(1, SupportEnquiry::count(), 'only the one at every limit was saved');
    }

    public function test_a_reserved_email_domain_gets_the_deliverable_message_when_the_block_is_on(): void
    {
        config(['auth.block_reserved_email_domains' => true]);

        $this->send($this->form(['email' => 'thandi@example.com']))->assertSessionHasErrors(['email' => DeliverableEmailDomain::MESSAGE]);
        $this->assertSame(0, SupportEnquiry::count());
    }

    public function test_a_repeated_submission_token_redirects_to_the_existing_thanks_page_and_creates_nothing(): void
    {
        $data = $this->form();
        $this->send($data);
        $enquiry = SupportEnquiry::sole();
        Mail::fake();

        $this->send($data)->assertRedirect($this->thanksUrl($enquiry))->assertSessionHasNoErrors();

        $this->assertSame(1, SupportEnquiry::count());
        Mail::assertNothingSent();
        $this->assertSame(1, RateLimiter::attempts($this->limiterKey('thandi@example.org')), 'a repeated token does not count a hit');
    }

    public function test_too_quick_is_refused_with_input_kept(): void
    {
        $this->send($this->form(['started' => Crypt::encryptString((string) (now()->timestamp - 2))]))
            ->assertRedirect('/contact')->assertSessionHasErrors(['message' => self::TOO_QUICK])->assertSessionHasInput('name', 'Thandi Nkosi');
        $this->send($this->form(['started' => 'not encrypted']))->assertSessionHasErrors(['message' => self::TOO_QUICK]);
        $this->assertSame(0, SupportEnquiry::count());
        $this->assertSame(0, RateLimiter::attempts($this->limiterKey('thandi@example.org')), 'a refused message does not count a hit');

        $this->send($this->form(['started' => Crypt::encryptString((string) (now()->timestamp - 3))]))->assertSessionHasNoErrors();
        $this->assertSame(1, SupportEnquiry::count(), 'exactly the minimum seconds is accepted');
    }

    public function test_more_than_four_links_is_refused_with_input_kept(): void
    {
        $five = 'see http://a.example HTTPS://b.example https://c.example http://d.example http://e.example';
        $this->send($this->form(['message' => $five]))
            ->assertRedirect('/contact')->assertSessionHasErrors(['message' => self::TOO_MANY_LINKS])->assertSessionHasInput('message', $five);
        $this->assertSame(0, SupportEnquiry::count());

        $this->send($this->form(['message' => 'see http://a.example HTTPS://b.example https://c.example http://d.example']))->assertSessionHasNoErrors();
        $this->assertSame(1, SupportEnquiry::count(), 'four links are allowed');
    }

    public function test_the_hourly_limit_per_email_its_lower_cased_key_and_what_counts_a_hit(): void
    {
        $this->send($this->form(['email' => 'Thandi@Example.ORG', 'message' => 'First message about the invoices']))->assertSessionHasNoErrors();
        $this->assertSame(1, RateLimiter::attempts($this->limiterKey('thandi@example.org')));
        $this->assertSame(0, RateLimiter::attempts('support-email:'.sha1('Thandi@Example.ORG')));

        $this->send($this->form(['message' => 'Second message about the invoices']))->assertSessionHasNoErrors();
        $this->send($this->form(['email' => 'THANDI@example.org', 'message' => 'Third message about the invoices']))->assertSessionHasNoErrors();
        $this->assertSame(3, RateLimiter::attempts($this->limiterKey('thandi@example.org')));

        $this->send($this->form(['message' => 'Fourth message about the invoices']))
            ->assertRedirect('/contact')->assertSessionHasErrors(['message' => self::LIMITED])->assertSessionHasInput('message', 'Fourth message about the invoices');
        $this->assertSame(3, SupportEnquiry::count());
        $this->assertSame(3, RateLimiter::attempts($this->limiterKey('thandi@example.org')), 'a limited message does not count a hit');

        $this->send($this->form(['email' => 'someone@example.org']))->assertSessionHasNoErrors();
        $this->assertSame(4, SupportEnquiry::count(), 'another address has its own limit');
    }

    public function test_an_attachment_problem_goes_to_the_attachments_error(): void
    {
        $this->send($this->form(['attachments' => [$this->disguisedFile()]]))
            ->assertRedirect('/contact')
            ->assertSessionHasErrors(['attachments' => 'payload.png is not a kind of file we accept. Use a picture (PNG, JPG, WebP), a PDF or a plain text file.'])
            ->assertSessionHasInput('name', 'Thandi Nkosi');

        $this->assertSame(0, SupportEnquiry::count());
        $this->assertSame(0, RateLimiter::attempts($this->limiterKey('thandi@example.org')));
    }

    public function test_the_same_email_and_message_within_ten_minutes_goes_to_that_thanks_page_and_at_eleven_does_not(): void
    {
        $this->send($this->form());
        $first = SupportEnquiry::sole();
        Mail::fake();

        $this->travel(9)->minutes();
        $this->send($this->form(['email' => 'THANDI@example.org', 'message' => mb_strtoupper($first->message)]))
            ->assertRedirect($this->thanksUrl($first))->assertSessionHasNoErrors();
        $this->assertSame(1, SupportEnquiry::count());
        Mail::assertNothingSent();
        $this->assertSame(1, RateLimiter::attempts($this->limiterKey('thandi@example.org')), 'a duplicate does not count a hit');

        $this->travel(2)->minutes();
        $this->send($this->form())->assertSessionHasNoErrors();
        $this->assertSame(2, SupportEnquiry::count(), 'eleven minutes later the same words make a new enquiry');
        $this->assertSame(2, RateLimiter::attempts($this->limiterKey('thandi@example.org')));
    }

    public function test_a_good_submission_saves_mails_notifies_flashes_and_redirects_to_the_signed_thanks_page(): void
    {
        $me = User::factory()->withPersonalTeam()->create(['email' => 'thandi@example.org', 'email_verified_at' => now()]);
        $staff = $this->staff();

        $response = $this->send($this->form(['email' => 'Thandi@Example.org', 'subject' => 'Blank invoice page']));

        $enquiry = SupportEnquiry::sole();
        $this->assertSame('thandi@example.org', $enquiry->email);
        $response->assertRedirect($this->thanksUrl($enquiry))->assertSessionHasNoErrors();
        $this->assertStringContainsString('/contact/thanks/'.$enquiry->reference.'?expires=', (string) $response->headers->get('Location'));
        $this->assertStringContainsString('&signature=', (string) $response->headers->get('Location'));

        $response->assertSessionHas('toast', ['text' => 'Your message was sent. Your reference is '.$enquiry->reference.'.', 'tone' => 'ok', 'label' => 'Sent']);

        Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo('tech@desk.example.org'));
        Mail::assertSent(EnquiryConfirmation::class, fn ($m) => $m->hasTo('thandi@example.org'));
        $this->assertSame('sent', $enquiry->fresh()->department_mail);

        $this->assertSame(1, UserNotice::where('user_id', $me->id)->where('kind', UserNotice::SUPPORT_RECEIVED)->count());
        $this->assertSame(1, UserNotice::where('user_id', $staff->id)->where('kind', UserNotice::SUPPORT_NEW)->count());
        $this->assertSame(1, RateLimiter::attempts($this->limiterKey('thandi@example.org')));
    }

    public function test_a_repeated_token_is_checked_before_too_quick_and_links_and_the_limit(): void
    {
        $data = $this->form();
        $this->send($data);
        $enquiry = SupportEnquiry::sole();
        $this->fillLimiter('thandi@example.org');

        $this->send(['started' => 'not encrypted', 'message' => str_repeat('http://x.example ', 5)] + $data)
            ->assertRedirect($this->thanksUrl($enquiry))->assertSessionHasNoErrors();
        $this->assertSame(1, SupportEnquiry::count());
    }

    public function test_too_quick_is_checked_before_the_hourly_limit(): void
    {
        $this->fillLimiter('thandi@example.org');

        $this->send($this->form(['started' => 'not encrypted']))->assertSessionHasErrors(['message' => self::TOO_QUICK]);
        $this->send($this->form(['message' => str_repeat('http://x.example ', 5)]))->assertSessionHasErrors(['message' => self::TOO_MANY_LINKS]);
        $this->send($this->form())->assertSessionHasErrors(['message' => self::LIMITED]);
    }

    public function test_the_hourly_limit_is_checked_before_attachments(): void
    {
        $this->fillLimiter('thandi@example.org');

        $this->send($this->form(['attachments' => [$this->disguisedFile()]]))
            ->assertSessionHasErrors(['message' => self::LIMITED])->assertSessionDoesntHaveErrors('attachments');
    }

    public function test_attachments_are_checked_before_the_duplicate(): void
    {
        $this->send($this->form());
        $this->assertSame(1, SupportEnquiry::count());

        $this->send($this->form(['attachments' => [$this->disguisedFile()]]))
            ->assertRedirect('/contact')->assertSessionHasErrors('attachments');
        $this->assertSame(1, SupportEnquiry::count());
    }

    public function test_the_length_and_format_limits_are_in_plain_words(): void
    {
        $expected = [
            'name' => [['name' => 'T'], 'Enter your name: at least 2 characters.'],
            'name ' => [['name' => str_repeat('n', 121)], 'Keep your name under 120 characters.'],
            'email' => [['email' => str_repeat('a', 180).'@example.org'], 'That email address is too long: 190 characters at most.'],
            'business_name' => [['business_name' => str_repeat('b', 121)], 'Keep the business name under 120 characters.'],
            'account_email' => [['account_email' => 'not-an-email'], 'The account email address does not look right. Check it, or leave it empty.'],
            'account_email ' => [['account_email' => str_repeat('a', 180).'@example.org'], 'That account email address is too long: 190 characters at most.'],
            'subject' => [['subject' => str_repeat('s', 151)], 'Keep the subject under 150 characters.'],
        ];

        foreach ($expected as $field => [$over, $message]) {
            $this->send($this->form($over))->assertSessionHasErrors([trim($field) => $message]);
        }
    }
}
