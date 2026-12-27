<?php

namespace Tests\Feature\Workspace;

use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlement;
use App\Models\PlatformUserAccess;
use App\Models\Team;
use App\Models\User;
use App\Services\Workspace\Office;
use App\Services\Workspace\PlatformActivityFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Digital office, O6: the twelve situations the brief asks the office to be tried in (section 14, phase 7), each with a test business
 * made here and nothing else. Every figure and line comes from a platform report received the way the platforms send it, so each case
 * also proves the office shows only what was reported, only to whom it was reported for, and only for the business in view.
 */
class OfficeScenariosTest extends TestCase
{
    use RefreshDatabase;

    /** The platforms that report to the office (O3 to O5), each on its own test host. */
    private const REPORTING = ['tasks', 'projects', 'finance', 'files', 'docs', 'sheet', 'hr', 'engage', 'pulse', 'forms', 'emall', 'analytics', 'assets', 'agents', 'press', 'design'];

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $hosts = ['ecosystem.trusted_domains' => ['example.test']];
        foreach (self::REPORTING as $platform) {
            $hosts['ecosystem.platforms.'.$platform.'.url'] = 'https://'.$platform.'.example.test';
            $hosts['ecosystem.platforms.'.$platform.'.active'] = true;
        }
        config($hosts);
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(10, 0));
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->update(['state' => 'available']);

        $this->owner = User::factory()->create();
        $this->team = $this->business('Mahlangu Builders', $this->owner);
    }

    private function business(string $name, User $owner): Team
    {
        return Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => $name]);
    }

    private function holds(string $platform, ?Team $team = null, string $mode = 'everyone'): void
    {
        PlatformEntitlement::create(['team_id' => ($team ?? $this->team)->id, 'platform_key' => $platform, 'status' => 'active', 'source' => 'free', 'access_mode' => $mode]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<array<string, mixed>>|null  $summary
     */
    private function reports(string $platform, array $items, ?array $summary = null, ?Team $team = null): void
    {
        app(PlatformActivityFeed::class)->receive($platform, $team ?? $this->team, $items, [], true, $summary);
    }

    /** @return array<string, mixed> */
    private function item(string $platform, string $id, string $title, array $over = []): array
    {
        return $over + ['id' => $id, 'title' => $title, 'what' => 'Waiting', 'url' => 'https://'.$platform.'.example.test/records/'.$id,
            'at' => now()->subHour()->toIso8601String(), 'priority' => 'normal', 'audience' => 'everyone'];
    }

    private function home(User $user, ?Team $team = null): TestResponse
    {
        $user->forceFill(['current_team_id' => ($team ?? $this->team)->id])->save();

        // A fresh copy, as a new request would load: the business in view is never one remembered from the last visit.
        return $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    }

    private function member(string $role = 'member', ?Team $team = null): User
    {
        $user = User::factory()->create();
        ($team ?? $this->team)->users()->attach($user, ['role' => $role]);

        return $user;
    }

    /**
     * 1. A business that has just registered: the office opens, honest and empty. The free core every business holds (Tasks, Finance,
     * Files, Docs) is one line each until it reports, never a desk of zeros; the only desk is InfoDot's own front desk.
     */
    public function test_1_a_newly_registered_business(): void
    {
        $page = $this->home($this->owner)
            ->assertSee('data-workspace', false)->assertSee('Mahlangu Builders')
            ->assertSee('Nothing needs you right now.')->assertSee('data-office-department="customers"', false);

        foreach (['tasks', 'finance', 'files', 'docs'] as $core) {
            $page->assertSee('data-office-idle="'.$core.'"', false)->assertDontSee('data-office-card="'.$core.'"', false);
        }
        $this->assertSame(['infodot'], $this->markers($page, 'card'));
    }

    /** 2. A business with nothing outstanding: each card says so in its own words, with its figures, and nothing is invented. */
    public function test_2_a_business_with_no_outstanding_activities(): void
    {
        $this->holds('tasks');
        $this->holds('finance');
        $this->reports('tasks', [], [['label' => 'Open tasks', 'count' => 0]]);
        $this->reports('finance', [], [['label' => 'Invoices overdue', 'count' => 0, 'audience' => 'approvers']]);

        $this->home($this->owner)
            ->assertSee('Nothing needs you right now.')
            ->assertSee('data-office-card="tasks"', false)->assertSee('No task is overdue or due today.')
            ->assertSee('data-office-card="finance"', false)->assertSee('No invoice or bill needs attention.')
            ->assertSee('Open tasks')->assertSee('Invoices overdue');
    }

    /** 3. Several overdue tasks: they lead, say they are overdue, and each opens its own task on Dot.Tasks for this business. */
    public function test_3_a_business_with_several_overdue_tasks(): void
    {
        $this->holds('tasks');
        $this->reports('tasks', [
            $this->item('tasks', '1', 'Send the delivery note', ['kind' => 'overdue', 'due' => '2026-12-07', 'priority' => 'high']),
            $this->item('tasks', '2', 'Pay the plumber', ['kind' => 'overdue', 'due' => '2026-12-09', 'priority' => 'high']),
            $this->item('tasks', '3', 'Order bricks', ['kind' => 'overdue', 'due' => '2026-12-08', 'priority' => 'high']),
            $this->item('tasks', '4', 'Plan January', ['due' => '2026-12-20']),
        ], [['label' => 'Overdue', 'count' => 3, 'tone' => 'attention']]);

        $page = $this->home($this->owner)->assertSee('3 things need you, from Dot.Tasks.')
            ->assertSeeInOrder(['Send the delivery note', 'Order bricks', 'Pay the plumber'])->assertSee('Overdue');
        $page->assertSee(e(Office::open('tasks', 'https://tasks.example.test/records/1', $this->team)), false);
    }

    /** 4. Outstanding invoices: the money figures and invoices are for the owners and admins, never for a member. */
    public function test_4_a_business_with_outstanding_invoices(): void
    {
        $this->holds('finance');
        $this->reports('finance', [
            $this->item('finance', 'inv-104', 'Invoice INV-104 to Sizwe Hardware, 12 days overdue', ['kind' => 'overdue', 'due' => '2026-11-28', 'priority' => 'high', 'audience' => 'approvers']),
        ], [['label' => 'Invoices overdue', 'count' => 1, 'tone' => 'attention', 'audience' => 'approvers'], ['label' => 'Invoices sent this month', 'count' => 6, 'audience' => 'approvers']]);
        $member = $this->member();

        $this->home($this->owner)->assertSee('Invoice INV-104 to Sizwe Hardware, 12 days overdue')->assertSee('Invoices overdue')->assertSee('1 thing needs you, from Dot.Finance.');
        $this->home($member)->assertDontSee('INV-104')->assertDontSee('Invoices overdue')->assertDontSee('Invoices sent this month');
    }

    /** 5. Customers waiting: Pulse and Forms sit with the front desk under customers, and their work needs the person it was sent for. */
    public function test_5_a_business_with_active_customer_enquiries(): void
    {
        $this->holds('pulse');
        $this->holds('forms');
        $this->reports('pulse', [$this->item('pulse', 'c1', 'A customer is waiting for a reply', ['kind' => 'reply', 'priority' => 'high'])], [['label' => 'Waiting for a reply', 'count' => 1, 'tone' => 'attention']]);
        $this->reports('forms', [$this->item('forms', 's1', '2 new submissions: Quote request', ['kind' => 'review'])]);

        $page = $this->home($this->owner);
        $customers = $this->section($page, 'customers');
        $this->assertStringContainsString('data-office-card="pulse"', $customers);
        $this->assertStringContainsString('data-office-card="forms"', $customers);
        $page->assertSee('A customer is waiting for a reply')->assertSee('2 new submissions: Quote request');
    }

    /** 6. Several projects running: the card shows the figures and the first items, and says how many more wait on the platform. */
    public function test_6_a_business_with_multiple_active_projects(): void
    {
        $this->holds('projects');
        $this->reports('projects', array_map(fn ($n) => $this->item('projects', 'm'.$n, 'Milestone '.$n.' is due', ['kind' => 'due_soon', 'due' => '2026-12-1'.$n]), range(1, 5)),
            [['label' => 'Active projects', 'count' => 4], ['label' => 'Milestones this week', 'count' => 5]]);

        $card = $this->card($this->home($this->owner), 'projects');
        $this->assertStringContainsString('Active projects', $card);
        $this->assertStringContainsString('Milestone 1 is due', $card);
        $this->assertStringNotContainsString('Milestone 4 is due', $card, 'A card shows the first '.Office::CARD_ITEMS.' items');
    }

    /** 7. Employees and HR work: leave waits for the managers, a person's own certificate only for that person. */
    public function test_7_a_business_with_employees_and_pending_hr_activities(): void
    {
        $this->holds('hr');
        $thandi = $this->member();
        $this->reports('hr', [
            $this->item('hr', 'leave-7', 'Leave for Thandi, 22 to 24 Dec', ['kind' => 'approval', 'priority' => 'high', 'audience' => 'approvers']),
            $this->item('hr', 'cert-2', 'Your first aid certificate expires', ['kind' => 'due_soon', 'audience' => 'person', 'person' => $thandi->uuid]),
        ], [['label' => 'Leave waiting', 'count' => 1, 'audience' => 'approvers'], ['label' => 'People', 'count' => 12]]);

        $this->home($this->owner)->assertSee('Leave for Thandi, 22 to 24 Dec')->assertDontSee('Your first aid certificate expires');
        $this->home($thandi)->assertSee('Your first aid certificate expires')->assertDontSee('Leave for Thandi')->assertDontSee('Leave waiting')->assertSee('People');
    }

    /** 8. Many platforms: every one the business holds has its desk in the department it serves, with its official logo. */
    public function test_8_a_business_using_many_connected_dot_platforms(): void
    {
        // About how each platform opens once it is open: lift the getting-ready hold of 2026-12-11 first.
        PlatformCatalogue::whereIn('key', ['mines', 'emall', 'ehail', 'auction'])->update(['operational_status' => 'operational']);
        foreach (self::REPORTING as $platform) {
            $this->holds($platform);
            $this->reports($platform, [$this->item($platform, 'x', 'Work from '.$platform)], [['label' => 'Figure from '.$platform, 'count' => 1]]);
        }

        $page = $this->home($this->owner);
        foreach (Office::DEPARTMENTS as $key => $department) {
            $section = $this->section($page, $key);
            foreach ($department['platforms'] as $platform) {
                $this->assertStringContainsString('data-office-card="'.$platform.'"', $section, $platform.' sits in '.$department['label']);
                $this->assertNotNull(Office::logo($platform), $platform.' has its official logo');
            }
        }
        $page->assertSee('Figure from analytics')->assertSee('Work from design');

        // On a phone the page reads in source order: what needs the person comes before the departments, and People and the notice
        // board come after them. The notice board folds the platforms that reported as they should into one line.
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, 'data-office-department="work"'), strpos($html, 'data-office-attention'));
        $this->assertLessThan(strpos($html, 'data-workspace-activity'), strpos($html, 'data-office-department="journey"'));
        $page->assertSee(count(self::REPORTING).' platforms reported, the last at');
    }

    /** 9. One person, two businesses: the office is always the business in view, and switching changes all of it. */
    public function test_9_a_user_managing_multiple_businesses(): void
    {
        $other = $this->business('Khumalo Catering', $this->owner);
        $this->holds('tasks');
        $this->holds('tasks', $other);
        $this->reports('tasks', [$this->item('tasks', 'b1', 'Builders: pour the slab', ['priority' => 'high'])], [['label' => 'Builders figure', 'count' => 2]]);
        $this->reports('tasks', [$this->item('tasks', 'c1', 'Catering: buy the chafing dishes', ['priority' => 'high'])], [['label' => 'Catering figure', 'count' => 7]], $other);

        $this->home($this->owner)->assertSee('Builders: pour the slab')->assertSee('Builders figure')->assertDontSee('chafing dishes')->assertDontSee('Catering figure');
        $this->home($this->owner, $other)->assertSee('Catering: buy the chafing dishes')->assertSee('Catering figure')->assertDontSee('pour the slab')->assertDontSee('Builders figure');
    }

    /**
     * 10. An employee with restricted access: a platform the owner limited to selected people is not on their desk, figures, items and
     * all, even items and figures meant for everyone. (The free core cannot be limited, so Dot.HR stands in for an optional platform.)
     */
    public function test_10_an_employee_with_restricted_access(): void
    {
        $this->holds('hr', mode: PlatformEntitlement::SELECTED);
        $this->holds('tasks');
        $this->reports('hr', [$this->item('hr', 'h1', 'Staff meeting notes for everyone')], [['label' => 'People on the roster', 'count' => 3]]);
        $this->reports('tasks', [$this->item('tasks', 't1', 'A task for everyone')]);
        $clerk = $this->member();
        $supervisor = $this->member();
        PlatformUserAccess::create(['team_id' => $this->team->id, 'platform_key' => 'hr', 'user_id' => $supervisor->id]);

        $this->home($clerk)->assertSee('A task for everyone')
            ->assertDontSee('data-office-card="hr"', false)->assertDontSee('data-office-idle="hr"', false)
            ->assertDontSee('Staff meeting notes for everyone')->assertDontSee('People on the roster');
        $this->home($supervisor)->assertSee('data-office-card="hr"', false)->assertSee('Staff meeting notes for everyone')->assertSee('People on the roster');
        $this->home($this->owner)->assertSee('data-office-card="hr"', false);

        // The company's full activity page holds to the same rule.
        $this->actingAs($clerk->fresh())->get(route('business.activity', $this->team))->assertOk()->assertSee('A task for everyone')->assertDontSee('Staff meeting notes for everyone');
        $this->actingAs($supervisor->fresh())->get(route('business.activity', $this->team))->assertOk()->assertSee('Staff meeting notes for everyone');
    }

    /** 11. Platforms temporarily unavailable or silent: the desk stays and says so, instead of looking current. */
    public function test_11_a_business_with_temporarily_unavailable_platforms(): void
    {
        $this->holds('hr');
        $this->holds('tasks');
        $this->reports('hr', [$this->item('hr', 'h1', 'Leave request')]);
        $this->reports('tasks', [$this->item('tasks', 't1', 'Old task')]);
        $this->travel(2)->days();
        $this->reports('hr', [$this->item('hr', 'h1', 'Leave request')]);
        config(['ecosystem.platforms.hr.active' => false]);

        $this->home($this->owner)
            ->assertSee('data-office-card="hr"', false)->assertSee('Dot.HR cannot be opened right now.')
            ->assertSee('data-office-card="tasks"', false)->assertSee('Not reporting since 10 Dec');
    }

    /** 12. Platforms not activated: they are not on the office at all, and one held but silent is a single honest line. */
    public function test_12_a_business_that_has_not_activated_certain_platforms(): void
    {
        $this->holds('tasks');
        $this->reports('tasks', []);
        $this->holds('press');
        $other = $this->business('Someone else', User::factory()->create());
        $this->holds('engage', $other);
        $this->reports('engage', [$this->item('engage', 'z', 'Not this business', ['priority' => 'high'])], [['label' => 'Their engagements', 'count' => 5]], $other);

        $page = $this->home($this->owner)
            ->assertSee('data-office-card="tasks"', false)
            ->assertSee('data-office-idle="press"', false)->assertSee('Its work will show here once it reports to InfoDot.')
            ->assertDontSee('data-office-card="engage"', false)->assertDontSee('data-office-idle="engage"', false)
            ->assertDontSee('Not this business')->assertDontSee('Their engagements');
        $this->assertEmpty(array_intersect(['engage', 'pulse', 'forms', 'emall', 'hr', 'projects', 'analytics', 'assets', 'agents', 'design', 'sheet'],
            array_merge($this->markers($page, 'card'), $this->markers($page, 'idle'))), 'No platform the business has not activated is on its office');
    }

    /** @return list<string> the platforms with a desk ('card') or a single line ('idle') on the page */
    private function markers(TestResponse $page, string $type): array
    {
        preg_match_all('/data-office-'.$type.'="(\\w+)"/', (string) $page->getContent(), $found);

        return array_values(array_unique($found[1]));
    }

    /** The markup of one department, from its marker to the next one. */
    private function section(TestResponse $page, string $key): string
    {
        $html = (string) $page->getContent();
        $start = strpos($html, 'data-office-department="'.$key.'"');
        $this->assertNotFalse($start, 'The '.$key.' department is shown');
        $next = strpos($html, 'data-office-department="', $start + 10);

        return substr($html, $start, $next === false ? null : $next - $start);
    }

    /** The markup of one platform card, from its marker to the next card or department. */
    private function card(TestResponse $page, string $platform): string
    {
        $html = (string) $page->getContent();
        $start = strpos($html, 'data-office-card="'.$platform.'"');
        $this->assertNotFalse($start, 'The '.$platform.' card is shown');
        $ends = array_filter([strpos($html, 'data-office-card="', $start + 10), strpos($html, 'data-office-department="', $start + 10)]);

        return substr($html, $start, $ends === [] ? null : min($ends) - $start);
    }
}
