<?php

namespace Tests\Feature\Workspace;

use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\User;
use App\Services\Workspace\Office;
use App\Services\Workspace\PlatformActivityFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Digital office, O2: the home lays the business out as an office. What needs this person comes first, from every platform, each line
 * opening the exact record on its platform signed in and in this company; then one department per business function, where a platform
 * that reports has a desk of its own figures and work, and one that does not report yet is one honest line.
 */
class OfficeHomeTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ecosystem.platforms.hr.url' => 'https://hr.example.test', 'ecosystem.trusted_domains' => ['example.test']]);
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(10, 0));

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Mahlangu Builders']);
        $this->member = User::factory()->create();
        $this->team->users()->attach($this->member, ['role' => 'member']);
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'hr', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->update(['state' => 'available']);
    }

    private function home(User $user): TestResponse
    {
        $user->forceFill(['current_team_id' => $this->team->id])->save();

        return $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    /** @param  list<array<string, mixed>>  $items */
    private function hr(array $items, ?array $summary = null, ?Team $team = null): void
    {
        app(PlatformActivityFeed::class)->receive('hr', $team ?? $this->team, $items, [], true, $summary);
    }

    /** @return array<string, mixed> */
    private function item(string $id, array $over = []): array
    {
        return $over + ['id' => $id, 'title' => 'Leave for Thandi, 22 Dec to 24 Dec', 'what' => 'Waiting for a decision', 'url' => 'https://hr.example.test/leave-requests/'.$id.'?tab=decide', 'at' => now()->subHour()->toIso8601String(), 'priority' => 'high', 'audience' => 'approvers'];
    }

    public function test_a_reporting_platform_has_a_desk_and_its_work_needs_the_owner(): void
    {
        $this->hr([$this->item('7', ['due' => '2026-12-12'])], [
            ['label' => 'Leave waiting', 'count' => 1, 'tone' => 'attention', 'audience' => 'approvers'],
            ['label' => 'People', 'count' => 14],
        ]);

        $page = $this->home($this->owner)
            ->assertSee('data-office-attention', false)->assertSee('1 thing needs you, from Dot.HR.')
            ->assertSee('In tray')->assertSee('Leave for Thandi, 22 Dec to 24 Dec')->assertSee('Waiting for a decision, in Dot.HR')
            ->assertSee('data-office-department="people"', false)->assertSee('data-office-card="hr"', false)
            ->assertSee('Leave, onboarding and certificates')->assertSee('Leave waiting')->assertSee('Due 12 Dec')
            ->assertSee('Online comes from InfoDot sign-ins, leave from Dot.HR.')->assertSee('Building directory')->assertSee('Due this week', false);

        // The line opens the exact record on Dot.HR, through InfoDot's launch, for this company.
        $link = route('platform.launch', ['platform' => 'hr', 'company' => $this->team->uuid, 'redirect' => '/leave-requests/7?tab=decide']);
        $page->assertSee(e($link), false);
    }

    public function test_each_person_sees_only_their_figures_and_work(): void
    {
        $this->hr([
            $this->item('7'),
            $this->item('8', ['title' => 'Your certificate expires', 'audience' => 'person', 'person' => $this->member->uuid]),
        ], [
            ['label' => 'Leave waiting', 'count' => 1, 'tone' => 'attention', 'audience' => 'approvers'],
            ['label' => 'People', 'count' => 14],
        ]);

        $this->home($this->member)
            ->assertSee('Your certificate expires')->assertSee('People')
            ->assertDontSee('Leave for Thandi')->assertDontSee('Leave waiting')->assertDontSee('Online comes from InfoDot sign-ins')->assertDontSee('data-workspace-people', false);
        $this->home($this->owner)->assertSee('Leave for Thandi')->assertDontSee('Your certificate expires');
    }

    public function test_a_platform_that_has_not_reported_is_one_line_and_another_company_never_shows(): void
    {
        $other = Team::factory()->create(['personal_team' => false]);
        PlatformEntitlement::create(['team_id' => $other->id, 'platform_key' => 'hr', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        $this->hr([$this->item('9', ['title' => 'Another company leave', 'audience' => 'everyone'])], [['label' => 'Their people', 'count' => 40]], $other);

        $this->home($this->owner)
            ->assertSee('data-office-idle="hr"', false)->assertSee('Its work will show here once it reports to InfoDot.')
            ->assertDontSee('data-office-card="hr"', false)->assertDontSee('Another company leave')->assertDontSee('Their people')
            ->assertSee('Nothing needs you right now.');
    }

    public function test_a_quiet_platform_says_so_and_a_platform_the_company_left_disappears(): void
    {
        $this->hr([$this->item('7')]);
        $this->travel(2)->days();
        $this->home($this->owner)->assertSee('data-office-card="hr"', false)->assertSee('Not reporting since 10 Dec');

        // A platform that cannot be reached keeps its desk, and says so instead of looking current.
        config(['ecosystem.platforms.hr.active' => false]);
        $this->home($this->owner)->assertSee('data-office-card="hr"', false)->assertSee('Dot.HR cannot be opened right now.');
        config(['ecosystem.platforms.hr.active' => true]);

        PlatformEntitlement::where('team_id', $this->team->id)->update(['status' => 'cancelled']);
        $this->home($this->owner)->assertDontSee('data-office-card="hr"', false)->assertDontSee('data-office-idle="hr"', false)->assertDontSee('Leave for Thandi');
    }

    public function test_attention_folds_after_eight_lines(): void
    {
        $this->hr(array_map(fn ($n) => $this->item((string) $n, ['title' => 'Leave request '.$n]), range(1, 10)));

        $this->home($this->owner)->assertSee('10 things need you, from Dot.HR.')->assertSee('Show 2 more')->assertSee('Leave request 10');
    }

    public function test_only_the_path_of_a_record_travels_through_the_launch(): void
    {
        $this->assertSame(
            route('platform.launch', ['platform' => 'hr', 'company' => $this->team->uuid, 'redirect' => '/people/4#notes']),
            Office::open('hr', 'https://hr.example.test/people/4#notes', $this->team),
        );
        $this->assertSame(route('platform.launch', ['platform' => 'hr', 'company' => $this->team->uuid]), Office::open('hr', null, $this->team));
    }

    public function test_the_yard_shows_the_week_who_is_in_and_how_fresh_each_platform_is(): void
    {
        // The lottery would sometimes clear the seeded sessions as expired, so it is off here.
        config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
        $this->hr([$this->item('l1', ['due' => '2026-12-12']), $this->item('l2', ['due' => '2026-12-07', 'title' => 'Old leave'])]);
        DB::table('sessions')->insert([
            ['id' => 'owner-session', 'user_id' => $this->owner->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => 'member-session', 'user_id' => $this->member->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => now()->subDay()->setTime(16, 5)->timestamp],
        ]);

        $this->home($this->owner)
            ->assertSee('This week, 7 to 13 December')
            ->assertSee('Today, Thu 10')->assertSee('1 overdue')->assertSee('1 due')
            ->assertSee('1 in, 1 out')->assertSee('Online now')->assertSee('Last seen')->assertSee('9 Dec, 16:05')
            ->assertSee('Notice board')->assertSee('Dot.HR reported');
    }

    public function test_a_member_does_not_see_when_colleagues_were_last_in(): void
    {
        // The lottery would sometimes clear the seeded sessions as expired, so it is off here.
        config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
        DB::table('sessions')->insert(['id' => 'owner-session', 'user_id' => $this->owner->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->home($this->member)->assertDontSee('Online now')->assertDontSee('Last seen')->assertSee('Notice board');
    }

    public function test_each_figure_says_what_it_was_last_week(): void
    {
        $this->travelTo(now()->subWeek());
        $this->hr([], [['label' => 'Leave waiting', 'count' => 3]]);
        $this->travelBack();
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(10, 0));
        $this->hr([], [['label' => 'Leave waiting', 'count' => 1], ['label' => 'People', 'count' => 9]]);

        $this->home($this->owner)->assertSee('Last week 3')->assertDontSee('Last week 9');
        $this->assertSame(3, DB::table('platform_figure_weeks')->count());
    }

    public function test_dot_hr_says_who_is_on_leave_and_only_managers_see_it(): void
    {
        $outsider = User::factory()->create();
        $result = app(PlatformActivityFeed::class)->receive('hr', $this->team, [], [], true, null, [
            ['person' => $this->member->uuid, 'until' => '2026-12-14'],
            ['person' => $outsider->uuid, 'until' => '2026-12-14'],
            ['person' => $this->owner->uuid, 'until' => '2026-02-30'],
        ]);

        $this->assertSame(1, $result['away']);
        $this->home($this->owner)->assertSee('On leave until 14 Dec')->assertSee('1 on leave');
        $this->home($this->member)->assertDontSee('On leave until');

        // A later report without the list keeps it; leave that has ended is not shown.
        app(PlatformActivityFeed::class)->receive('hr', $this->team, [], [], true);
        $this->home($this->owner)->assertSee('On leave until 14 Dec');
        $this->travelTo(now()->setDate(2026, 12, 15));
        $this->home($this->owner)->assertDontSee('On leave until');
    }

    public function test_only_dot_hr_may_say_who_is_away(): void
    {
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'tasks', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        $result = app(PlatformActivityFeed::class)->receive('tasks', $this->team, [], [], true, null, [['person' => $this->member->uuid, 'until' => '2026-12-14']]);

        $this->assertArrayNotHasKey('away', $result);
        $this->home($this->owner)->assertDontSee('On leave until');
    }
}
