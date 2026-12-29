<?php

namespace Tests\Feature\Terms;

use App\Mail\TermsChangedMail;
use App\Models\EmailSuppression;
use App\Models\Team;
use App\Models\TermsNotice;
use App\Models\User;
use App\Services\Terms\TermsNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Existing members hear about the new terms once, and the new version applies to each of them 14 days after their own email. */
class TermsNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 08:00:00');
    }

    private function member(string $email, string $joined = '2026-12-01 10:00:00', array $more = []): User
    {
        return User::factory()->create($more + ['email' => $email, 'email_verified_at' => now(), 'created_at' => $joined]);
    }

    public function test_without_an_option_it_only_counts(): void
    {
        Mail::fake();
        $this->member('one@business.co.za');

        $this->artisan('terms:notice')->expectsOutputToContain('1 member(s) would be emailed. Nothing was sent.')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, TermsNotice::count());
    }

    public function test_it_emails_each_existing_member_once_and_leaves_out_the_rest(): void
    {
        Mail::fake();
        $old = $this->member('old@business.co.za');
        $this->member('late@business.co.za', '2026-12-28 21:59:00');   // 23:59 on 28 December in South Africa
        $this->member('new@business.co.za', '2026-12-28 22:01:00');    // 00:01 on 29 December: joined under the new terms
        $this->member('unconfirmed@business.co.za', more: ['email_verified_at' => null]);
        $this->member('test@example.test');
        $this->member('bounced@business.co.za');
        EmailSuppression::create(['email' => 'bounced@business.co.za', 'reason' => 'bounced']);

        $this->artisan('terms:notice', ['--send' => true])->expectsOutputToContain('Sent: 2. Failed: 0. Still to do: 0.')->assertSuccessful();
        $this->artisan('terms:notice', ['--send' => true])->expectsOutputToContain('Sent: 0.')->assertSuccessful();

        Mail::assertSentCount(2);
        Mail::assertSent(TermsChangedMail::class, fn (TermsChangedMail $m) => $m->hasTo('old@business.co.za'));
        Mail::assertSent(TermsChangedMail::class, fn (TermsChangedMail $m) => $m->hasTo('late@business.co.za'));
        $this->assertSame('2027-01-19', TermsNotice::where('user_id', $old->id)->sole()->applies_on->toDateString());
    }

    public function test_a_run_stops_at_the_limit_and_the_next_one_goes_on(): void
    {
        Mail::fake();
        foreach (['a', 'b', 'c'] as $n) {
            $this->member($n.'@business.co.za');
        }

        $this->artisan('terms:notice', ['--send' => true, '--limit' => 2])->expectsOutputToContain('Sent: 2. Failed: 0. Still to do: 1.')->assertSuccessful();
        $this->artisan('terms:notice', ['--send' => true, '--limit' => 2])->expectsOutputToContain('Sent: 1. Failed: 0. Still to do: 0.')->assertSuccessful();
        Mail::assertSentCount(3);
    }

    public function test_an_email_that_did_not_leave_is_not_recorded(): void
    {
        $member = $this->member('one@business.co.za');
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('no mail server'));

        $this->assertFalse(app(TermsNotices::class)->send($member));
        $this->assertSame(0, TermsNotice::count());
        $this->assertTrue(app(TermsNotices::class)->waiting()->whereKey($member->id)->exists());
    }

    public function test_a_sample_goes_to_platform_administrators_only(): void
    {
        Mail::fake();
        $this->member('one@business.co.za');
        $admin = $this->member('admin@business.co.za');
        $admin->forceFill(['is_platform_admin' => true])->save();

        $this->artisan('terms:notice', ['--sample' => true])->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(TermsChangedMail::class, fn (TermsChangedMail $m) => $m->hasTo('admin@business.co.za'));
        $this->assertSame(0, TermsNotice::count());
    }

    public function test_the_email_says_what_changed_and_from_when(): void
    {
        $mail = new TermsChangedMail($this->member('one@business.co.za', more: ['name' => 'Naledi']), app(TermsNotices::class)->appliesOn());

        $mail->assertHasSubject('We have updated InfoDot\'s terms');
        foreach (['Hello Naledi', '19 January 2027', 'has not been tested in real businesses', 'BluePin Media, trading as BluPin Inc', route('terms'), 'you can close your account before then', 'not marketing'] as $words) {
            $mail->assertSeeInHtml($words, false);
        }
    }

    public function test_the_message_inside_infodot_shows_after_the_email_until_it_is_closed(): void
    {
        Mail::fake();
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->update(['state' => 'available']);
        $owner = $this->member('one@business.co.za');
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertDontSee('data-terms-notice', false);
        app(TermsNotices::class)->send($owner);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('data-terms-notice', false)->assertSee('19 January 2027');

        $this->actingAs($this->member('two@business.co.za'))->post(route('terms.notice.close'))->assertRedirect();
        $this->assertNotNull(app(TermsNotices::class)->open($owner), 'someone else cannot close it for them');

        $this->actingAs($owner)->from(route('dashboard'))->post(route('terms.notice.close'))->assertRedirect(route('dashboard'));
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertDontSee('data-terms-notice', false);
    }
}
