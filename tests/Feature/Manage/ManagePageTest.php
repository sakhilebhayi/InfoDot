<?php

namespace Tests\Feature\Manage;

use App\Actions\Jetstream\DeleteUser;
use App\Models\BusinessProcess;
use App\Models\EmailSuppression;
use App\Models\JourneyEmail;
use App\Models\MemberFollowUp;
use App\Models\Team;
use App\Models\User;
use App\Services\Growth\GrowthMetrics;
use App\Services\Journey\Journey;
use App\Services\Journey\JourneyMailer;
use App\Services\Manage\Attention;
use App\Services\Manage\Members;
use App\Support\GettingStarted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The page for managing InfoDot itself, stage M1 (owner brief, 2027-01-01): who may open it, what it counts and what it advises. */
class ManagePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->parse('2027-01-10 09:00:00'));
        config(['journey_mail.enabled' => true]);
    }

    private function official(array $with = []): User
    {
        return User::factory()->create($with + ['email' => (string) config('knowledge.official.email'), 'is_platform_admin' => true,
            'two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);
    }

    private function member(array $with = []): User
    {
        return User::factory()->create($with + ['created_at' => now()->subDays(3), 'email_verified_at' => now()->subDays(3), 'last_active_at' => now()->subDays(3)]);
    }

    private function business(User $user, bool $finished = false): Team
    {
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => false, 'industry' => $finished ? 'retail' : null]);
        $team->profileOrNew()->update($finished ? ['description' => 'We sell bread.', 'contact_phone' => '0110000000'] : []);

        return $team;
    }

    private function row(User $user): array
    {
        return app(Members::class)->all()->firstWhere('id', $user->id);
    }

    private function runFor(Team $team, User $user, string $status, ?string $usual = null): void
    {
        $process = BusinessProcess::create(['uuid' => (string) Str::uuid(), 'team_id' => $team->id, 'name' => 'Opening the shop', 'status' => 'approved', 'usual' => $usual, 'created_by' => $user->id]);
        $version = DB::table('business_process_versions')->insertGetId(['process_id' => $process->id, 'number' => 1, 'name' => 'Opening the shop', 'steps' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('process_runs')->insert(['uuid' => (string) Str::uuid(), 'team_id' => $team->id, 'process_id' => $process->id, 'version_id' => $version, 'status' => $status, 'started_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_only_the_official_account_opens_it_and_only_with_two_step_sign_in(): void
    {
        $this->get('/admin/manage')->assertRedirect();
        $this->actingAs($this->member())->get('/admin/manage')->assertForbidden();

        $admin = User::factory()->create(['is_platform_admin' => true, 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);
        $this->actingAs($admin)->get('/admin/manage')->assertNotFound();
        $this->actingAs($admin)->post('/admin/manage/people/'.$admin->id, ['status' => 'done'])->assertNotFound();
        $this->actingAs($admin)->get('/home')->assertOk()->assertDontSee('Managing InfoDot');

        $official = $this->official();
        $this->actingAs($official)->get('/admin/manage')->assertOk()->assertSee('What needs your attention');

        $official->forceFill(['two_factor_confirmed_at' => null])->save();
        $this->assertContains($this->actingAs($official->fresh())->get('/admin/manage')->getStatusCode(), [302, 403], 'sent to set it up, or refused');
        $this->actingAs($official->fresh())->get('/home?view=business')->assertDontSee('admin/manage');
    }

    public function test_the_official_account_lands_on_it_and_can_still_reach_its_business_desk(): void
    {
        $official = $this->official();
        $this->actingAs($official)->get('/home')->assertRedirect(route('admin.manage'));
        $this->actingAs($official)->get('/home?view=business')->assertOk()->assertSee('Managing InfoDot');
        $this->actingAs($this->member())->get('/home')->assertOk();
    }

    public function test_with_the_switch_closed_nothing_changes(): void
    {
        DB::table('platform_features')->where('key', 'manage_infodot')->update(['state' => 'development']);
        $official = $this->official();
        $this->actingAs($official)->get('/admin/manage')->assertNotFound();
        $this->actingAs($official)->get('/home')->assertOk();
    }

    public function test_it_says_how_far_each_member_got(): void
    {
        $this->official();
        $confirm = $this->member(['email_verified_at' => null]);
        $none = $this->member();
        $page = $this->member();
        $this->business($page);
        [$start, $finish, $going, $week] = [$this->member(), $this->member(), $this->member(), $this->member()];
        $this->business($start, true);
        $this->runFor($this->business($finish, true), $finish, 'open');
        $this->runFor($this->business($going, true), $going, 'done');
        $this->runFor($this->business($week, true), $week, 'done', 'monday');

        foreach (['confirm' => $confirm, 'business' => $none, 'page' => $page, 'start' => $start, 'finish' => $finish, 'going' => $going] as $stage => $user) {
            $this->assertSame($stage, $this->row($user)['stage']);
        }
        $this->assertSame('start', $this->row($week)['stage'], 'a usual week starts by itself');

        $members = app(Members::class)->all();
        $this->assertCount(7, $members, 'the official account is not a member');
        $this->assertSame([7, 6, 5, 4, 2, 1], array_column(app(Members::class)->journey($members), 'people'));

        // The same words the emails use.
        foreach ($members as $m) {
            $user = User::find($m['id']);
            $this->assertSame(GettingStarted::managedBusiness($user)?->id, $m['business']?->id);
            $this->assertSame($m['business'] === null ? [] : Journey::missingEssentials(GettingStarted::managedBusiness($user)), $m['missing']);
        }
    }

    public function test_last_seen_is_not_known_when_only_the_filled_in_moment_is_on_record(): void
    {
        $user = $this->member(['created_at' => now()->parse('2026-11-10'), 'last_active_at' => Members::FILLED_IN]);
        $this->assertNull($this->row($user)['last_seen']);
        $this->assertNull($this->row($user)['came_back']);

        DB::table('user_login_days')->insert(['user_id' => $user->id, 'day' => '2026-12-20']);
        $this->assertSame('2026-12-20', $this->row($user)['last_seen']->toDateString());
        $this->assertTrue($this->row($user)['came_back']);

        $this->assertFalse($this->row($this->member())['came_back']);
        $this->assertNull($this->row($this->member(['created_at' => now(), 'last_active_at' => now()]))['came_back'], 'nobody can come back on the day they joined');
    }

    public function test_the_planned_email_is_the_one_the_mailer_sends(): void
    {
        Mail::fake();
        $people = ['confirm' => $this->member(['email_verified_at' => null, 'created_at' => now()->subDays(40)]), 'business' => $this->member(['email_verified_at' => now()->subHours(3)]), 'page' => $this->member()];
        $this->business($people['page']);
        $stopped = $this->member(['journey_emails_off_at' => now()]);
        $blocked = $this->member();
        EmailSuppression::create(['email' => strtolower($blocked->email), 'reason' => 'bounce']);
        $mailer = app(JourneyMailer::class);

        for ($hours = 0; $hours < 24 * 12; $hours += 6) {
            foreach ($people as $stage => $user) {
                $user = $user->fresh();
                $planned = $this->row($user)['reminder'];
                $due = $mailer->nextDue($user, now());
                $fixed = $due !== null && in_array($due['sequence'], ['verify', 'profile'], true);
                $this->assertSame($fixed, $planned !== null && $planned->lte(now()), $stage.' after '.$hours.' hours');
            }
            $mailer->run();
            $this->travel(6)->hours();
        }

        $this->assertSame(6, JourneyEmail::where('status', 'sent')->whereIn('sequence', ['verify', 'profile'])->whereIn('user_id', collect($people)->pluck('id'))->count());
        $this->assertNull($this->row($people['page'])['reminder'], 'both were sent');
        $this->assertNull($this->row($stopped)['reminder']);
        $this->assertNull($this->row($blocked)['reminder']);
        $this->assertStringContainsString('stopped the guidance emails', $this->row($stopped)['next']);
    }

    public function test_a_decision_is_kept_with_its_history_until_the_member_moves_on(): void
    {
        $official = $this->official();
        $user = $this->member();
        $this->actingAs($official)->post('/admin/manage/people/'.$user->id, ['status' => 'contacted', 'show' => 'business'])->assertRedirect(route('admin.manage', ['show' => 'business']).'#people');
        $this->actingAs($official)->post('/admin/manage/people/'.$user->id, ['status' => 'contacted']);
        $this->assertSame(1, MemberFollowUp::count(), 'the same again is not a second decision');
        $this->assertSame('contacted', $this->row($user)['status']);

        $this->business($user);
        $this->assertSame('to_do', $this->row($user)['status'], 'a new step is a new question');

        $this->actingAs($official)->post('/admin/manage/people/'.$user->id, ['status' => 'leave_alone']);
        $this->assertSame([$official->id, $official->id], MemberFollowUp::pluck('set_by')->all());
        $user->forceFill(['email_verified_at' => null])->save();
        $this->assertSame('leave_alone', $this->row($user)['status'], 'left alone wherever they are');

        $this->actingAs($official)->post('/admin/manage/people/'.$user->id, ['status' => 'nonsense'])->assertSessionHasErrors('status');
        $this->actingAs($official)->post('/admin/manage/people/'.$official->id, ['status' => 'done'])->assertNotFound();
    }

    public function test_advice_needs_enough_people_and_puts_urgent_things_first(): void
    {
        $advice = fn () => array_column(app(Attention::class)->for(app(Members::class)->all()), 'people', 'key');
        $this->assertSame([], $advice());

        $one = $this->member();
        JourneyEmail::create(['user_id' => $one->id, 'sequence' => 'profile', 'step' => 'profile_24h', 'status' => 'sent', 'sent_at' => now()->subDays(1), 'attempts' => 1]);
        $this->assertSame([], $advice(), 'one person is not a pattern, and an email is still coming');

        $this->member();
        $this->member();
        $this->assertSame(['away' => 3, 'stage_business' => 3], $advice());

        JourneyEmail::create(['user_id' => $one->id, 'sequence' => 'profile', 'step' => 'profile_120h', 'status' => 'failed', 'attempts' => 3]);
        $this->assertSame('emails', array_key_first($advice()));
    }

    public function test_it_notices_when_nobody_joins_and_when_people_wait_for_the_owner(): void
    {
        $user = $this->member(['created_at' => now()->subDays(20)]);
        $this->business($user, true);
        $keys = array_column(app(Attention::class)->for(app(Members::class)->all()), 'key');
        $this->assertSame(['yours', 'joins'], $keys);

        $this->actingAs($this->official())->get('/admin/manage?show=yours')->assertOk()->assertSee('Suggest a first process')->assertSee('1 person is waiting for you.');
    }

    public function test_people_whose_visits_are_unknown_are_not_listed_as_absent(): void
    {
        $this->member(['name' => 'Unknown Person', 'created_at' => now()->parse('2026-11-10'), 'last_active_at' => Members::FILLED_IN]);
        $this->member(['name' => 'Absent Person']);

        $this->actingAs($this->official())->get('/admin/manage?show=away')->assertOk()->assertSee('Absent Person')->assertDontSee('Unknown Person')->assertSee('Email coming');
    }

    public function test_the_day_to_write_keeps_the_limit_of_the_emails(): void
    {
        Mail::fake();
        $official = $this->official();
        $this->travelTo(now()->parse('2027-01-01 11:00:00'));
        $people = collect(range(1, 3))->map(fn () => $this->member(['created_at' => now()->subDays(20), 'email_verified_at' => now()->subDays(20), 'last_active_at' => now()->subDays(20)]));
        $unconfirmed = $this->member(['email_verified_at' => null]);
        app(JourneyMailer::class)->run();

        $do = fn () => collect(app(Attention::class)->for(app(Members::class)->all()))->firstWhere('key', 'away')['do'];
        $this->assertStringContainsString('From 8 January, 13:00, write to those', $do(), 'the reminder of 5 January is counted before it is sent');
        $this->assertNull($this->row($unconfirmed)['write_from']);

        // The last reminder is out: the day stays the same, and nobody is handed to the owner too early.
        $this->travelTo(now()->parse('2027-01-05 11:00:00'));
        app(JourneyMailer::class)->run();
        $this->assertSame(2, JourneyEmail::where('user_id', $people[0]->id)->count());
        $this->travelTo(now()->parse('2027-01-06 09:00:00'));
        $this->assertStringContainsString('From 8 January, 13:00, write to those', $do());
        $this->assertSame('Wait: you can write from 8 Jan', $this->row($people[0])['next']);
        $this->assertNotContains($people[0]->id, app(Attention::class)->forYou(app(Members::class)->all())->pluck('id'));

        $this->travelTo(now()->parse('2027-01-08 11:00:01'));
        $this->assertStringContainsString('Write one by one', $do());
        $this->assertContains($people[0]->id, app(Attention::class)->forYou(app(Members::class)->all())->pluck('id'));
        $this->actingAs($official)->get('/admin/manage')->assertOk();
    }

    public function test_both_emails_still_to_come_are_counted_for_somebody_new(): void
    {
        $user = $this->member(['created_at' => now(), 'email_verified_at' => now(), 'last_active_at' => now()]);
        // One after a day, one after five days: the first of the two falls out of the seven days on the eighth day.
        $this->assertSame(now()->addDays(8)->toDateTimeString(), $this->row($user)['write_from']->toDateTimeString());
    }

    public function test_nobody_is_asked_to_write_to_an_address_that_was_never_confirmed(): void
    {
        Mail::fake();
        $official = $this->official();
        $user = $this->member(['email_verified_at' => null, 'created_at' => now()->subDays(20)]);
        $waiting = fn () => app(Attention::class)->forYou(app(Members::class)->all())->count();

        $this->actingAs($official)->get('/admin/manage')->assertSee('Email coming')->assertDontSee('Nothing to do');
        app(JourneyMailer::class)->run();
        $this->travel(3)->days();
        app(JourneyMailer::class)->run();

        $this->assertSame(2, JourneyEmail::where('user_id', $user->id)->where('sequence', 'verify')->count());
        $this->assertSame(0, $waiting());
        $page = $this->actingAs($official)->get('/admin/manage?show=confirm')->assertOk()
            ->assertSee('Nothing to do. They never confirmed their address, so we do not write to them.')
            ->assertDontSee('Email coming')->assertSee('Nobody is waiting for you today.');
        $this->assertMatchesRegularExpression('~<option value="to_do"\s+selected[^>]*>Nothing to do</option>~', (string) $page->getContent());

        // Confirming later moves them on. The emails of the next step come first; without any, they are the owner's to help.
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->assertSame('business', $this->row($user)['stage']);
        config(['journey_mail.enabled' => false]);
        $this->travel(10)->days();
        $this->assertSame(1, $waiting());
    }

    public function test_the_saved_message_stands_in_a_notice_box(): void
    {
        $user = $this->member(['name' => 'Saved Person']);
        $this->actingAs($this->official())->followingRedirects()->post('/admin/manage/people/'.$user->id, ['status' => 'done'])
            ->assertOk()->assertSee('<p class="ix-alert" role="status">Saved Person is set to', false);
    }

    public function test_closing_an_account_counts_a_date_and_nothing_else(): void
    {
        $user = $this->member();
        MemberFollowUp::create(['user_id' => $user->id, 'stage' => 'business', 'status' => 'contacted']);
        app(DeleteUser::class)->delete($user->fresh());

        $this->assertSame(['id', 'closed_on'], DB::getSchemaBuilder()->getColumnListing('account_closures'));
        $this->assertSame(1, DB::table('account_closures')->count());
        $this->assertSame(0, MemberFollowUp::count());
        $this->actingAs($this->official())->get('/admin/manage')->assertOk()->assertSee('Nobody has joined InfoDot yet');
    }

    public function test_the_growth_centre_counts_the_same_members(): void
    {
        $official = $this->official();
        $this->business($official);
        $this->business($this->member());
        $overview = app(GrowthMetrics::class)->overview(null, null);
        $this->assertSame([1, 1, 1], [$overview['accounts'], $overview['verified'], $overview['businesses']]);
    }

    public function test_the_list_does_not_ask_the_database_once_for_every_member(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app()->forgetInstance(Members::class);
            app(Members::class)->all();

            return count(DB::getQueryLog());
        };
        $this->business($this->member());
        $few = $count();
        foreach (range(1, 12) as $i) {
            $this->business($this->member());
        }
        $this->assertLessThanOrEqual($few + 2, $count());
    }

    public function test_names_are_escaped(): void
    {
        $this->member(['name' => '<script>alert(1)</script>']);
        $this->actingAs($this->official())->get('/admin/manage')->assertOk()->assertDontSee('<script>alert(1)', false);
    }
}
