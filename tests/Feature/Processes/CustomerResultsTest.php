<?php

namespace Tests\Feature\Processes;

use App\Models\CustomerTry;
use App\Models\PlatformFeature;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\CustomerResults;
use App\Services\Processes\ProcessService;
use App\Support\Processes\CustomerMethods;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Customer acquisition C7 (owner brief 2026-12-27): what each way of finding customers brought a business, one question at a time. */
class CustomerResultsTest extends TestCase
{
    use RefreshDatabase;

    private const REFERRALS = 'asking-customers-for-introductions';

    private const MAPS = 'getting-found-on-google-maps';

    private const VISITS = 'visiting-businesses-to-sell';

    private User $owner;

    private User $manager;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path(CustomerMethods::FILES)) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        $this->owner = User::factory()->withPersonalTeam()->create();
        $this->manager = User::factory()->withPersonalTeam()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->team->users()->attach($this->manager, ['role' => 'manager']);
        foreach ([$this->owner, $this->manager] as $user) {
            $user->forceFill(['current_team_id' => $this->team->id])->save();
        }
        $this->turn('find_customers', PlatformFeature::AVAILABLE);
        $this->turn('customer_results', PlatformFeature::AVAILABLE);
    }

    private function turn(string $key, string $state): void
    {
        PlatformFeature::where('platform_key', 'infodot')->where('key', $key)->sole()->update(['state' => $state]);
        $this->app->forgetScopedInstances();
    }

    /** @param  array<string, mixed>  $figures */
    private function tried(string $slug, array $figures, string $status = ProcessRun::DONE, ?Team $team = null, ?User $by = null): ProcessRun
    {
        [$team, $by] = [$team ?? $this->team, $by ?? $this->owner];
        $service = app(ProcessService::class);
        $process = $service->approve($service->createFromTemplate($team, $by, ProcessTemplate::where('slug', $slug)->sole())->draft, $by);
        $run = $service->startRun($process, $by, null, []);
        $run->forceFill(['status' => $status, 'completed_at' => $status === ProcessRun::DONE ? now() : null])->save();
        CustomerTry::updateOrCreate(['run_id' => $run->id], ['team_id' => $team->id, 'slug' => $slug, 'counted_at' => $figures === [] ? null : now()] + $figures);

        return $run;
    }

    private function page(?string $question = null, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->get(route('business.customer-results', [$this->team] + ($question === null ? [] : ['question' => $question])));
    }

    public function test_it_is_off_until_it_is_switched_on_and_needs_find_your_customers(): void
    {
        $this->tried(self::REFERRALS, ['customers' => 2]);
        $this->page()->assertOk();
        $this->actingAs($this->owner)->get(route('find-customers'))->assertOk()->assertSee('See what each way brought you');

        $this->turn('find_customers', PlatformFeature::DEVELOPMENT);
        $this->page()->assertNotFound();

        $this->turn('find_customers', PlatformFeature::AVAILABLE);
        $path = ['--path' => 'database/migrations/2027_01_25_100000_add_the_results_side_by_side.php'];
        $this->artisan('migrate:rollback', $path);
        $this->artisan('migrate', $path);
        $this->app->forgetScopedInstances();
        $this->assertSame('development', DB::table('platform_features')->where('key', 'customer_results')->value('state'));
        $this->page()->assertNotFound();
        $this->actingAs($this->owner)->get(route('find-customers'))->assertOk()->assertDontSee('See what each way brought you');
    }

    public function test_only_people_of_the_business_open_it_and_only_its_own_figures_are_in_it(): void
    {
        $stranger = User::factory()->withPersonalTeam()->create();
        $other = Team::factory()->create(['user_id' => $stranger->id, 'personal_team' => false]);
        $this->tried(self::VISITS, ['customers' => 77], team: $other, by: $stranger);
        $this->tried(self::REFERRALS, ['customers' => 2]);

        $this->get(route('business.customer-results', $this->team))->assertRedirect();
        $this->page(as: $stranger)->assertNotFound();
        $this->page()->assertOk()->assertDontSee('77 new')->assertSee('brought 2 new customers')->assertDontSee('Visiting businesses');
    }

    public function test_each_question_is_answered_from_every_try_of_a_way(): void
    {
        $this->tried(self::REFERRALS, ['reached' => 8, 'answered' => 6, 'interested' => 3, 'customers' => 3, 'hours' => 3, 'spent' => 0]);
        $this->tried(self::REFERRALS, ['reached' => 6, 'answered' => 5, 'interested' => 3, 'customers' => 1, 'hours' => 2, 'spent' => 0]);
        $this->tried(self::VISITS, ['reached' => 22, 'answered' => 15, 'interested' => 4, 'customers' => 1, 'hours' => 18, 'spent' => 640]);
        $this->tried(self::MAPS, ['answered' => 9, 'interested' => 2, 'customers' => 0, 'hours' => 6], ProcessRun::OPEN);
        $names = ProcessTemplate::pluck('title', 'slug');

        $this->page()->assertOk()->assertSee($names[self::REFERRALS].' brought the most: 4 of your 5 new customers.')->assertSee('Tried twice, last in '.now()->format('F Y'))
            ->assertSeeInOrder([$names[self::REFERRALS], $names[self::VISITS], $names[self::MAPS], 'None yet'])->assertSee('Trying it now')->assertSee('R640');
        $this->page('time')->assertSee($names[self::VISITS].' took the most time: 18 hours, out of 29 hours in all. It brought 1 customer.');
        $this->page('each')->assertSee($names[self::REFERRALS].' took 1 h 15 min for each new customer. '.$names[self::VISITS].' took 18 hours.')->assertSee('No customers yet, after 6 hours');

        $stopped = $this->page('stopped')->assertSee('The marked step is where a way without customers came to a stop.')->assertSee('Not counted');
        $this->assertSame(1, substr_count((string) $stopped->getContent(), 'people stopped here'));
        // Anything else in the address is the first question.
        $this->page('best')->assertOk()->assertSee('brought the most');
    }

    public function test_a_figure_that_was_not_counted_is_never_taken_as_none(): void
    {
        $this->tried(self::REFERRALS, ['interested' => 2, 'hours' => 10]);
        $this->tried(self::REFERRALS, ['interested' => 1, 'customers' => 0]);
        $this->tried(self::VISITS, ['hours' => 4, 'customers' => 2]);
        $this->tried(self::VISITS, ['hours' => 40]);
        $way = app(CustomerResults::class)->ways($this->team, $this->owner)->keyBy('name');
        $names = ProcessTemplate::pluck('title', 'slug');

        // One try did not say how many customers it brought, so nothing can be said about where people stopped.
        $this->assertNull($way[$names[self::REFERRALS]]['stop']);
        $this->assertNull($way[$names[self::REFERRALS]]['sums']['reached']);
        // The hours of a try whose customers were not counted do not make the customers dearer.
        $this->assertSame(2.0, (float) $way[$names[self::VISITS]]['each']);
        $this->page()->assertSee('Counted in 1 of 2 tries');
    }

    public function test_few_people_are_said_to_be_few_and_no_step_is_marked(): void
    {
        $this->tried(self::MAPS, ['reached' => 6, 'answered' => 6, 'interested' => 1, 'customers' => 0]);

        $page = $this->page('stopped')->assertSee('Too few people to judge it.')->assertDontSee('people stopped here');
        $page->assertSee('No way has a clear place where people stopped.');
    }

    public function test_what_customers_paid_is_only_for_the_owner_and_administrators(): void
    {
        $this->tried(self::REFERRALS, ['customers' => 2, 'revenue' => 18400]);

        $this->page()->assertSee('R18 400');
        $this->page(as: $this->manager)->assertOk()->assertSee('brought 2 new customers')->assertDontSee('18 400');
    }

    public function test_a_stopped_run_a_plan_without_figures_and_a_business_with_nothing_yet(): void
    {
        $this->tried(self::REFERRALS, ['customers' => 9], ProcessRun::CANCELLED);
        $this->tried(self::MAPS, [], ProcessRun::OPEN);

        $this->page()->assertOk()->assertSee('Nothing written down yet')->assertDontSee('What do you want to know?');
        $this->actingAs($this->owner)->get(route('find-customers'))->assertOk()->assertDontSee('See what each way brought you');
    }

    public function test_the_answers_when_there_is_little_to_say(): void
    {
        $results = app(CustomerResults::class);
        $this->tried(self::REFERRALS, ['reached' => 20]);
        $ways = $results->ways($this->team, $this->owner);
        $this->assertSame('You have not written down new customers for any way yet.', $results->answer($ways, 'customers'));
        $this->assertSame('You have not written down any hours yet.', $results->answer($ways, 'time'));
        $this->assertSame('This needs hours and at least one new customer for the same way.', $results->answer($ways, 'each'));

        $this->tried(self::MAPS, ['customers' => 2, 'hours' => 3]);
        $this->tried(self::VISITS, ['customers' => 2, 'hours' => 3]);
        $ways = $results->ways($this->team, $this->owner);
        $this->assertSame('2 ways brought the most: 2 new customers each.', $results->answer($ways, 'customers'));
        $this->assertSame('2 ways took the most time: 3 hours each.', $results->answer($ways, 'time'));
        $this->assertSame(['45 min', '1 hour', '1 200 hours', '1 h 1 min'], array_map(CustomerResults::hours(...), [0.75, 1.0, 1200.0, 1.01]));
    }
}
