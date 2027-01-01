<?php

namespace Tests\Feature\Journey;

use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Refactoring Phase 3b: which journey email is due, in the cases the earlier tests did not reach, pinned before
 * JourneyMailer::nextDue() is broken into steps. Dry runs only: nothing is sent or recorded.
 */
class JourneyMailNextDueGapsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['journey_mail.enabled' => true, 'journey_mail.sequences.inactive.enabled' => true]);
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

    private function due(User $user): ?array
    {
        return app(JourneyMailer::class)->nextDue($user, now());
    }

    private function switchOff(string $sequence): void
    {
        DB::table('journey_mail_settings')->insert(['sequence' => $sequence, 'step' => '*', 'enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        app()->forgetInstance('journey.mail.settings'); // JourneyMailSettings keeps its rows under this key for the request
    }

    public function test_a_run_stops_at_the_per_run_limit(): void
    {
        config(['journey_mail.per_run' => 1]);
        $this->person(['email_verified_at' => null]);
        $this->person(['email_verified_at' => null]);

        $this->assertCount(1, app(JourneyMailer::class)->run(true));
    }

    public function test_an_unconfirmed_account_is_reminded_first_with_the_first_step(): void
    {
        $due = $this->due($this->person(['email_verified_at' => null, 'created_at' => now()->subDays(2)]));

        $this->assertSame('verify', $due['sequence']);
        $this->assertSame([], $due['extra']);
    }

    public function test_an_unconfirmed_account_older_than_the_limit_is_not_chased(): void
    {
        $this->assertNull($this->due($this->person(['email_verified_at' => null, 'created_at' => now()->subDays(91)])));
    }

    public function test_a_confirmed_person_without_a_profile_gets_the_profile_email_once_its_hours_have_passed(): void
    {
        $due = $this->due($this->person());

        $this->assertSame('profile', $due['sequence']);
        $this->assertNotSame('', $due['url']);
    }

    public function test_the_profile_email_waits_for_its_hours(): void
    {
        $this->assertNull($this->due($this->person(['created_at' => now()->subHour(), 'email_verified_at' => now()->subMinutes(30)])));
    }

    public function test_someone_never_seen_active_gets_neither_the_stalled_nor_the_gone_quiet_email(): void
    {
        $this->assertNull($this->due($this->person(['email_verified_at' => now()->subDays(100), 'created_at' => now()->subDays(100), 'last_active_at' => null])));
    }

    public function test_someone_idle_for_less_than_a_week_gets_no_stalled_email(): void
    {
        $this->assertNull($this->due($this->person(['email_verified_at' => now()->subDays(100), 'created_at' => now()->subDays(100), 'last_active_at' => now()->subDays(3)])));
    }

    public function test_after_90_quiet_days_the_first_gone_quiet_step_still_comes_first(): void
    {
        $due = $this->due($this->person(['email_verified_at' => now()->subDays(200), 'created_at' => now()->subDays(200), 'last_active_at' => now()->subDays(95)]));

        $this->assertSame(['inactive', 'inactive_30d'], [$due['sequence'], $due['step']]);
        $this->assertSame(route('dashboard'), $due['url']);
    }

    public function test_a_sequence_staff_switched_off_is_skipped_and_the_next_one_is_tried(): void
    {
        $this->switchOff('stalled');

        $due = $this->due($this->person(['email_verified_at' => now()->subDays(100), 'created_at' => now()->subDays(100), 'last_active_at' => now()->subDays(31)]));

        $this->assertSame('inactive', $due['sequence']);
    }

    public function test_with_guidance_switched_off_only_the_confirmation_reminder_is_left(): void
    {
        $this->assertNull($this->due($this->person(['journey_emails_off_at' => now(), 'email_verified_at' => now()->subDays(100), 'created_at' => now()->subDays(100), 'last_active_at' => now()->subDays(31)])));
        $this->assertSame('verify', $this->due($this->person(['journey_emails_off_at' => now(), 'email_verified_at' => null]))['sequence']);
    }
}
