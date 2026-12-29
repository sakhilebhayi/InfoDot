<?php

namespace Tests\Feature\Journey;

use App\Actions\Jetstream\DeleteTeam;
use App\Actions\Jetstream\DeleteUser;
use App\Models\BusinessGoal;
use App\Models\BusinessGoalEntry;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\BusinessGoals;
use App\Services\Journey\GoalsFeature;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Processes\ProcessService;
use App\Support\Processes\Rhythm;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business journey, Phase E: goals with a target, a date and an owner, linked to the processes that support them. Owners and
 * administrators set them; managers enter figures too; members read. Every figure is kept. Next to the figures, only facts InfoDot has
 * about the linked processes are shown. Everything sits behind the journey goals switch.
 */
class BusinessGoalsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->manager = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->manager, ['role' => 'manager']);
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function open(bool $goals = true): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_goals')->update(['state' => $goals ? 'available' : 'development']);
        app()->forgetInstance(JourneyDeskFeature::class);
        app()->forgetInstance(GoalsFeature::class);
    }

    private function template(string $slug): ProcessTemplate
    {
        return ProcessTemplate::where('slug', $slug)->firstOrFail();
    }

    /** @param  array<string, mixed>  $overrides */
    private function goal(array $overrides = []): BusinessGoal
    {
        return app(BusinessGoals::class)->create($this->team, $this->owner, array_merge([
            'title' => 'Increase monthly sales', 'starter' => 'increase-monthly-sales', 'unit' => 'rand a month',
            'start_value' => 100000, 'target_value' => 150000, 'due_on' => now()->addMonths(6)->toDateString(),
            'owner_id' => $this->manager->id, 'templates' => [],
        ], $overrides));
    }

    public function test_every_starter_goal_names_library_processes_and_known_platforms(): void
    {
        $levels = require database_path('processes/journey_levels.php');

        foreach ((array) config('goals.starters') as $key => $s) {
            $this->assertContains($s['direction'], ['up', 'down'], $key);
            $this->assertNotSame([], $s['processes'], $key);
            foreach ($s['processes'] as $slug) {
                $this->assertArrayHasKey($slug, $levels, "{$key}: {$slug} is not a library process.");
            }
            foreach ($s['platforms'] as $p) {
                $this->assertNotNull(config("ecosystem.platforms.{$p}"), "{$key}: {$p} is not a platform.");
            }
        }
    }

    public function test_the_pages_are_hidden_until_the_switch_is_on(): void
    {
        $this->open(goals: false);
        $this->actingAs($this->owner)->get(route('business.goals', $this->team))->assertNotFound();
        $this->actingAs($this->owner)->get(route('business.journey.progress', $this->team))->assertOk()->assertDontSee('data-progress-goals', false)->assertDontSee('jprog-goals-h', false);

        $this->open();
        $this->actingAs($this->owner)->get(route('business.goals', $this->team))->assertOk()->assertSee('No goals yet');
        $this->actingAs($this->owner)->get(route('business.journey.progress', $this->team))->assertOk()->assertSee('jprog-goals-h', false);
    }

    public function test_an_owner_sets_a_goal_from_a_starter_and_links_its_processes(): void
    {
        $this->open();
        $count = $this->template('reviewing-the-sales-pipeline-each-week');

        $this->actingAs($this->owner)->get(route('business.goals.create', [$this->team, 'starter' => 'increase-monthly-sales']))->assertOk()
            ->assertSee('value="Increase monthly sales"', false)->assertSee($count->title);

        $this->actingAs($this->owner)->post(route('business.goals.store', $this->team), [
            'title' => 'Increase monthly sales', 'starter' => 'increase-monthly-sales', 'unit' => 'rand a month',
            'start_value' => '120000', 'target_value' => '180000', 'due_on' => now()->addMonths(6)->toDateString(),
            'owner_id' => $this->manager->id, 'templates' => [$count->id],
        ])->assertRedirect();

        $goal = BusinessGoal::firstOrFail();
        $this->assertSame('increase-monthly-sales', $goal->starter);
        $this->assertSame($this->manager->id, $goal->owner_id);
        $this->assertSame([$count->id], $goal->templates->pluck('id')->all());
        $this->assertTrue($goal->goesUp());
        $this->assertNull($goal->share(), 'No figure entered yet, so no progress is shown.');
    }

    public function test_a_goal_needs_a_target_different_from_today_a_future_date_and_a_member_as_owner(): void
    {
        $this->open();
        $stranger = User::factory()->create();
        $base = ['title' => 'Reduce monthly costs', 'unit' => 'rand a month', 'start_value' => '50000', 'target_value' => '40000', 'due_on' => now()->addMonth()->toDateString()];

        $this->actingAs($this->owner)->post(route('business.goals.store', $this->team), array_merge($base, ['target_value' => '50000']))->assertSessionHasErrors('target_value');
        $this->actingAs($this->owner)->post(route('business.goals.store', $this->team), array_merge($base, ['due_on' => now()->subDay()->toDateString()]))->assertSessionHasErrors('due_on');
        $this->actingAs($this->owner)->post(route('business.goals.store', $this->team), array_merge($base, ['owner_id' => $stranger->id]))->assertSessionHasErrors('owner_id');
        $this->actingAs($this->owner)->post(route('business.goals.store', $this->team), array_merge($base, ['start_value' => 'lots']))->assertSessionHasErrors('start_value');
        $this->assertSame(0, BusinessGoal::count());
    }

    public function test_managers_enter_figures_members_only_read_and_outsiders_see_nothing(): void
    {
        $this->open();
        $goal = $this->goal();

        $this->actingAs($this->manager)->get(route('business.goals.create', $this->team))->assertForbidden();
        $this->actingAs($this->manager)->post(route('business.goals.close', [$this->team, $goal]), ['outcome' => 'achieved'])->assertForbidden();
        $this->actingAs($this->manager)->post(route('business.goals.record', [$this->team, $goal]), ['value' => '125000', 'recorded_on' => now()->toDateString(), 'note' => 'November accounts'])->assertRedirect();

        $this->actingAs($this->member)->get(route('business.goals.show', [$this->team, $goal]))->assertOk()->assertSee('125 000')->assertDontSee('Enter a figure');
        $this->actingAs($this->member)->post(route('business.goals.record', [$this->team, $goal]), ['value' => '1', 'recorded_on' => now()->toDateString()])->assertForbidden();

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('business.goals.show', [$this->team, $goal]))->assertNotFound();

        $other = Team::factory()->create(['user_id' => $outsider->id, 'personal_team' => false]);
        $this->actingAs($this->owner)->get(route('business.goals.show', [$other, $goal]))->assertNotFound();
        $this->assertSame(1, BusinessGoalEntry::count());
    }

    public function test_progress_is_measured_only_from_the_figures_entered_and_every_figure_is_kept(): void
    {
        $this->open();
        $goal = $this->goal();
        $goals = app(BusinessGoals::class);

        $goals->record($goal, $this->manager, 110000, now()->subMonth()->toDateString(), null);
        $goals->record($goal, $this->manager, 130000, now()->toDateString(), 'Management accounts');

        $goal->refresh();
        $this->assertSame(60, $goal->share());
        $this->assertSame(2, $goal->entries()->count());

        // Past the target counts as all the way; going backwards counts as none.
        $goals->record($goal, $this->manager, 200000, now()->toDateString(), null);
        $this->assertSame(100, $goal->refresh()->share());
        $goals->record($goal, $this->manager, 90000, now()->toDateString(), null);
        $this->assertSame(0, $goal->refresh()->share());

        // A goal where lower is better.
        $costs = $this->goal(['title' => 'Reduce monthly costs', 'starter' => 'reduce-monthly-costs', 'start_value' => 80000, 'target_value' => 60000]);
        $goals->record($costs, $this->owner, 75000, now()->toDateString(), null);
        $this->assertFalse($costs->goesUp());
        $this->assertSame(25, $costs->refresh()->share());

        $this->actingAs($this->owner)->get(route('business.goals.show', [$this->team, $goal]))->assertOk()
            ->assertSee('data-goal-entries', false)->assertSee('Management accounts')->assertSee('It is worked out only from the figures entered here.');
    }

    public function test_a_figure_cannot_be_for_a_future_day_or_go_on_a_closed_goal(): void
    {
        $this->open();
        $goal = $this->goal();

        $this->actingAs($this->owner)->post(route('business.goals.record', [$this->team, $goal]), ['value' => '120000', 'recorded_on' => Rhythm::today()->addDay()->toDateString()])->assertSessionHasErrors('recorded_on');
        $this->actingAs($this->owner)->post(route('business.goals.record', [$this->team, $goal]), ['value' => '', 'recorded_on' => now()->toDateString()])->assertSessionHasErrors('value');

        $this->actingAs($this->owner)->post(route('business.goals.close', [$this->team, $goal]), ['outcome' => 'achieved', 'note' => 'Reached in November'])->assertRedirect();
        $goal->refresh();
        $this->assertSame(BusinessGoal::ACHIEVED, $goal->status);
        $this->assertSame($this->owner->id, $goal->closed_by);

        $this->actingAs($this->owner)->post(route('business.goals.record', [$this->team, $goal]), ['value' => '150000', 'recorded_on' => now()->toDateString()])->assertSessionHasErrors('value');
        $this->assertSame(0, BusinessGoalEntry::count());

        $this->actingAs($this->owner)->post(route('business.goals.reopen', [$this->team, $goal]))->assertRedirect();
        $this->assertTrue($goal->refresh()->isOpen());
        $this->assertNull($goal->closed_by);
    }

    public function test_the_start_and_target_never_change_but_the_owner_and_date_do(): void
    {
        $this->open();
        $goal = $this->goal();

        $this->actingAs($this->owner)->post(route('business.goals.update', [$this->team, $goal]), [
            'title' => 'Grow monthly sales', 'due_on' => now()->addYear()->toDateString(), 'owner_id' => $this->owner->id,
            'start_value' => '1', 'target_value' => '2',
        ])->assertRedirect();

        $goal->refresh();
        $this->assertSame('Grow monthly sales', $goal->title);
        $this->assertSame($this->owner->id, $goal->owner_id);
        $this->assertSame('100000.00', $goal->start_value);
        $this->assertSame('150000.00', $goal->target_value);
    }

    public function test_linked_processes_show_only_what_infodot_knows_from_the_runs(): void
    {
        $this->open();
        $service = app(ProcessService::class);
        $pipeline = $this->template('reviewing-the-sales-pipeline-each-week');
        $campaign = $this->template('planning-and-running-a-marketing-campaign');
        $goal = $this->goal(['templates' => [$pipeline->id, $campaign->id]]);
        $this->travel(1)->minutes();

        $process = $service->approve($service->createFromTemplate($this->team, $this->owner, $pipeline)->draft, $this->owner);
        $run = $service->startRun($process, $this->owner, null, []);
        foreach ($run->steps as $step) {
            $service->tick($step, $this->owner, null);
        }

        $facts = collect(app(BusinessGoals::class)->facts($goal->fresh(), $this->owner))->keyBy(fn ($f) => $f['template']->slug);

        $this->assertTrue($facts['reviewing-the-sales-pipeline-each-week']['adopted']);
        $this->assertSame(1, $facts['reviewing-the-sales-pipeline-each-week']['finished']);
        $this->assertSame(1, $facts['reviewing-the-sales-pipeline-each-week']['on_time']);
        $this->assertNull($facts['planning-and-running-a-marketing-campaign']['process']);

        $this->actingAs($this->member)->get(route('business.goals.show', [$this->team, $goal]))->assertOk()
            ->assertSee('1 run finished since the goal was set, 1 with every step done by its date.')
            ->assertSee('Not adopted yet.')
            ->assertSee('It shows the work done, not what caused the figures.');
    }

    public function test_only_published_library_processes_can_be_linked(): void
    {
        $this->open();
        $goal = $this->goal();
        $draft = $this->template('monthly-stock-count');
        $draft->update(['status' => ProcessTemplate::WITHDRAWN]);
        $live = $this->template('invoicing-and-following-up');

        $this->actingAs($this->owner)->post(route('business.goals.link', [$this->team, $goal]), ['templates' => [$draft->id, $live->id, '']])->assertRedirect();

        $this->assertSame([$live->id], $goal->templates()->pluck('process_templates.id')->all());
    }

    public function test_the_progress_page_lists_open_goals_with_their_latest_figure(): void
    {
        $this->open();
        $goal = $this->goal();
        app(BusinessGoals::class)->record($goal, $this->owner, 125000, now()->toDateString(), null);
        $this->goal(['title' => 'Get paid faster', 'starter' => 'get-paid-faster', 'unit' => 'days to be paid, on average', 'start_value' => 60, 'target_value' => 30]);

        $this->actingAs($this->member)->get(route('business.journey.progress', $this->team))->assertOk()
            ->assertSee('data-progress-goals', false)
            ->assertSee('Increase monthly sales')->assertSee('50%')
            ->assertSee('Get paid faster')->assertSee('No figure yet');
    }

    public function test_the_migration_opens_goals_and_leaves_a_switch_an_administrator_moved(): void
    {
        $state = fn () => DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_goals')->value('state');
        $path = ['--path' => 'database/migrations/2027_01_22_100000_open_business_goals.php'];
        $this->assertSame('available', $state());

        Artisan::call('migrate:rollback', $path);
        $this->assertSame('development', $state());

        DB::table('platform_features')->where('key', 'journey_goals')->update(['state' => 'maintenance']);
        Artisan::call('migrate', $path);
        $this->assertSame('maintenance', $state());
    }

    public function test_the_privacy_policy_says_what_a_goal_keeps_and_it_is_true(): void
    {
        $this->get('/policy')->assertOk()->assertSee('When a business sets a goal, we keep the goal, its target and date, who is responsible for it')
            ->assertSee('their name is taken off the goals and figures, and the goals stay with the business.');

        $goal = $this->goal();
        app(BusinessGoals::class)->record($goal, $this->manager, 120000, now()->toDateString(), 'A good month');
        app(DeleteUser::class)->delete($this->manager);

        $this->assertDatabaseHas('business_goals', ['id' => $goal->id, 'owner_id' => null]);
        $this->assertDatabaseHas('business_goal_entries', ['goal_id' => $goal->id, 'note' => 'A good month', 'entered_by' => null]);

        app(DeleteTeam::class)->delete($this->team);
        $this->assertDatabaseMissing('business_goals', ['id' => $goal->id]);
        $this->assertDatabaseMissing('business_goal_entries', ['goal_id' => $goal->id]);
    }

    /** 28 December, 22:49 in universal time, is already 29 December in South Africa. */
    public function test_just_after_midnight_a_goal_is_dated_by_the_day_in_south_africa(): void
    {
        $this->open();
        $this->travelTo('2026-12-28 22:49:00');
        $goal = $this->goal(['due_on' => '2026-12-28']);
        $page = fn () => $this->actingAs($this->owner)->get(route('business.goals.show', [$this->team, $goal->fresh()]))->assertOk();

        $page()->assertSee('Past its date')->assertSee('max="2026-12-29"', false);
        $goal->update(['due_on' => '2026-12-29']);
        $page()->assertDontSee('Past its date');
        $this->get(route('business.goals', $this->team))->assertOk()->assertDontSee('Past its date');

        $record = fn (string $day) => $this->post(route('business.goals.record', [$this->team, $goal]), ['value' => '110000', 'recorded_on' => $day]);
        $record('2026-12-30')->assertSessionHasErrors('recorded_on');
        $record('2026-12-29')->assertSessionHasNoErrors();
    }

    public function test_a_goal_is_not_past_its_date_on_the_day_itself(): void
    {
        $this->open();
        $this->travelTo('2026-12-29 12:00:00');
        $goal = $this->goal(['due_on' => '2026-12-29']);

        $this->actingAs($this->owner)->get(route('business.goals.show', [$this->team, $goal]))->assertOk()->assertDontSee('Past its date');
        $this->travelTo('2026-12-29 22:01:00');
        $this->get(route('business.goals.show', [$this->team, $goal]))->assertOk()->assertSee('Past its date');
    }
}
