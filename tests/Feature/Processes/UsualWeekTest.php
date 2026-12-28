<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessKind;
use App\Models\BusinessMilestone;
use App\Models\BusinessProcess;
use App\Models\JourneySetting;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\ProcessInsights;
use App\Services\Journey\WorkList;
use App\Services\Processes\ProcessService;
use App\Services\Week\Repeats;
use App\Services\Week\UsualWeek;
use App\Services\Week\WeeklyReview;
use App\Services\Workspace\CompanyActivity;
use App\Services\Workspace\HomeStage;
use App\Services\Workspace\Workspace;
use App\Support\BusinessKinds;
use App\Support\Processes\TemplateDrafts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Guided onboarding G7: the lists that usually come round in each kind of business: who is shown which, taking one up, and ticking it off. */
class UsualWeekTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        // A Wednesday.
        $this->on('2027-01-13 08:00');
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create(['name' => 'Lindiwe Dube']);
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Dube Trading']);
        $this->member = $this->join('member');
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->switches(['journey_desk', 'workspace', 'work_list', 'home_stages', 'the_week', 'usual_week'], 'available');
    }

    /** A time in South Africa. */
    private function on(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Africa/Johannesburg'));
        app()->forgetScopedInstances();
    }

    /** @param  list<string>  $keys */
    private function switches(array $keys, string $state): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', $keys)->update(['state' => $state]);
        app()->forgetScopedInstances();
    }

    private function join(string $role): User
    {
        $user = User::factory()->create(['name' => 'Thabo '.$role, 'current_team_id' => $this->team->id]);
        $this->team->users()->attach($user, ['role' => $role]);

        return $user;
    }

    private function page(?User $as = null): TestResponse
    {
        return $this->actingAs(($as ?? $this->owner)->fresh())->get(route('business.usual', $this->team));
    }

    private function take(string $list, string $days, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->post(route('business.usual.take', $this->team), ['list' => $list, 'days' => $days]);
    }

    /** The homepage by stage, which needs a library, for a business that sells over the counter. */
    private function homepage(): void
    {
        TemplateDrafts::load(database_path('processes/templates_batch1_a.php'));
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        JourneySetting::updateOrCreate(['team_id' => $this->team->id], ['works' => 'counter', 'home_view' => 'next']);
    }

    private function process(string $list): BusinessProcess
    {
        return BusinessProcess::where('team_id', $this->team->id)->where('usual', $list)->latest('id')->firstOrFail();
    }

    private function openRun(string $list): ProcessRun
    {
        return $this->process($list)->runs()->where('status', ProcessRun::OPEN)->sole();
    }

    /**
     * Saves a page opened just now, or one that still showed `$shown` as ticked.
     *
     * @param  list<int>  $positions
     * @param  list<int>|null  $shown
     */
    private function tick(ProcessRun $run, array $positions, ?User $as = null, ?array $shown = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->post(route('business.usual.tick', [$this->team, $run]), ['done' => $positions, 'was' => $shown ?? $run->steps()->whereNotNull('done_at')->pluck('position')->all()]);
    }

    public function test_every_kind_of_business_has_its_lists_and_every_list_is_used(): void
    {
        $all = UsualWeek::all();
        $kinds = array_merge(...array_column($all['groups'], 'kinds'));

        $this->assertEqualsCanonicalizing(array_keys(BusinessKinds::all()), $kinds, 'Every kind of business is in exactly one group.');
        $used = array_merge($all['always'], ...array_column($all['groups'], 'lists'), ...array_values($all['works']));
        $this->assertEqualsCanonicalizing(array_keys($all['lists']), array_values(array_unique($used)));

        foreach ($all['lists'] as $key => $list) {
            $this->assertContains($list['rhythm'], ['daily', 'weekly'], $key);
            $this->assertGreaterThanOrEqual(5, count($list['lines']), $key);
            $this->assertLessThanOrEqual(8, count($list['lines']), $key);
            $this->assertSame($list['lines'], array_unique($list['lines']), $key);
            foreach ([$list['name'], $list['when'], $list['why'], ...$list['lines']] as $words) {
                $this->assertLessThanOrEqual(120, mb_strlen($words), $words);
                // No amounts or limits, which differ from business to business, and nothing said to be the law.
                $this->assertDoesNotMatchRegularExpression('/\d|\b(must by law|legally|required by law|free)\b|—/i', $words);
            }
        }

        foreach ($all['groups'] as $name => $group) {
            $this->assertContains('weekly', array_map(fn (string $l): string => $all['lists'][$l]['rhythm'], $group['lists']), $name.' has weekly work');
        }
    }

    public function test_the_library_part_names_real_processes_that_have_a_rhythm(): void
    {
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }

        foreach (array_keys(UsualWeek::all()['library']) as $slug) {
            $this->assertNotNull(Repeats::usually($slug), $slug);
            $this->assertTrue(ProcessTemplate::where('slug', $slug)->exists(), $slug);
        }

        // Nothing unpublished is offered, and what is published only when what the business said makes it fit.
        $this->page()->assertOk()->assertDontSee('Longer work that comes round');
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        $this->page()->assertDontSee('Longer work that comes round');
        $this->team->profileOrNew()->forceFill(['offering' => 'products'])->save();
        $this->page()->assertSee('Longer work that comes round')->assertSee(ProcessTemplate::where('slug', 'monthly-stock-count')->value('title'))->assertDontSee('EMP201');
    }

    public function test_the_lists_follow_the_kind_of_business_then_how_it_works(): void
    {
        $this->page()->assertOk()->assertSee('How does Dube Trading work?')->assertSee('data-usual-offer="money-week"', false)->assertDontSee('data-usual-offer="shop-open"', false);

        $this->post(route('business.usual.works', $this->team), ['works' => 'counter'])->assertRedirect(route('business.usual', $this->team));
        $this->page()->assertSee('data-usual-offer="shop-open"', false)->assertDontSee('How does Dube Trading work?');

        BusinessKind::choose($this->team, $this->owner, 'consulting');
        $this->page()->assertSee('data-usual-offer="client-week"', false)->assertDontSee('data-usual-offer="shop-open"', false)->assertDontSee('Count the till');

        BusinessKind::choose($this->team, $this->owner, 'hair-salon');
        $this->page()->assertSee('data-usual-offer="salon-day"', false)->assertSee('data-usual-offer="client-week"', false);
    }

    public function test_a_list_taken_up_is_the_businesss_own_once_and_starts_the_same_day(): void
    {
        $this->take('shop-open', 'six_days')->assertRedirect()->assertSessionHasNoErrors();
        $this->take('shop-open', 'daily');

        $process = $this->process('shop-open');
        $this->assertSame(1, BusinessProcess::where('team_id', $this->team->id)->count());
        $this->assertSame([BusinessProcess::APPROVED, 'six_days', '2027-01-14', true], [$process->status, $process->repeats, $process->repeats_next_on->toDateString(), $process->repeats_start]);
        $this->assertSame(UsualWeek::all()['lists']['shop-open']['lines'], $this->openRun('shop-open')->steps()->orderBy('position')->pluck('title')->all());
        $this->page()->assertSee('data-usual-list="shop-open"', false)->assertSee('0 of 6 done')->assertSee('next on Thursday 14 January');
    }

    public function test_a_weekly_list_waits_for_its_day(): void
    {
        $this->take('money-week', '5');
        $this->assertSame('2027-01-15', $this->process('money-week')->repeats_next_on->toDateString());
        $this->page()->assertDontSee('data-usual-list', false);
        // It is on the homepage's week, and only there: nothing is said to be due.
        $this->homepage();
        $this->get(route('dashboard'))->assertOk()->assertSee('Comes round')->assertSee('Every list is ticked off for now.');

        $this->on('2027-01-15 09:00');
        $this->page()->assertSee('data-usual-list="money-week"', false);
        $this->assertSame('2027-01-22', $this->process('money-week')->repeats_next_on->toDateString());
    }

    public function test_staff_tick_a_list_off_and_can_take_a_tick_back(): void
    {
        $this->take('shop-open', 'daily');
        $run = $this->openRun('shop-open');

        $this->tick($run, [1, 2], $this->member)->assertRedirect();
        $this->page($this->owner)->assertSee('2 of 6 done')->assertSee('Thabo member, 08:00');
        $this->tick($run, [2, 3], $this->member);
        $this->assertSame([2, 3], $run->steps()->whereNotNull('done_at')->orderBy('position')->pluck('position')->all());

        $this->tick($run, [1, 2, 3, 4, 5, 6], $this->member)->assertSessionHas('status', '“Opening the shop” is done.');
        $this->assertSame(ProcessRun::DONE, $run->fresh()->status);
        $this->page()->assertSee('Finished')->assertDontSee('6 of 6 done');

        // Saved again from an old page: nothing is changed.
        $this->tick($run, [])->assertSessionHas('status', 'This list was already finished, or a new one has taken its place. Nothing was changed.');
        $this->assertSame(6, $run->steps()->whereNotNull('done_at')->count());
    }

    public function test_a_page_opened_earlier_never_undoes_a_colleagues_ticks(): void
    {
        $this->take('shop-open', 'daily');
        $run = $this->openRun('shop-open');
        $this->tick($run, [1, 2, 3], $this->member);
        $this->page()->assertSee('name="was[]" value="3"', false)->assertDontSee('name="was[]" value="4"', false);

        // The owner's page still showed nothing ticked.
        $this->tick($run, [4], $this->owner, []);
        $this->assertSame([1, 2, 3, 4], $run->steps()->whereNotNull('done_at')->orderBy('position')->pluck('position')->all());

        // Someone took a tick back while this page still showed it: it stays open.
        $this->tick($run, [2, 3, 4], $this->owner);
        $this->tick($run, [1, 2, 3, 4, 5], $this->member, [1, 2, 3, 4]);
        $this->assertSame([2, 3, 4, 5], $run->steps()->whereNotNull('done_at')->orderBy('position')->pluck('position')->all());
    }

    public function test_nobody_is_sent_anything_even_after_a_line_was_given_to_a_person(): void
    {
        $this->take('shop-open', 'daily');
        $run = $this->openRun('shop-open');
        app(ProcessService::class)->assign($run->steps()->first(), $this->owner, $this->member);
        Mail::fake();
        Notification::fake();
        $before = DB::table('user_notices')->count();

        $this->on('2027-01-14 08:00');
        $this->assertSame(1, app(Repeats::class)->startDue($this->team));
        $this->tick($this->openRun('shop-open'), [1, 2, 3, 4, 5, 6], $this->member);

        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        $this->assertSame($before, DB::table('user_notices')->count());
    }

    public function test_a_new_day_brings_one_new_list_however_long_the_business_was_away(): void
    {
        $this->take('shop-open', 'daily');
        $first = $this->openRun('shop-open');
        $this->tick($first, [1]);

        $this->on('2027-01-20 08:00');
        $this->actingAs($this->member->fresh())->get(route('dashboard'))->assertOk();
        $this->page($this->member)->assertSee('0 of 6 done');

        $this->assertSame(ProcessRun::CANCELLED, $first->fresh()->status);
        $this->assertNotNull($first->steps()->where('position', 1)->value('done_at'));
        $this->assertSame(2, $this->process('shop-open')->runs()->count());
    }

    public function test_another_process_that_starts_by_itself_still_waits_for_its_last_run(): void
    {
        $service = app(ProcessService::class);
        $process = $service->create($this->team, $this->owner, ['name' => 'Count the store', 'steps' => [['title' => 'Count', 'approval' => false]]]);
        $process = $service->approve($process->draft, $this->owner);
        app(Repeats::class)->set($process, $this->owner, 'daily', now(), true);
        app(Repeats::class)->startDue($this->team);
        $this->on('2027-01-14 08:00');

        $this->assertSame(0, app(Repeats::class)->startDue($this->team));
        $this->assertSame(1, $process->runs()->where('status', ProcessRun::OPEN)->count());
    }

    public function test_only_the_owner_and_administrators_take_lists_up(): void
    {
        foreach ([$this->member, $this->join('manager')] as $user) {
            $this->take('shop-open', 'daily', $user)->assertForbidden();
            $this->page($user)->assertOk()->assertDontSee('Use this list')->assertDontSee('Lists for every week');
        }

        $this->take('shop-open', 'daily', User::factory()->create())->assertNotFound();
        $this->take('shop-open', '5')->assertSessionHasErrors('days');
        $this->take('no-such-list', 'daily')->assertSessionHasErrors('list');
        $this->assertSame(0, BusinessProcess::count());
    }

    public function test_one_business_never_ticks_anothers_list_and_a_plain_run_is_not_ticked_here(): void
    {
        $this->take('shop-open', 'daily');
        $run = $this->openRun('shop-open');
        $stranger = User::factory()->create();
        $other = Team::factory()->create(['user_id' => $stranger->id, 'personal_team' => false]);

        $this->actingAs($stranger)->post(route('business.usual.tick', [$other, $run]), ['done' => [1]])->assertNotFound();
        $this->actingAs($stranger)->post(route('business.usual.tick', [$this->team, $run]), ['done' => [1]])->assertNotFound();
        $this->process('shop-open')->update(['usual' => null]);
        $this->tick($run, [1])->assertNotFound();
        $this->assertSame(0, $run->steps()->whereNotNull('done_at')->count());
    }

    public function test_the_list_of_work_leads_to_the_list_and_never_says_the_owner_stopped_there(): void
    {
        $this->take('shop-open', 'daily');
        $line = app(WorkList::class)->for($this->team, $this->owner)['lines']->firstWhere('kind', 'step');

        $this->assertStringContainsString('#list-'.$this->process('shop-open')->uuid, $line['url']);
        $this->assertNull(app(WorkList::class)->for($this->team, $this->owner)['lines']->firstWhere('kind', 'stopped'));

        // Ticked by them, it is where they stopped: on the list's own page, and gone with the list the next day.
        $this->tick($this->openRun('shop-open'), [1]);
        $stopped = app(WorkList::class)->for($this->team, $this->owner)['lines']->first(fn (array $l): bool => $l['kind'] === 'stopped' || isset($l['stopped']));
        $this->assertStringContainsString('#list-'.$this->process('shop-open')->uuid, $stopped['url']);
        $this->on('2027-01-14 08:00');
        app(Repeats::class)->startDue($this->team);
        $this->assertNull(app(WorkList::class)->for($this->team, $this->owner)['lines']->first(fn (array $l): bool => $l['kind'] === 'stopped' || isset($l['stopped'])));
    }

    public function test_daily_lists_stay_one_line_in_the_review_and_the_activity(): void
    {
        $this->on('2027-01-04 08:00');
        $this->team->forceFill(['created_at' => '2026-11-01'])->save();
        $this->take('shop-open', 'daily');

        foreach (['2027-01-04', '2027-01-05', '2027-01-06'] as $day) {
            $this->on($day.' 08:00');
            app(Repeats::class)->startDue($this->team);
            $this->tick($this->openRun('shop-open'), [1, 2, 3, 4, 5, 6]);
        }
        $this->on('2027-01-07 08:00');
        app(Repeats::class)->startDue($this->team);
        $this->tick($this->openRun('shop-open'), [1]);

        $activity = app(CompanyActivity::class)->for($this->team, $this->owner);
        $this->assertSame('Finished a run', collect($activity)->firstWhere('title', 'Opening the shop')['what']);

        $this->on('2027-01-11 08:00');
        $review = app(WeeklyReview::class)->for($this->team, $this->owner, collect());
        $this->assertSame([['Opening the shop, 3 times'], 1, [], []], [array_column($review['finished'], 'title'), $review['finished_total'], $review['open'], $review['coming']]);
    }

    public function test_the_lists_do_not_crowd_the_work_under_way(): void
    {
        $this->take('shop-open', 'daily');
        $this->assertSame([], app(Workspace::class)->processes($this->team, $this->owner));
        $this->assertSame([], app(ProcessInsights::class)->for($this->team, $this->owner));

        $this->switches(['usual_week'], 'development');
        $this->assertSame(['Opening the shop'], array_column(app(Workspace::class)->processes($this->team, $this->owner), 'name'));
    }

    public function test_finishing_a_list_is_never_asked_about(): void
    {
        $this->switches(['did_it_work'], 'available');
        $this->take('shop-open', 'daily');
        $run = $this->openRun('shop-open');
        $this->tick($run, [1, 2, 3, 4, 5, 6]);

        $this->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertDontSee('Did it work?');
        $this->assertSame(0, BusinessMilestone::where('kind', BusinessMilestone::RESULT)->count());
    }

    public function test_a_list_stopped_or_retired_can_be_used_again(): void
    {
        $this->take('shop-open', 'daily');
        $process = $this->process('shop-open');
        app(Repeats::class)->set($process, $this->owner, null, null, false);
        $this->page()->assertSee('No longer comes round.');

        app(ProcessService::class)->retire($process->fresh(), $this->owner);
        $this->take('shop-open', 'daily');
        $this->assertSame(2, BusinessProcess::where('usual', 'shop-open')->count());
    }

    public function test_the_homepage_asks_the_database_no_more_for_many_lists_than_for_one(): void
    {
        $this->homepage();
        $count = function (): int {
            app()->forgetScopedInstances();
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(UsualWeek::class)->summary($this->team->fresh(), $this->owner->fresh());

            return count(DB::getQueryLog());
        };
        $this->take('shop-open', 'daily');
        $one = $count();
        $this->take('shop-close', 'daily');
        $this->take('money-week', '3');

        $this->assertSame($one, $count());
        $this->assertLessThanOrEqual(8, $one);
    }

    public function test_the_homepage_points_to_the_lists_only_while_the_switch_is_on(): void
    {
        $this->homepage();
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('Choose the lists that fit yours');

        foreach (['usual_week', 'the_week'] as $switch) {
            $this->switches([$switch], 'development');
            $this->get(route('dashboard'))->assertOk()->assertDontSee('data-home-usual', false);
            $this->page()->assertNotFound();
            $this->take('shop-open', 'daily')->assertNotFound();
            $this->switches([$switch], 'available');
        }
    }

    public function test_every_group_says_how_such_a_business_usually_works(): void
    {
        foreach (UsualWeek::all()['groups'] as $name => $group) {
            $this->assertArrayHasKey($group['works'], HomeStage::WAYS, $name);
        }
    }
}
