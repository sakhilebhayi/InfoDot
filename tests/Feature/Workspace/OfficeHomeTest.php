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
            ->assertSee('Needs your attention')->assertSee('Leave for Thandi, 22 Dec to 24 Dec')->assertSee('Waiting for a decision, in Dot.HR')
            ->assertSee('data-office-department="people"', false)->assertSee('data-office-card="hr"', false)
            ->assertSee('Leave, onboarding and certificates')->assertSee('Leave waiting')->assertSee('Due 12 Dec')
            ->assertSee('Who works here');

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
            ->assertDontSee('Leave for Thandi')->assertDontSee('Leave waiting')->assertDontSee('Who works here');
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
}
