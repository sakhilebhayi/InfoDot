<?php

namespace Tests\Feature\Journey;

use App\Mail\JourneyMail;
use App\Models\DotPlatform;
use App\Models\JourneyEmail;
use App\Models\ProcessTemplate;
use App\Models\SsoPlatformSession;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\ContinueFeature;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\JourneyMailer;
use App\Services\Journey\JourneyMailSettings;
use App\Services\Journey\WorkList;
use App\Services\Journey\WorkListFeature;
use App\Services\Onboarding\Joining;
use App\Support\Processes\TemplateDrafts;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Progress emails E0 (owner, 2027-01-01): the three emails in their approved words, never twice, at most two in seven days. */
class FirstStepEmailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['journey_mail.enabled' => true]);
        Carbon::setTestNow('2027-01-10 10:00:00');
        Mail::fake();
    }

    /** @param array<string, mixed> $attrs */
    private function person(array $attrs = [], ?string $business = null): User
    {
        $user = User::factory()->create($attrs + ['name' => 'Thandi', 'created_at' => now()->subDays(3), 'email_verified_at' => now()->subHours(30), 'last_active_at' => now()]);
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => $business === null, 'name' => $business ?? 'Own', 'industry' => null]);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user->fresh();
    }

    private function quiet(string $business = 'Mokoena Plumbing'): User
    {
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        // As on the live site: the desk, the list on it and "where you stopped" are open.
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'work_list', 'continue'])->update(['state' => 'available']);
        foreach ([JourneyDeskFeature::class, WorkListFeature::class, ContinueFeature::class] as $feature) {
            app()->forgetInstance($feature);
        }

        return $this->person(['email_verified_at' => now()->subDays(200), 'created_at' => now()->subDays(200), 'last_active_at' => now()->subDays(10)], $business);
    }

    /** @return array<string, mixed>|null */
    private function due(User $user): ?array
    {
        return app(JourneyMailer::class)->nextDue($user->fresh(), now());
    }

    private function html(User $user): string
    {
        $due = $this->due($user);
        $this->assertNotNull($due);

        return html_entity_decode((new JourneyMail($user, $due['copy'], $due['url'], 'https://infodot.co.za/stop'))->render());
    }

    private function record(User $user, string $step, Carbon $at): void
    {
        JourneyEmail::create(['user_id' => $user->id, 'sequence' => 'team', 'step' => $step, 'status' => 'sent', 'sent_at' => $at, 'attempts' => 1]);
    }

    public function test_only_the_three_approved_emails_are_on_as_built(): void
    {
        $on = collect(config('journey_mail.sequences'))->filter(fn ($s, $key) => JourneyMailSettings::sequenceEnabled($key))->keys()->all();

        $this->assertSame(['verify', 'profile', 'stalled'], $on);
        $this->assertNull($this->due($this->person(['email_verified_at' => now()->subDays(200), 'created_at' => now()->subDays(200), 'last_active_at' => now()->subDays(40)])));
    }

    public function test_the_confirmation_email_names_the_real_button_and_has_no_stop_link(): void
    {
        $user = $this->person(['email_verified_at' => null, 'created_at' => now()->subHours(25)]);
        $due = $this->due($user);
        $html = html_entity_decode((new JourneyMail($user, $due['copy'], $due['url'], null))->render());

        $this->assertSame('Please confirm your email address', $due['copy']['subject']);
        $this->assertStringContainsString('Then choose “Send the link again”, and open the link we email you.', $html);
        $this->assertStringContainsString('Did you not create this account? Then you can ignore this email.', $html);
        $this->assertStringContainsString('The InfoDot team', $html);
        $this->assertStringNotContainsString('Stop these emails', $html);
        $this->actingAs($user)->get($due['url'])->assertOk()->assertSee('Send the link again');
    }

    public function test_the_second_confirmation_reminder_goes_at_72_hours_and_there_is_no_third(): void
    {
        $user = $this->person(['email_verified_at' => null, 'created_at' => now()->subHours(24)]);
        $this->assertSame('verify_24h', app(JourneyMailer::class)->run()[0]['step']);
        Carbon::setTestNow(now()->addHours(48));
        $this->assertSame('verify_72h', app(JourneyMailer::class)->run()[0]['step']);
        Mail::assertSent(JourneyMail::class, fn (JourneyMail $m) => str_contains($m->render(), 'support@infodot.co.za'));
        Carbon::setTestNow(now()->addDays(20));
        $this->assertNull($this->due($user));
    }

    public function test_the_profile_email_names_the_business_and_only_what_is_missing(): void
    {
        $user = $this->person([], "Mokoena's Plumbing");
        $team = $user->currentTeam;
        $team->forceFill(['industry' => 'construction'])->save();

        $this->assertSame('What Mokoena’s Plumbing’s page still needs', $this->due($user)['copy']['subject']);
        $html = $this->html($user);
        $this->assertStringContainsString('Still to add: a description and a way to contact you.', $html);
        $this->assertStringNotContainsString('your industry', $html);
        $this->assertStringContainsString('Finish the page', $html);
        $this->assertSame(route('business.edit', $team), $this->due($user)['url']);
    }

    public function test_a_person_without_a_business_is_asked_to_add_one_and_gets_two_profile_emails_at_most(): void
    {
        $user = $this->person();
        $this->assertSame('Add your business to InfoDot', $this->due($user)['copy']['subject']);
        $this->assertSame('profile_24h', app(JourneyMailer::class)->run()[0]['step']);

        // They add the business in between: the first email is not sent again in its other words.
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => false, 'name' => 'Mokoena Plumbing', 'industry' => null]);
        $user->forceFill(['current_team_id' => $team->id])->save();
        Carbon::setTestNow(now()->addDays(5));
        $this->assertSame('profile_120h', $this->due($user)['step']);
        $this->assertStringContainsString('Your business page is still waiting to be finished.', $this->html($user));
        $this->assertSame('profile_120h', app(JourneyMailer::class)->run()[0]['step']);
        Carbon::setTestNow(now()->addDays(20));
        $user->forceFill(['last_active_at' => now()])->save();
        $this->assertNull($this->due($user));
    }

    public function test_somebody_who_confirmed_long_ago_also_waits_four_days_for_the_second_profile_email(): void
    {
        $user = $this->person(['email_verified_at' => now()->subDays(60), 'created_at' => now()->subDays(60)]);
        $this->assertSame('profile_24h', app(JourneyMailer::class)->run()[0]['step']);
        Carbon::setTestNow(now()->addHours(95));
        $this->assertNull($this->due($user));
        Carbon::setTestNow(now()->addHours(1));
        $this->assertSame('profile_120h', $this->due($user)['step']);
    }

    public function test_an_unnamed_business_is_called_your_business(): void
    {
        $user = $this->person([], Joining::NO_NAME);

        $this->assertSame('What your business’s page still needs', $this->due($user)['copy']['subject']);
        $this->assertStringContainsString('Your business is on InfoDot, and its page is not finished.', $this->html($user));
    }

    public function test_the_next_step_email_says_what_the_list_says_and_fits_its_record(): void
    {
        $user = $this->quiet();
        $line = app(WorkList::class)->for($user->currentTeam, $user)['lines']->first();
        $due = $this->due($user);

        $this->assertSame('stalled', $due['sequence']);
        $this->assertSame('The next step for Mokoena Plumbing', $due['copy']['subject']);
        $this->assertSame($line['title'], $due['copy']['item']['title']);
        $this->assertSame(route('dashboard').'#work', $due['url']);
        $html = $this->html($user);
        $this->assertStringContainsString('This is first on your list for Mokoena Plumbing:', $html);
        $this->assertMatchesRegularExpression('~<strong[^>]*>'.preg_quote($line['title'], '~').'</strong>~', $html);
        $this->assertStringContainsString('Open your list and move it to later, or say it is not for you.', $html);

        // Once for each step, and nothing at all when everything on the list was put off.
        $this->assertCount(1, app(JourneyMailer::class)->run());
        Carbon::setTestNow(now()->addDays(8));
        $this->assertNull($this->due($user));

        // journey_emails.step holds 40 characters, and a process can have a name of 63.
        foreach (ProcessTemplate::pluck('slug') as $slug) {
            $steps[] = JourneyMailer::stepName('desk_start_'.$slug);
        }
        $this->assertLessThanOrEqual(40, max(array_map('strlen', $steps)));
        $this->assertSame(count($steps), count(array_unique($steps)));
    }

    public function test_the_next_step_email_needs_a_business_in_view_and_a_list(): void
    {
        $user = $this->quiet();
        $other = Team::factory()->create(['user_id' => User::factory()->create()->id, 'personal_team' => false]);
        $other->users()->attach($user, ['role' => 'member']);
        $mine = $user->current_team_id;
        $user->forceFill(['current_team_id' => $other->id])->save();
        $this->assertNull($this->due($user), 'the button would open another business');

        $user->forceFill(['current_team_id' => $mine])->save();
        $this->assertNotNull($this->due($user));
        DB::table('platform_features')->where('key', 'continue')->update(['state' => 'development']);
        app()->forgetInstance(ContinueFeature::class);
        $this->assertNull($this->due($user), 'there is no list to open');
    }

    public function test_somebody_who_works_on_another_platform_is_not_quiet(): void
    {
        $user = $this->quiet();
        $this->assertNotNull($this->due($user));
        $platform = DotPlatform::create(['name' => 'Dot.Tasks', 'slug' => 'tasks-x', 'domain' => 'tasks.example', 'oauth_client_id' => 'c-x', 'redirect_uris' => [], 'scopes' => []]);
        SsoPlatformSession::create(['user_id' => $user->id, 'dot_platform_id' => $platform->id, 'last_issued_at' => now()->subDay()]);

        $this->assertNull($this->due($user));
    }

    public function test_never_more_than_two_in_seven_days_whatever_they_are(): void
    {
        $user = $this->person();
        $this->record($user, 'a', now()->subDays(6));
        $this->assertNotNull($this->due($user));
        $this->record($user, 'b', now()->subDays(3));
        $this->assertNull($this->due($user));
        Carbon::setTestNow(now()->addDays(1)->addMinute());
        $this->assertNotNull($this->due($user));
    }

    public function test_the_email_is_on_record_before_it_leaves_so_a_stopped_run_never_repeats_it(): void
    {
        $user = $this->person();
        $seen = null;
        Mail::shouldReceive('to')->once()->andReturnUsing(function () use ($user, &$seen) {
            $seen = JourneyEmail::where('user_id', $user->id)->value('status');
            throw new \RuntimeException('down');
        });
        app(JourneyMailer::class)->run();

        $this->assertSame('sent', $seen);
        $this->assertSame(['failed', null], [JourneyEmail::first()->status, JourneyEmail::first()->sent_at]);
    }

    public function test_one_person_who_cannot_be_read_does_not_stop_the_others(): void
    {
        $broken = $this->person();
        $fine = $this->person();
        $mailer = new class($broken->id) extends JourneyMailer
        {
            public function __construct(private int $broken) {}

            public function nextDue(User $user, CarbonInterface $now): ?array
            {
                return $user->id === $this->broken ? throw new \RuntimeException('bad row') : parent::nextDue($user, $now);
            }
        };

        $this->assertSame([$fine->id], array_column($mailer->run(), 'user'));
    }

    public function test_an_old_account_confirmed_lately_is_considered(): void
    {
        $user = $this->person(['created_at' => now()->subDays(300)]);

        $this->assertSame([$user->id], array_column(app(JourneyMailer::class)->run(), 'user'));
    }

    public function test_saving_the_settings_page_unchanged_keeps_the_built_in_words(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true, 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);
        $copy = config('journey_mail.sequences.verify.steps.verify_24h');
        // A browser sends the line breaks of a text box as CR LF.
        $this->actingAs($admin)->post(route('admin.growth.emails'), ['sequences' => ['verify' => ['enabled' => '1']], 'steps' => ['verify' => ['verify_24h' => ['enabled' => '1', 'after_hours' => '24', 'subject' => $copy['subject'], 'heading' => '', 'body' => implode("\r\n\r\n", $copy['lines'])]]]])->assertRedirect();

        $this->assertNull(DB::table('journey_mail_settings')->where('step', 'verify_24h')->value('body'));
    }

    public function test_settings_saved_before_the_approved_words_do_not_bring_the_old_ones_back(): void
    {
        $old = "Your InfoDot account is waiting for you to confirm your email address. It keeps your account safe and lets us reach you about your business.\r\n\r\nSign in and choose \"Resend verification email\" if you cannot find the first message. Check your spam folder too.";
        foreach ([['verify', '*', null], ['team', '*', null], ['verify', 'verify_24h', $old], ['verify', 'verify_72h', 'Words staff wrote.']] as [$sequence, $step, $body]) {
            DB::table('journey_mail_settings')->insert(['sequence' => $sequence, 'step' => $step, 'enabled' => true, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
        }

        (require database_path('migrations/2027_01_29_100000_settle_the_saved_journey_email_settings.php'))->up();
        JourneyMailSettings::flush();

        $this->assertFalse(JourneyMailSettings::sequenceEnabled('team'));
        $this->assertTrue(JourneyMailSettings::sequenceEnabled('verify'));
        $words = fn (string $step) => JourneyMailSettings::step('verify', $step, config('journey_mail.sequences.verify.steps.'.$step))['lines'];
        $this->assertStringContainsString('Send the link again', $words('verify_24h')[1]);
        $this->assertSame(['Words staff wrote.'], $words('verify_72h'));
    }

    public function test_no_step_of_the_journey_speaks_of_cost(): void
    {
        $this->assertStringNotContainsString('costs nothing', (string) file_get_contents(app_path('Services/Journey/Journey.php')).file_get_contents(config_path('journey_mail.php')));
    }
}
