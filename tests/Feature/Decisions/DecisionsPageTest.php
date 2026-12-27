<?php

namespace Tests\Feature\Decisions;

use App\Models\Booking;
use App\Models\BusinessProcess;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessService;
use App\Services\Workspace\PlatformActivityFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Booking\BuildsBookingBusinesses;
use Tests\TestCase;

/**
 * Business Operating System R5: one list of what waits for a person's decision, from InfoDot and the Dot platforms. A row reaches only
 * someone who can decide it, and the page decides nothing itself.
 */
class DecisionsPageTest extends TestCase
{
    use BuildsBookingBusinesses;
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    private User $manager;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(10, 0));
        config(['ecosystem.trusted_domains' => ['example.test']] + collect(['hr', 'finance', 'sheet', 'tasks', 'forms'])->mapWithKeys(fn ($p) => ["ecosystem.platforms.$p.url" => "https://$p.example.test"])->all());
        [$this->team, $this->owner] = $this->business();
        $this->manager = $this->member($this->team, 'manager', 'Mpho Manager');
        $this->member = $this->member($this->team, 'member', 'Lindi Member');
        $this->open();
        foreach (['hr', 'finance', 'sheet', 'tasks', 'forms'] as $platform) {
            PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => $platform, 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        }
    }

    private function open(string $state = 'available'): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['decisions', 'workspace'])->update(['state' => $state]);
        $this->app->forgetScopedInstances();
    }

    /** The page's own part, without the menus around it. */
    private function page(User $user, ?Team $team = null): string
    {
        // As a new request would: nothing the last one worked out is kept.
        $this->app->forgetScopedInstances();
        Route::getRoutes()->getByName('business.decisions')?->flushController();
        $html = (string) $this->actingAs($user->fresh())->get(route('business.decisions', $team ?? $this->team))->assertOk()->getContent();

        return html_entity_decode(substr($html, (int) strpos($html, '<h1'), (int) strpos($html, '</aside>') - (int) strpos($html, '<h1')), ENT_QUOTES);
    }

    /** @param  list<array<string, mixed>>  $items */
    private function report(string $platform, array $items, ?array $summary = null): void
    {
        $this->assertSame(count($items), app(PlatformActivityFeed::class)->receive($platform, $this->team, $items, [], true, $summary)['saved'] ?? null);
    }

    /** @return array<string, mixed> */
    private function item(string $platform, string $title, array $over = []): array
    {
        return $over + ['id' => md5($title), 'title' => $title, 'what' => 'Waiting for a decision', 'kind' => 'approval', 'url' => "https://$platform.example.test/requests/7",
            'at' => now()->subDay()->toIso8601String(), 'priority' => 'high', 'audience' => 'approvers'];
    }

    private function draft(string $name): BusinessProcess
    {
        $service = app(ProcessService::class);
        $process = $service->create($this->team, $this->manager, ['name' => $name, 'steps' => [
            ['title' => 'Do the work of '.$name, 'role' => 'member', 'approval' => false], ['title' => 'Check the result of '.$name, 'role' => null, 'approval' => true],
        ]]);
        $service->submit($process->draft, $this->manager);

        return $process->fresh();
    }

    private function runOf(BusinessProcess $process, array $people = []): ProcessRun
    {
        app(ProcessService::class)->approve($process->draft, $this->owner);

        return app(ProcessService::class)->startRun($process->fresh(), $this->manager, null, $people);
    }

    public function test_while_the_switch_is_off_the_page_is_not_there_and_nothing_links_to_it(): void
    {
        $this->open('development');
        $this->actingAs($this->owner)->get(route('business.decisions', $this->team))->assertNotFound();
        $this->app->forgetScopedInstances();
        $this->actingAs($this->owner)->get(route('business.processes', $this->team))->assertOk()->assertDontSee(route('business.decisions', $this->team));

        $this->open();
        $this->actingAs($this->owner)->get(route('business.processes', $this->team))->assertOk()->assertSee(route('business.decisions', $this->team));
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('See the decisions waiting for you');
    }

    public function test_only_people_in_the_business_open_it(): void
    {
        [$other, $stranger] = $this->business(name: 'Another firm');
        $this->draft('Paying suppliers');

        $this->actingAs($stranger)->get(route('business.decisions', $this->team))->assertNotFound();
        $this->assertStringNotContainsString('Paying suppliers', $this->page($stranger, $other));
        $personal = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => true]);
        $this->actingAs($this->owner)->get(route('business.decisions', $personal))->assertNotFound();
    }

    public function test_a_draft_reaches_the_owner_and_its_writer_sees_it_as_asked_for(): void
    {
        $process = $this->draft('Paying suppliers');
        $retired = $this->draft('Old way of working');
        $retired->update(['status' => BusinessProcess::RETIRED]);

        $owner = $this->page($this->owner);
        $this->assertStringContainsString('Approve Paying suppliers', $owner);
        $this->assertStringContainsString(route('business.processes.draft', [$this->team, $process]), $owner);
        $this->assertStringNotContainsString('Old way of working', $owner);

        $manager = $this->page($this->manager);
        $this->assertStringNotContainsString('Approve Paying suppliers', $manager);
        $this->assertStringContainsString('You asked for', $manager);
        $this->assertStringContainsString('Paying suppliers', $manager);
        $this->assertStringNotContainsString('Paying suppliers', $this->page($this->member));

        app(ProcessService::class)->approve($process->draft, $this->owner);
        $this->assertStringNotContainsString('Paying suppliers', $this->page($this->owner));
    }

    public function test_a_sign_off_shows_when_asked_for_or_when_its_turn_comes_for_the_person_it_was_given_to(): void
    {
        $run = $this->runOf($this->draft('Closing the month'), [$this->member->id]);
        [$work, $check] = $run->steps()->orderBy('position')->get()->all();
        $this->assertStringNotContainsString('Sign off', $this->page($this->owner));

        app(ProcessService::class)->askSignOff($check, $this->member);
        $this->assertStringContainsString('Sign off Check the result of Closing the month', $this->page($this->owner));
        $this->assertStringContainsString('Sign-off in Closing the month', $this->page($this->member));

        // Given to the owner, and nobody asked: it waits for the step before it.
        $check->refresh()->forceFill(['sign_off_asked_at' => null, 'sign_off_asked_by' => null, 'assignee_id' => $this->owner->id])->save();
        $this->assertStringNotContainsString('Sign off Check', $this->page($this->owner));
        $work->forceFill(['done_at' => now()])->save();
        $this->assertStringContainsString('Sign off Check the result of Closing the month', $this->page($this->owner));
        // Given to nobody, it still needs an answer from the people who approve, and from no one else.
        $check->forceFill(['assignee_id' => null])->save();
        $this->assertStringContainsString('Sign off Check the result of Closing the month', $this->page($this->owner));
        $this->assertStringNotContainsString('Sign off Check', $this->page($this->manager));
        $check->forceFill(['done_at' => now()])->save();
        $this->assertStringNotContainsString('Sign off Check', $this->page($this->owner));
    }

    public function test_appointment_requests_reach_whoever_may_answer_them(): void
    {
        $type = $this->type($this->team);
        $provider = $this->provider($this->team, $this->member);
        $this->book($type)->update(['status' => Booking::PENDING, 'customer_name' => 'Sipho New']);
        $this->book($type, $provider)->update(['customer_name' => 'Zanele Move', 'reschedule_requested_at' => now()]);
        $this->book($type)->update(['customer_name' => 'Settled Person']);

        foreach ([$this->owner, $this->manager] as $person) {
            $page = $this->page($person);
            $this->assertStringContainsString('Answer the appointment request from Sipho New', $page);
            $this->assertStringContainsString('Answer the request to move the appointment of Zanele Move', $page);
            $this->assertStringNotContainsString('Settled Person', $page);
        }

        $provider = $this->page($this->member);
        $this->assertStringContainsString('Zanele Move', $provider);
        $this->assertStringNotContainsString('Sipho New', $provider);

        $this->feature('development');
        $this->assertStringNotContainsString('Sipho New', $this->page($this->owner));
    }

    public function test_a_platforms_request_reaches_only_the_person_it_is_for(): void
    {
        $this->report('hr', [$this->item('hr', 'Leave for Thandi')]);
        $this->report('sheet', [
            $this->item('sheet', 'Approve the workbook: Budget', ['audience' => 'person', 'person' => $this->member->uuid]),
            $this->item('sheet', 'Approve the workbook: Stock', ['audience' => 'person', 'person' => $this->owner->uuid]),
            $this->item('sheet', 'A comment to answer', ['kind' => 'reply']),
            $this->item('sheet', 'Sent to the whole business', ['audience' => 'everyone']),
        ]);

        $owner = $this->page($this->owner);
        $this->assertStringContainsString('Leave for Thandi', $owner);
        $this->assertStringContainsString('Stock', $owner);
        $this->assertStringNotContainsString('Budget', $owner);
        $this->assertStringNotContainsString('A comment to answer', $owner);
        $this->assertStringContainsString(e(route('platform.launch', ['platform' => 'hr', 'company' => $this->team->uuid, 'redirect' => '/requests/7'])), e($owner));

        $member = $this->page($this->member);
        $this->assertStringContainsString('Budget', $member);
        $this->assertStringContainsString('Sent to the whole business', $owner);
        $this->assertStringNotContainsString('Sent to the whole business', $member);
        $this->assertStringNotContainsString('Leave for Thandi', $member);

        // A platform limited to selected people shows nothing to the rest.
        PlatformEntitlement::where('platform_key', 'sheet')->update(['access_mode' => 'selected']);
        $this->assertStringNotContainsString('Budget', $this->page($this->member));
    }

    public function test_it_says_when_a_platform_holds_more_than_is_listed_and_when_it_went_quiet(): void
    {
        $count = fn (int $n) => [['label' => 'Approvals waiting', 'count' => $n, 'tone' => 'warning', 'audience' => 'approvers', 'url' => 'https://finance.example.test/controls/approvals']];
        $this->report('finance', [$this->item('finance', 'Approve bill: Timber')], $count(1));
        $this->assertStringNotContainsString('waiting in the whole business', $this->page($this->owner));

        $this->report('finance', [$this->item('finance', 'Approve bill: Timber')], $count(4));
        $page = $this->page($this->owner);
        $this->assertStringContainsString('counts 4 waiting in the whole business', $page);
        $this->assertStringNotContainsString('Last reported', $page);
        $this->assertStringNotContainsString('4 waiting', $this->page($this->member));

        $this->travel(3)->days();
        $this->assertStringContainsString('Last reported 20 Nov 2026, 10:00', $this->page($this->owner));
    }

    public function test_spending_limits_stay_in_finance_and_only_the_people_who_set_them_get_the_link(): void
    {
        $this->assertStringNotContainsString('Spending limits', $this->page($this->owner));
        $this->report('finance', []);
        $this->report('tasks', []);
        $this->report('forms', []);

        $owner = $this->page($this->owner);
        $this->assertStringContainsString('Spending limits', $owner);
        $this->assertStringContainsString('redirect=%2Fcontrols%2Fpolicies', $owner);
        $this->assertStringContainsString('Look for them in Dot.Tasks', $owner);
        $this->assertStringContainsString('in your In tray and in Dot.Forms', $this->page($this->member));
        $this->assertStringNotContainsString('Spending limits', $this->page($this->manager));
    }

    public function test_dated_rows_come_first_then_the_longest_waiting(): void
    {
        $this->report('hr', [
            $this->item('hr', 'Asked last', ['at' => now()->subHour()->toIso8601String()]),
            $this->item('hr', 'Asked first', ['at' => now()->subWeek()->toIso8601String()]),
            $this->item('hr', 'Starts soon', ['due' => '2026-11-22', 'at' => now()->subHour()->toIso8601String()]),
        ]);

        $page = $this->page($this->owner);
        $this->assertLessThan(strpos($page, 'Asked first'), strpos($page, 'Starts soon'));
        $this->assertLessThan(strpos($page, 'Asked last'), strpos($page, 'Asked first'));
    }

    public function test_the_page_stays_quick_with_many_rows(): void
    {
        $this->report('hr', [$this->item('hr', 'Leave 0')]);
        $this->draft('Process 0');
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->page($this->owner);

            return count(DB::getQueryLog());
        };
        $few = $count();

        $this->report('hr', array_map(fn ($n) => $this->item('hr', 'Leave '.$n), range(1, 40)));
        foreach (range(1, 10) as $n) {
            $this->draft('Process '.$n);
        }
        $this->assertLessThanOrEqual($few + 2, $count());
    }
}
