<?php

namespace Tests\Feature\Workspace;

use App\Models\AppointmentType;
use App\Models\Booking;
use App\Models\BookingProvider;
use App\Models\BusinessKind;
use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessService;
use App\Services\Workspace\HomeStage;
use App\Services\Workspace\PlatformActivityFeed;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Guided onboarding G6: the homepage that changes with the business, who gets which view, and what each panel may say to whom. */
class HomeStageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        // What each page says before the switches of guided onboarding; what it says with all of them on is in GuidedOnboardingOpenTest.
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_fit', 'continue', 'the_week', 'usual_week'])->update(['state' => 'development']);
        $this->travelTo(now()->setDate(2027, 1, 12)->setTime(8, 0));
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create(['name' => 'Lindiwe Dube']);
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Dube Gardens']);
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        $this->turn('available');
    }

    private function turn(string $state): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'workspace', 'work_list'])->update(['state' => 'available']);
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'home_stages')->update(['state' => $state]);
        $this->app->forgetScopedInstances();
    }

    /** @param  array<string, mixed>  $values */
    private function says(array $values): void
    {
        $this->team->profileOrNew()->forceFill($values)->save();
    }

    private function join(string $role, string $name = 'Thabo Nkosi'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $this->team->users()->attach($user, ['role' => $role]);

        return $user;
    }

    private function home(?User $user = null, string $query = ''): TestResponse
    {
        $user = ($user ?? $this->owner)->fresh();
        $user->forceFill(['current_team_id' => $this->team->id])->save();

        return $this->actingAs($user)->get(route('dashboard').$query)->assertOk();
    }

    private function runOf(string $slug, ?User $for = null): ProcessRun
    {
        $service = app(ProcessService::class);
        $process = $service->approve($service->createFromTemplate($this->team, $this->owner, ProcessTemplate::where('slug', $slug)->firstOrFail())->draft, $this->owner);

        $run = $service->startRun($process, $this->owner, null, []);
        $run->steps()->orderBy('position')->first()->update(['assignee_id' => $for?->id]);

        return $run;
    }

    private function booking(string $utc, ?User $with = null, string $customer = 'Zanele Mokoena'): Booking
    {
        $type = AppointmentType::where('team_id', $this->team->id)->first() ?? AppointmentType::forceCreate(['team_id' => $this->team->id, 'name' => 'Visit', 'duration_minutes' => 60]);
        $provider = $with === null ? null : (BookingProvider::where('team_id', $this->team->id)->where('user_id', $with->id)->first() ?? BookingProvider::forceCreate(['team_id' => $this->team->id, 'user_id' => $with->id, 'public_name' => $with->name, 'active' => true]));

        return Booking::create(['reference' => 'DG-B-'.Str::upper(Str::random(10)), 'team_id' => $this->team->id, 'appointment_type_id' => $type->id, 'booking_provider_id' => $provider?->id,
            'customer_name' => $customer, 'customer_email' => 'z@example.test', 'starts_at' => $utc, 'ends_at' => now()->parse($utc)->addHour(), 'blocks_from' => $utc, 'blocks_until' => now()->parse($utc)->addHour(), 'status' => Booking::CONFIRMED]);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function businesses(): array
    {
        return [
            'an idea' => [['stage' => 'idea'], 'skill'],
            'just starting' => [['stage' => 'starting', 'size_band' => 'solo'], 'skill'],
            'has told us nothing' => [[], 'next'],
            'starting, but registered' => [['stage' => 'starting', 'registration_number' => '2026/123456/07'], 'next'],
            'starting, but with staff' => [['stage' => 'starting', 'employee_count' => 4], 'next'],
            'starting, but not alone' => [['stage' => 'starting', 'size_band' => '2-5'], 'next'],
            'trading and never registered' => [['stage' => 'running'], 'next'],
            'established' => [['stage' => 'established'], 'next'],
        ];
    }

    /** @param  array<string, mixed>  $said */
    #[DataProvider('businesses')]
    public function test_the_view_follows_what_the_business_said(array $said, string $view): void
    {
        $this->says($said);
        $this->home()->assertSee('data-home-stage="'.$view.'"', false);
    }

    public function test_two_people_make_it_a_business_with_people(): void
    {
        $this->says(['stage' => 'idea']);
        $this->join('member');
        $this->home()->assertSee('data-home-stage="people"', false)->assertSee('Needs you')->assertSee('Thabo Nkosi');
    }

    public function test_while_the_switch_is_off_the_office_stays_and_nothing_can_be_set(): void
    {
        $this->turn('development');
        $this->home()->assertDontSee('data-home-stage', false)->assertSee('Building directory')->assertDontSee('Back to your homepage');
        $this->post(route('business.home.works', $this->team), ['works' => 'visits'])->assertNotFound();
        $this->assertNull(JourneySetting::where('team_id', $this->team->id)->value('home_stage'));
    }

    public function test_the_whole_office_stays_one_link_away(): void
    {
        $this->home(null, '?view=office')->assertSee('Building directory')->assertSee('Back to your homepage');
        $this->home()->assertSee(route('dashboard', ['view' => 'office']), false);
    }

    public function test_it_moves_forward_says_so_once_and_never_moves_back_by_itself(): void
    {
        $this->team->forceFill(['created_at' => '2026-12-27 10:00:00'])->save();
        $this->says(['stage' => 'idea']);
        $this->home()->assertSee('data-home-notice="new"', false);
        $this->post(route('business.home.told', $this->team))->assertRedirect();
        $this->home()->assertDontSee('data-home-notice', false);

        $this->says(['stage' => 'running']);
        $this->home()->assertSee('data-home-stage="next"', false)->assertSee('data-home-notice="moved"', false)->assertSee('Go back to the earlier page');
        $this->post(route('business.home.told', $this->team));

        $this->says(['stage' => 'idea']);
        $this->home()->assertSee('data-home-stage="next"', false)->assertDontSee('data-home-notice', false);
    }

    public function test_the_owner_may_choose_another_view_and_follow_the_business_again(): void
    {
        $this->says(['stage' => 'idea']);
        $this->home();
        $this->post(route('business.home.view', $this->team), ['view' => 'office'])->assertRedirect(route('dashboard'));
        // The office is now the homepage, and still offers the way back.
        $this->home()->assertSee('Building directory')->assertDontSee('data-home-stage', false)->assertDontSee('Back to your homepage')
            ->assertSee('Choose another homepage')->assertSee('value="follow"', false);
        $this->post(route('business.home.view', $this->team), ['view' => 'next']);
        $this->home()->assertSee('data-home-stage="next"', false);

        $this->says(['stage' => 'running']);
        $this->home()->assertSee('You chose to keep the page you have');
        $this->post(route('business.home.view', $this->team), ['view' => 'follow']);
        $this->home()->assertSee('data-home-stage="next"', false)->assertDontSee('data-home-notice', false);
        $this->post(route('business.home.view', $this->team), ['view' => 'nonsense'])->assertSessionHasErrors('view');
    }

    public function test_only_the_owner_and_administrators_decide_and_only_in_their_own_business(): void
    {
        $member = $this->join('member');
        $this->actingAs($member)->post(route('business.home.view', $this->team), ['view' => 'office'])->assertForbidden();
        $this->actingAs($member)->post(route('business.home.works', $this->team), ['works' => 'visits'])->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('business.home.works', $this->team), ['works' => 'visits'])->assertNotFound();
        $this->actingAs($this->join('admin', 'Ayanda'))->post(route('business.home.works', $this->team), ['works' => 'visits'])->assertRedirect();
        $this->assertSame('visits', JourneySetting::where('team_id', $this->team->id)->value('works'));
    }

    public function test_starting_from_a_skill_leads_with_the_next_step_to_a_first_paid_job(): void
    {
        $this->says(['stage' => 'idea']);
        $this->home()->assertSee('Do this today')->assertSee('Your way to the first paid job')->assertSee('What you sell')
            ->assertSee('Leave these for later')->assertDontSee('data-home-office', false)->assertDontSee('data-home-people', false);

        foreach (['defining-what-you-sell-and-to-whom', 'setting-prices-that-cover-your-costs'] as $slug) {
            JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => ProcessTemplate::where('slug', $slug)->value('id'), 'answer' => JourneyAnswer::IN_PLACE, 'answered_by' => $this->owner->id]);
        }
        $page = $this->home()->assertSee('The work, the price and the date in writing. This is the next step to your first paid job.');
        $this->assertSame(2, substr_count($page->getContent(), 'class="is-done"'));
    }

    public function test_a_registered_business_is_asked_what_it_already_does_before_it_is_told_to_start(): void
    {
        $this->says(['stage' => 'running']);
        $this->home()->assertSee('Say what the business already does')->assertSee(route('business.journey.setup', $this->team), false)
            ->assertSee('InfoDot does not know yet what Dube Gardens has in place')->assertDontSee('Not in place yet')
            ->assertSeeInOrder(['Show me something else', 'Start Testing a business idea']);
        JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => ProcessTemplate::where('slug', 'testing-a-business-idea')->value('id'), 'answer' => JourneyAnswer::IN_PLACE, 'answered_by' => $this->owner->id]);
        $this->home()->assertDontSee('Say what the business already does')->assertSee('See the steps');
    }

    public function test_something_late_comes_before_the_way_to_a_first_job(): void
    {
        $this->says(['stage' => 'idea']);
        $step = $this->runOf('testing-a-business-idea', $this->owner)->steps()->orderBy('position')->first();
        $step->update(['due_on' => '2027-01-08']);
        $this->home()->assertSeeInOrder(['Do this today', $step->title, 'Overdue since 8 Jan', 'Your way to the first paid job']);
    }

    public function test_a_business_made_since_is_not_told_about_an_office_it_never_had_and_is_told_when_it_moves(): void
    {
        $this->says(['stage' => 'idea']);
        $this->home()->assertSee('data-home-stage="skill"', false)->assertDontSee('data-home-notice', false);

        $this->says(['stage' => 'running']);
        $this->home()->assertSee('data-home-stage="next"', false)->assertSee('data-home-notice="moved"', false);
    }

    public function test_its_kind_of_business_answers_how_it_works_until_it_says_so_itself(): void
    {
        $this->says(['stage' => 'running']);
        $this->home()->assertSee('How does Dube Gardens work?');
        BusinessKind::choose($this->team, $this->owner, 'plumbing');
        $this->home()->assertDontSee('How does Dube Gardens work?')->assertSee('data-home-week', false);

        $this->post(route('business.home.works', $this->team), ['works' => 'projects']);
        $this->home()->assertSee('data-home-weeks', false);
    }

    public function test_the_panel_follows_how_the_business_works(): void
    {
        $this->home()->assertSee('How does Dube Gardens work?')->assertSee('data-home-week', false);

        foreach (['visits' => 'data-home-week', 'appointments' => 'Nothing is booked or due today', 'counter' => 'Write your opening and closing list', 'projects' => 'data-home-weeks'] as $works => $shows) {
            $this->post(route('business.home.works', $this->team), ['works' => $works])->assertSessionHasNoErrors();
            $this->home()->assertSee($shows, false)->assertDontSee('data-home-ask', false);
        }
        $this->post(route('business.home.works', $this->team), ['works' => 'magic'])->assertSessionHasErrors('works');
    }

    public function test_times_are_the_business_s_own_and_not_the_server_s(): void
    {
        $this->booking('2027-01-12 09:00:00');
        // 22:30 on Tuesday for the server is 00:30 on Wednesday for the business.
        $this->booking('2027-01-12 22:30:00', null, 'Sizwe Late');
        $page = $this->home()->assertSee('<b>11:00</b> Zanele Mokoena', false)->assertSee('<b>00:30</b> Sizwe Late', false)->getContent();
        $this->assertMatchesRegularExpression('/Wed 13.*Sizwe Late/s', $page);
        $this->assertDoesNotMatchRegularExpression('/Sizwe Late.*Wed 13/s', $page);

        $this->home(null, '?view=office')->assertSee('Today at 11:00')->assertSee('Tomorrow at 00:30');
    }

    public function test_the_owner_sees_who_has_what_and_what_nobody_has(): void
    {
        $thabo = $this->join('member');
        $given = $this->runOf('testing-a-business-idea', $thabo)->steps()->orderBy('position')->first();
        $given->update(['due_on' => '2027-01-08']);
        $loose = $this->runOf('researching-competitors')->steps()->orderBy('position')->first();
        $this->booking('2027-01-12 09:00:00', $thabo);

        $this->home()->assertSeeInOrder(['Who is doing what', 'Nobody has this yet', $loose->title, 'Thabo Nkosi', '1 late', '1 appointment today', $given->title, 'Late since 8 Jan']);
    }

    public function test_a_member_has_their_own_work_and_nothing_that_is_the_owner_s(): void
    {
        $thabo = $this->join('member');
        $other = $this->join('member', 'Naledi Khumalo');
        $mine = $this->runOf('testing-a-business-idea', $thabo)->steps()->orderBy('position')->first();
        $mine->update(['due_on' => '2027-01-13']);
        $theirs = $this->runOf('researching-competitors', $other)->steps()->orderBy('position')->first();
        $theirs->update(['due_on' => '2027-01-13', 'title' => 'A step that is only Naledi’s']);
        $this->booking('2027-01-13 09:00:00', $other);

        $this->home($thabo)->assertSee('Your work')->assertSee('Your next seven days')->assertSee($mine->title)
            ->assertDontSee('A step that is only Naledi’s')->assertDontSee('Zanele Mokoena')->assertDontSee('Naledi Khumalo')
            ->assertDontSee('data-home-people', false)->assertDontSee('Growing the business')->assertDontSee('data-home-office', false)->assertDontSee('Choose another homepage')->assertDontSee('data-home-ask', false)->assertDontSee('data-home-notice', false);
        $this->assertNull(JourneySetting::where('team_id', $this->team->id)->value('home_stage'), 'A member looking at the page changes nothing for the business.');
    }

    public function test_what_other_platforms_report_still_shows_before_the_plan(): void
    {
        config(['ecosystem.platforms.tasks.url' => 'https://tasks.example.test', 'ecosystem.trusted_domains' => ['example.test']]);
        DB::table('platform_entitlements')->insertOrIgnore(['team_id' => $this->team->id, 'platform_key' => 'tasks', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone', 'created_at' => now(), 'updated_at' => now()]);
        app(PlatformActivityFeed::class)->receive('tasks', $this->team, [['id' => 't1', 'title' => 'Order the compost', 'what' => 'Overdue since 9 Jan', 'url' => 'https://tasks.example.test/t/1', 'kind' => 'overdue', 'due' => '2027-01-09', 'priority' => 'high', 'at' => now()->toIso8601String()]], [], true);
        $this->home()->assertSeeInOrder(['What to do next', 'In tray', 'Order the compost', 'The next seven days']);
    }

    public function test_an_owner_who_keeps_the_office_is_still_told_when_the_business_moves_on(): void
    {
        $this->says(['stage' => 'idea']);
        $this->home();
        $this->post(route('business.home.view', $this->team), ['view' => 'office']);
        $this->says(['stage' => 'running']);
        $this->home()->assertSee('Building directory')->assertSee('You chose to keep the page you have')->assertSee('Show me the new page');
    }

    public function test_every_way_and_view_is_named(): void
    {
        $this->assertSame(['skill', 'next', 'people', 'office'], array_keys(HomeStage::VIEWS));
        $this->assertSame(['visits', 'appointments', 'counter', 'projects'], array_keys(HomeStage::WAYS));
    }
}
