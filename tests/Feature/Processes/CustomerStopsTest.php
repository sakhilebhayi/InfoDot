<?php

namespace Tests\Feature\Processes;

use App\Models\CustomerMethodSetAside;
use App\Models\CustomerTry;
use App\Models\GuidanceResult;
use App\Models\PlatformFeature;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\CustomerStops;
use App\Services\Processes\ProcessService;
use App\Support\Processes\CustomerMethods;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Customer acquisition C4 (owner brief 2026-12-27): where a way of finding customers stopped, what to change and what else to try. */
class CustomerStopsTest extends TestCase
{
    use RefreshDatabase;

    private const WAY = 'working-with-referral-partners';

    private User $owner;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path(CustomerMethods::FILES))] as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        $this->owner = User::factory()->withPersonalTeam()->create();
        $this->member = User::factory()->withPersonalTeam()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->team->users()->attach($this->member, ['role' => 'member']);
        foreach ([$this->owner, $this->member] as $user) {
            $user->forceFill(['current_team_id' => $this->team->id])->save();
        }
        $this->turn('find_customers', PlatformFeature::AVAILABLE);
        $this->turn('did_it_work', PlatformFeature::AVAILABLE);
    }

    private function turn(string $key, string $state): void
    {
        PlatformFeature::where('platform_key', 'infodot')->where('key', $key)->sole()->update(['state' => $state]);
        $this->app->forgetScopedInstances();
    }

    /** @param  array<string, mixed>|null  $figures */
    private function trying(?array $figures = null, string $status = ProcessRun::DONE, string $slug = self::WAY): ProcessRun
    {
        $service = app(ProcessService::class);
        $process = $service->approve($service->createFromTemplate($this->team, $this->owner, ProcessTemplate::where('slug', $slug)->sole())->draft, $this->owner);
        $run = $service->startRun($process, $this->owner, null, []);
        $run->forceFill(['status' => $status, 'completed_at' => $status === ProcessRun::DONE ? now() : null])->save();
        if ($figures !== null) {
            CustomerTry::create(['run_id' => $run->id, 'team_id' => $this->team->id, 'slug' => $slug, 'counted_at' => now(), ...$figures]);
        }

        return $run->fresh();
    }

    private function say(ProcessRun $run, string $result): void
    {
        $this->actingAs($this->owner)->post(route('business.processes.run.worked', [$this->team, $run]), ['result' => $result])->assertSessionHasNoErrors();
    }

    private function page(ProcessRun $run, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk();
    }

    /** @return array<string, array{array<string, int|null>, string|null}> */
    public static function figures(): array
    {
        return [
            'nothing counted' => [[], null],
            'only the customers counted' => [['customers' => 0], null],
            'nobody answered' => [['reached' => 40, 'answered' => 0, 'customers' => 0], 'no_answer'],
            'answers but no interest' => [['reached' => 40, 'answered' => 9, 'interested' => 0, 'customers' => 0], 'no_interest'],
            'interest but no sale' => [['reached' => 4, 'answered' => 4, 'interested' => 2, 'customers' => 0], 'no_sale'],
            'too few to judge' => [['reached' => 6, 'answered' => 0, 'customers' => 0], 'few'],
            'few, and as many as planned' => [['target' => 3, 'reached' => 3, 'answered' => 0, 'customers' => 0], 'no_answer'],
            'interest, customers not counted' => [['reached' => 40, 'interested' => 5], null],
            'answers, interest not counted' => [['reached' => 40, 'answered' => 9, 'customers' => 0], null],
            'customers, within the budget' => [['reached' => 40, 'customers' => 3, 'budget' => 500, 'spent' => 500], null],
            'customers, over the budget' => [['reached' => 40, 'customers' => 3, 'budget' => 0, 'spent' => 900], 'cost'],
        ];
    }

    /** @param  array<string, int|null>  $figures */
    #[DataProvider('figures')]
    public function test_only_figures_that_were_counted_say_where_it_stopped(array $figures, ?string $where): void
    {
        $this->assertSame($where, CustomerStops::fromFigures(new CustomerTry($figures)));
    }

    public function test_the_page_says_where_it_stopped_what_to_change_and_what_else_to_try(): void
    {
        $run = $this->trying(['reached' => 40, 'answered' => 9, 'interested' => 5, 'customers' => 0]);
        CustomerMethodSetAside::create(['team_id' => $this->team->id, 'slug' => 'earning-customer-reviews', 'set_aside_by' => $this->owner->id]);

        $this->page($run)->assertSee('People were interested, but did not buy')->assertSee('5 people were interested and nobody bought.')
            ->assertSee('Writing and sending a quote')->assertSee('Plan it again')->assertSee('Or try another way');

        $card = app(CustomerStops::class)->card($run, $this->owner, null);
        $titles = array_column($card['ways'], 'title');
        $this->assertCount(3, $titles);
        $this->assertSame(ProcessTemplate::where('slug', 'asking-customers-for-introductions')->value('title'), $titles[0]);
        $this->assertNotContains(ProcessTemplate::where('slug', self::WAY)->value('title'), $titles);
        $this->assertNotContains(ProcessTemplate::where('slug', 'earning-customer-reviews')->value('title'), $titles);
        foreach ($card['ways'] as $way) {
            $this->assertNotSame('', $way['reason']);
        }

        // Too few people is no reason to leave a way.
        $this->page($this->trying(['reached' => 2, 'customers' => 0, 'target' => 20], slug: 'networking-to-find-customers'))
            ->assertSee('Too few people to judge it')->assertSee('You reached 2 people of the 20 you planned.')->assertDontSee('Or try another way');
    }

    public function test_a_way_that_worked_or_is_too_early_to_judge_is_left_alone(): void
    {
        $this->page($this->trying(['reached' => 40, 'customers' => 4]))->assertDontSee('id="where-it-stopped"', false);
        $this->page($this->trying())->assertDontSee('id="where-it-stopped"', false);

        $run = $this->trying(['reached' => 40, 'answered' => 0, 'customers' => 0]);
        foreach ([GuidanceResult::WORKED, GuidanceResult::NOT_YET] as $answer) {
            $this->say($run, $answer);
            $this->page($run)->assertDontSee('id="where-it-stopped"', false);
        }
        $this->say($run, GuidanceResult::FAILED);
        $this->page($run)->assertSee('You reached 40 people and nobody answered.');

        // While it runs, few people so far is no news, and other figures are.
        $this->page($this->trying(['reached' => 2, 'customers' => 0], ProcessRun::OPEN))->assertDontSee('id="where-it-stopped"', false);
        $this->page($this->trying(['reached' => 40, 'answered' => 0, 'customers' => 0], ProcessRun::OPEN))->assertSee('Change one thing')->assertDontSee('Plan it again');
        $this->page($this->trying(['reached' => 40, 'answered' => 0, 'customers' => 0], ProcessRun::CANCELLED))->assertDontSee('id="where-it-stopped"', false);
    }

    public function test_what_the_business_says_comes_before_the_figures(): void
    {
        $run = $this->trying();
        $this->say($run, GuidanceResult::FAILED);
        $this->page($run)->assertSee('What held it back?')->assertSee('Choose what comes closest.');

        $to = route('business.processes.run.try-stopped', [$this->team, $run]);
        $this->actingAs($this->owner)->post($to, ['stopped_at' => 'something'])->assertSessionHasErrors('stopped_at');
        $this->actingAs($this->owner)->post($to, ['stopped_at' => 'cost'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('cost', $run->customerTry()->sole()->stopped_at);
        $this->page($run)->assertSee('It cost too much')->assertSee('Do it again with half the money');

        // Its own figures are no longer the reason, so they are not quoted.
        $run->customerTry()->sole()->update(['reached' => 40, 'answered' => 0, 'customers' => 0, 'counted_at' => now()]);
        $this->page($run)->assertSee('It cost too much')->assertDontSee('nobody answered.');
        $this->actingAs($this->owner)->post($to, ['stopped_at' => ''])->assertSessionHasNoErrors();
        $this->page($run)->assertSee('You reached 40 people and nobody answered.');
    }

    public function test_other_ways_need_no_budget_when_it_cost_too_much(): void
    {
        $run = $this->trying(['stopped_at' => 'cost']);
        $money = ProcessTemplate::whereIn('slug', collect(CustomerMethods::all()['groups'])->flatMap(fn (array $g): array => array_keys(array_filter($g['methods'], fn (array $m): bool => $m['cost'] === 'money'))))->pluck('title')->all();
        $ways = array_column(app(CustomerStops::class)->card($run, $this->owner, null)['ways'], 'title');
        $this->assertNotSame([], $ways);
        $this->assertSame([], array_intersect($money, $ways));
    }

    public function test_trying_it_again_starts_from_the_last_plan_and_asks_what_changes(): void
    {
        $run = $this->trying(['who' => 'Tilers in Mbombela', 'target' => 20, 'until' => today()->subWeek(), 'budget' => 300, 'reached' => 40, 'answered' => 0, 'customers' => 0]);
        $again = app(CustomerStops::class)->again($run, $this->owner);
        $this->actingAs($this->owner)->get((string) $again)->assertOk()->assertSee('What you will change this time')->assertSee('value="Tilers in Mbombela"', false)->assertDontSee(today()->subWeek()->toDateString());

        $start = route('business.processes.runs.start', [$this->team, $run->process]);
        $this->actingAs($this->owner)->post($start, ['who' => 'Tilers in Mbombela', 'changing' => ' Phone after ten '])->assertSessionHasNoErrors();
        $new = CustomerTry::latest('id')->firstOrFail();
        $this->assertSame(['Phone after ten', null, null], [$new->changing, $new->reached, $new->stopped_at]);
        $this->page($new->run)->assertSee('Different this time: Phone after ten');

        // Another process, or an address that names nothing, asks nothing more.
        $other = $this->trying(slug: 'networking-to-find-customers');
        foreach ([$run->getRouteKey(), 'nothing', ['x']] as $value) {
            $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $other->process, 'again' => $value]))->assertOk()->assertDontSee('What you will change this time');
        }
    }

    public function test_who_may_choose_and_nothing_shows_while_switched_off(): void
    {
        $run = $this->trying(['reached' => 40, 'answered' => 0, 'customers' => 0]);
        $to = route('business.processes.run.try-stopped', [$this->team, $run]);
        $this->assertContains($this->actingAs($this->member)->post($to, ['stopped_at' => 'cost'])->status(), [403, 404]);
        $this->actingAs(User::factory()->withPersonalTeam()->create())->post($to, ['stopped_at' => 'cost'])->assertNotFound();
        $this->assertNull($run->customerTry()->sole()->stopped_at);

        $this->turn('find_customers', PlatformFeature::DEVELOPMENT);
        $this->page($run)->assertDontSee('id="where-it-stopped"', false);
        $this->actingAs($this->owner)->post($to, ['stopped_at' => 'cost'])->assertNotFound();
    }

    public function test_the_words_name_real_processes_and_keep_to_the_rules(): void
    {
        foreach (CustomerStops::all() as $key => $stop) {
            $this->assertLessThanOrEqual(20, strlen($key));
            $this->assertSame([], array_diff($stop['ways'], CustomerMethods::slugs()), $key);
            foreach ($stop['read'] as $slug) {
                $this->assertTrue(ProcessTemplate::where('slug', $slug)->exists(), $slug);
            }
            $words = implode(' ', [$stop['label'], $stop['title'], $stop['about'], $stop['change'], ...$stop['look']]);
            $this->assertDoesNotMatchRegularExpression('/[–—]|\b(best|free|teams?|guarantee[ds]?|always works)\b/iu', $words, $key);
        }
    }
}
