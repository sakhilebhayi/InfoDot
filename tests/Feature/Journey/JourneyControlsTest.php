<?php

namespace Tests\Feature\Journey;

use App\Models\Team;
use App\Models\User;
use App\Services\Journey\Journey;
use App\Services\Journey\JourneyMailer;
use App\Services\Journey\JourneyMailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class JourneyControlsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $user = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => false]);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user->fresh();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_platform_admin' => true, 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);
    }

    public function test_setting_a_step_aside_moves_on_never_marks_it_done_and_can_be_undone(): void
    {
        $user = $this->owner();
        $this->assertSame('profile', Journey::for($user)['next']['stage']);

        $this->actingAs($user)->post(route('journey.skip', 'profile'))->assertRedirect(route('dashboard'));
        $j = Journey::for($user->fresh());
        $states = collect($j['stages'])->pluck('state', 'key');
        $this->assertSame('set_aside', $states['profile']);
        $this->assertSame('discovery', $j['next']['stage']);
        $this->assertNotSame('done', $states['profile']);

        $this->post(route('journey.restore', 'profile'))->assertRedirect();
        $this->assertSame('profile', Journey::for($user->fresh())['next']['stage']);
    }

    public function test_the_account_step_and_unknown_steps_cannot_be_set_aside(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->post(route('journey.skip', 'account'))->assertNotFound();
        $this->post(route('journey.skip', 'nonsense'))->assertNotFound();
        $this->assertSame(0, DB::table('journey_skips')->count());
    }

    public function test_a_step_done_by_facts_is_never_shown_as_set_aside(): void
    {
        $user = $this->owner();
        DB::table('journey_skips')->insert(['user_id' => $user->id, 'stage' => 'tools', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('platform_entitlements')->insert(['team_id' => $user->current_team_id, 'platform_key' => 'tasks', 'status' => 'active', 'source' => 'free', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('done', collect(Journey::for($user->fresh())['stages'])->pluck('state', 'key')['tools']);
    }

    public function test_the_home_page_offers_not_now_and_bring_back(): void
    {
        $user = $this->owner();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('data-skip', false)->assertSee('Not now');
        $this->post(route('journey.skip', 'profile'));
        $this->get(route('dashboard'))->assertOk()->assertSee('data-restore', false)->assertSee('Bring back')->assertSee('Set aside by you');
    }

    public function test_a_set_aside_profile_stops_the_profile_emails(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        Mail::fake();
        config(['journey_mail.enabled' => true]);
        $user = $this->owner();
        $user->forceFill(['email_verified_at' => now()->subHours(30), 'created_at' => now()->subDays(2), 'last_active_at' => now()])->save();
        DB::table('journey_skips')->insert(['user_id' => $user->id, 'stage' => 'profile', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame([], collect(app(JourneyMailer::class)->run())->where('sequence', 'profile')->all());
    }

    public function test_staff_can_switch_an_email_off_change_its_timing_and_its_words(): void
    {
        $this->actingAs($this->admin());
        $steps = ['profile' => ['profile_24h' => ['enabled' => '1', 'after_hours' => '48', 'subject' => 'A fresh subject', 'heading' => 'Fresh heading', 'body' => "First paragraph.\n\nSecond paragraph."], 'profile_120h' => ['enabled' => '0']]];

        $this->post(route('admin.growth.emails'), ['sequences' => ['profile' => ['enabled' => '1']], 'steps' => $steps])->assertRedirect();
        JourneyMailSettings::flush();

        $built = config('journey_mail.sequences.profile.steps.profile_24h');
        $copy = JourneyMailSettings::step('profile', 'profile_24h', $built);
        $this->assertSame(48, $copy['after_hours']);
        $this->assertSame('A fresh subject', $copy['subject']);
        $this->assertSame(['First paragraph.', 'Second paragraph.'], $copy['lines']);
        $this->assertNull(JourneyMailSettings::step('profile', 'profile_120h', config('journey_mail.sequences.profile.steps.profile_120h')));
        $this->assertSame($built['action'], $copy['action']);
    }

    public function test_a_changed_timing_is_used_by_the_engine_and_a_switched_off_sequence_sends_nothing(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        Mail::fake();
        config(['journey_mail.enabled' => true]);
        $user = $this->owner();
        $user->forceFill(['email_verified_at' => now()->subHours(30), 'created_at' => now()->subDays(2), 'last_active_at' => now()])->save();

        DB::table('journey_mail_settings')->insert(['sequence' => 'profile', 'step' => 'profile_24h', 'enabled' => true, 'after_hours' => 48, 'created_at' => now(), 'updated_at' => now()]);
        JourneyMailSettings::flush();
        $this->assertSame([], app(JourneyMailer::class)->run(), '30 hours is not yet 48');

        DB::table('journey_mail_settings')->where('step', 'profile_24h')->update(['after_hours' => 12]);
        JourneyMailSettings::flush();
        $this->assertSame('profile_24h', app(JourneyMailer::class)->run()[0]['step']);

        DB::table('journey_mail_settings')->insert(['sequence' => 'profile', 'step' => '*', 'enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('journey_emails')->delete();
        JourneyMailSettings::flush();
        $this->assertSame([], collect(app(JourneyMailer::class)->run())->where('sequence', 'profile')->all());
    }

    public function test_links_are_refused_in_the_email_text_and_only_platform_admins_may_save(): void
    {
        $this->actingAs($this->admin())->post(route('admin.growth.emails'), ['steps' => ['profile' => ['profile_24h' => ['body' => 'Click https://evil.example now']]]])->assertSessionHasErrors('steps.profile.profile_24h.body');

        $this->actingAs($this->owner())->post(route('admin.growth.emails'), [])->assertForbidden();
        $this->assertSame(0, DB::table('journey_mail_settings')->count());
    }

    public function test_the_admin_page_shows_the_form(): void
    {
        $this->actingAs($this->admin())->get('/admin/growth/emails')->assertOk()->assertSee('Change the emails')->assertSee('profile_24h');
    }
}
