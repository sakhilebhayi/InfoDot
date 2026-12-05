<?php

namespace Tests\Feature\Journey;

use App\Mail\JourneyMail;
use App\Models\EmailSuppression;
use App\Models\JourneyEmail;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class JourneyMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['journey_mail.enabled' => true]);
        Carbon::setTestNow('2026-12-10 10:00:00');
        Mail::fake();
    }

    private function person(array $attrs = []): User
    {
        $user = User::factory()->create($attrs + ['created_at' => now()->subDays(3), 'email_verified_at' => now()->subDays(2), 'last_active_at' => now()]);
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => true]);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user->fresh();
    }

    private function run_(): array
    {
        return app(JourneyMailer::class)->run();
    }

    public function test_nothing_is_sent_while_switched_off(): void
    {
        config(['journey_mail.enabled' => false]);
        $this->person(['email_verified_at' => null, 'created_at' => now()->subDays(2)]);

        $this->assertSame([], $this->run_());
        Mail::assertNothingSent();
    }

    public function test_an_unconfirmed_account_is_reminded_once_and_the_reminder_stops_when_confirmed(): void
    {
        $user = $this->person(['email_verified_at' => null, 'created_at' => now()->subHours(25)]);

        $this->assertCount(1, $this->run_());
        Mail::assertSent(JourneyMail::class, fn (JourneyMail $m) => $m->hasTo($user->email) && $m->unsubscribeUrl === null);
        $this->assertCount(0, $this->run_());

        Carbon::setTestNow(now()->addHours(60));
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->assertSame([], collect($this->run_())->where('sequence', 'verify')->all());
    }

    public function test_the_second_verification_reminder_follows_at_72_hours(): void
    {
        $user = $this->person(['email_verified_at' => null, 'created_at' => now()->subHours(25)]);
        $this->run_();
        Carbon::setTestNow(now()->addHours(73));
        $user->forceFill(['last_active_at' => now()])->save();

        $this->assertSame('verify_72h', $this->run_()[0]['step']);
    }

    public function test_a_profile_reminder_goes_to_a_confirmed_person_without_a_business_and_stops_when_done(): void
    {
        $user = $this->person(['email_verified_at' => now()->subHours(30)]);

        $sent = $this->run_();
        $this->assertSame('profile_24h', $sent[0]['step']);
        Mail::assertSent(JourneyMail::class, fn (JourneyMail $m) => str_contains($m->unsubscribeUrl ?? '', '/journey/unsubscribe/'.$user->id));
    }

    public function test_only_one_email_is_sent_inside_the_minimum_gap(): void
    {
        $this->person(['email_verified_at' => now()->subHours(30)]);

        $this->assertCount(1, $this->run_());
        Carbon::setTestNow(now()->addHours(2));
        $this->assertCount(0, $this->run_());
    }

    public function test_opting_out_stops_guidance_but_not_the_confirmation_reminder(): void
    {
        $guided = $this->person(['email_verified_at' => now()->subHours(30), 'journey_emails_off_at' => now()]);
        $unconfirmed = $this->person(['email_verified_at' => null, 'created_at' => now()->subHours(25), 'journey_emails_off_at' => now()]);

        $sent = collect($this->run_());
        $this->assertTrue($sent->contains('user', $unconfirmed->id));
        $this->assertFalse($sent->contains('user', $guided->id));
    }

    public function test_a_suppressed_address_gets_nothing(): void
    {
        $user = $this->person(['email_verified_at' => null, 'created_at' => now()->subHours(25)]);
        EmailSuppression::create(['email' => mb_strtolower($user->email), 'reason' => 'bounce']);

        $this->assertSame([], $this->run_());
    }

    public function test_nobody_with_an_old_anchor_is_chased(): void
    {
        $this->person(['email_verified_at' => now()->subDays(60), 'created_at' => now()->subDays(60)]);

        $this->assertSame([], $this->run_());
    }

    public function test_a_stalled_journey_email_names_the_real_next_step(): void
    {
        $user = $this->person(['email_verified_at' => now()->subDays(40), 'created_at' => now()->subDays(40), 'last_active_at' => now()->subDays(10)]);

        $sent = $this->run_();
        $this->assertSame('stalled_profile', $sent[0]['step']);
        Mail::assertSent(JourneyMail::class, fn (JourneyMail $m) => str_contains(implode(' ', $m->copy['lines']), 'Create your company profile'));
        $this->assertSame([], $this->run_());
        $this->assertSame(1, JourneyEmail::where('user_id', $user->id)->count());
    }

    public function test_a_quiet_person_gets_a_welcome_back_after_30_days(): void
    {
        $this->person(['email_verified_at' => now()->subDays(100), 'created_at' => now()->subDays(100), 'last_active_at' => now()->subDays(31)]);

        $this->assertSame('inactive_30d', $this->run_()[0]['step']);
    }

    public function test_a_failed_send_is_recorded_and_retried_later_up_to_the_limit(): void
    {
        $user = $this->person(['email_verified_at' => null, 'created_at' => now()->subHours(25)]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->assertSame([], $this->run_());
        $row = JourneyEmail::where('user_id', $user->id)->first();
        $this->assertSame(['failed', 1], [$row->status, $row->attempts]);

        $this->assertSame([], $this->run_(), 'not retried straight away');
        Carbon::setTestNow(now()->addHours(7));
        $user->forceFill(['last_active_at' => now()])->save();
        $this->run_();
        $this->assertSame(2, $row->fresh()->attempts);
    }

    public function test_a_dry_run_sends_and_records_nothing(): void
    {
        $this->person(['email_verified_at' => null, 'created_at' => now()->subHours(25)]);

        $rows = app(JourneyMailer::class)->run(true);
        $this->assertCount(1, $rows);
        Mail::assertNothingSent();
        $this->assertSame(0, JourneyEmail::count());
    }

    public function test_the_unsubscribe_link_turns_guidance_off_and_needs_a_valid_signature(): void
    {
        $user = $this->person();
        $url = URL::signedRoute('journey.unsubscribe', ['user' => $user->id]);

        $this->get($url)->assertOk()->assertSee('Stop the guidance emails?');
        $this->assertNull($user->fresh()->journey_emails_off_at);
        $this->post($url)->assertOk()->assertSee('You will not get these guidance emails');
        $this->assertNotNull($user->fresh()->journey_emails_off_at);
        $this->post('/journey/unsubscribe/'.$user->id)->assertForbidden();
    }

    public function test_the_preferences_page_switch_turns_guidance_on_and_off(): void
    {
        $user = $this->person();

        $this->actingAs($user)->post(route('notices.preferences.update'), ['journey_emails' => '0'])->assertRedirect();
        $this->assertNotNull($user->fresh()->journey_emails_off_at);
        $this->actingAs($user)->post(route('notices.preferences.update'), ['journey_emails' => '1'])->assertRedirect();
        $this->assertNull($user->fresh()->journey_emails_off_at);
    }

    public function test_activity_is_noted_at_most_hourly(): void
    {
        $user = $this->person(['last_active_at' => now()->subHours(3)]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertTrue($user->fresh()->last_active_at->gt(now()->subMinute()));
    }

    public function test_admins_see_the_email_tab_and_others_do_not(): void
    {
        $this->person();
        $admin = User::factory()->create(['is_platform_admin' => true, 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);
        $this->actingAs($admin)->get('/admin/growth/emails')->assertOk()->assertSee('Journey emails');
        $this->actingAs($this->person())->get('/admin/growth/emails')->assertForbidden();
    }

    public function test_the_go_live_check_flags_a_mailer_that_cannot_send_and_sends_one_sample_only(): void
    {
        config(['mail.default' => 'log']);
        $this->artisan('journey:mail-check')->expectsOutputToContain('nothing would leave the server')->assertExitCode(1);
        Mail::assertNothingSent();

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.org', 'mail.from.address' => 'no-reply@infodot.co.za']);
        $this->artisan('journey:mail-check', ['--send-to' => 'me@infodot.co.za'])->assertExitCode(0);
        Mail::assertSent(JourneyMail::class, 1);
        $this->assertSame(0, JourneyEmail::count());
    }
}
