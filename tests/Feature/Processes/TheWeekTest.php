<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Models\WeekReview;
use App\Services\Journey\WorkList;
use App\Services\Processes\ProcessService;
use App\Services\Week\Repeats;
use App\Support\Processes\Rhythm;
use App\Support\Processes\TemplateDrafts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Guided onboarding G4: work that comes round again, offered once, and the short review on the first visit of a new week. */
class TheWeekTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->on('2027-01-13 08:00');
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->manager = $this->join('manager');
        $this->member = $this->join('member');
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'workspace', 'work_list'])->update(['state' => 'available']);
        $this->week('available');
    }

    /** A time in South Africa. */
    private function on(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Africa/Johannesburg'));
        app()->forgetScopedInstances();
    }

    private function join(string $role): User
    {
        $user = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($user, ['role' => $role]);

        return $user;
    }

    private function week(string $state): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'the_week')->update(['state' => $state]);
    }

    private function process(string $slug = 'monthly-stock-count'): BusinessProcess
    {
        $service = app(ProcessService::class);

        return $service->approve($service->createFromTemplate($this->team, $this->owner, ProcessTemplate::where('slug', $slug)->firstOrFail())->draft, $this->owner);
    }

    /** @param array<string, mixed> $data */
    private function repeat(BusinessProcess $process, array $data, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->from(route('business.processes.show', [$this->team, $process]))->post(route('business.processes.repeat', [$this->team, $process]), $data);
    }

    private function finish(ProcessRun $run, User $user): void
    {
        foreach ($run->steps as $step) {
            app(ProcessService::class)->tick($step, $user, null);
        }
        $this->assertSame(ProcessRun::DONE, $run->fresh()->status);
    }

    private function home(User $user): TestResponse
    {
        return $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    }

    /** @return list<string> the kinds and titles of what comes round, for this person */
    private function offered(User $user): array
    {
        return app(WorkList::class)->for($this->team, $user->fresh())['lines']->where('kind', 'repeat')->pluck('title')->all();
    }

    public function test_switched_off_nothing_changes_and_the_migration_goes_back(): void
    {
        $path = ['--path' => 'database/migrations/2027_01_17_120000_add_repeating_work_and_the_week.php'];
        $this->artisan('migrate:rollback', $path)->assertSuccessful();
        $this->artisan('migrate', $path)->assertSuccessful();
        $this->assertSame('development', DB::table('platform_features')->where('key', 'the_week')->value('state'));

        $process = $this->process();
        $process->update(['repeats' => 'monthly', 'repeats_from' => '2027-01-01', 'repeats_next_on' => '2027-01-01', 'repeats_start' => true, 'repeats_by' => $this->owner->id]);
        $this->home($this->owner)->assertDontSee('data-week-review', false)->assertDontSee('Skip this time');
        $this->assertSame(0, $process->runs()->count());
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))->assertOk()->assertDontSee('When it comes round');
        $this->repeat($process, ['repeats' => 'weekly', 'next_on' => '2027-01-14'])->assertNotFound();
        $this->actingAs($this->owner)->post(route('business.week.close', $this->team))->assertNotFound();
    }

    public function test_every_suggestion_names_a_library_process_and_a_known_rhythm(): void
    {
        foreach (require database_path('journey/rhythms.php') as $slug => [$rhythm, $note]) {
            $this->assertTrue(ProcessTemplate::where('slug', $slug)->exists(), $slug);
            $this->assertArrayHasKey($rhythm, Rhythm::LABELS, $slug);
            $this->assertStringEndsWith('.', $note);
        }
    }

    public function test_the_library_suggests_and_only_the_owner_or_an_administrator_confirms(): void
    {
        $process = $this->process();
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))->assertOk()->assertSee('This usually comes round every month.');
        $this->assertNull($process->fresh()->repeats, 'a suggestion holds nothing');

        $this->repeat($process, ['repeats' => 'monthly', 'next_on' => '2027-01-31'], $this->manager)->assertForbidden();
        $this->repeat($process, ['repeats' => 'monthly', 'next_on' => '2027-01-12'])->assertSessionHasErrors('next_on');
        $this->repeat($process, ['repeats' => 'monthly'])->assertSessionHasErrors('next_on');
        $this->repeat($process, ['repeats' => 'hourly', 'next_on' => '2027-01-31'])->assertSessionHasErrors('repeats');
        $this->repeat($process, ['repeats' => 'monthly', 'next_on' => '2027-01-31'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-31', $process->fresh()->repeats_next_on->toDateString());
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))->assertSee('Comes round every month, next 31 Jan 2027')->assertSee('set how often it comes round');

        $this->repeat($process, ['repeats' => ''])->assertSessionHasNoErrors();
        $this->assertNull($process->fresh()->repeats_next_on);

        $elsewhere = Team::factory()->create(['user_id' => User::factory()->create()->id, 'personal_team' => false]);
        $this->actingAs($elsewhere->owner)->post(route('business.processes.repeat.start', [$this->team, $process]))->assertNotFound();
        $this->actingAs($elsewhere->owner)->post(route('business.processes.repeat.start', [$elsewhere, $process]))->assertNotFound();
    }

    public function test_it_is_offered_when_due_and_once_after_a_month_away(): void
    {
        $process = $this->process();
        $this->repeat($process, ['repeats' => 'weekly', 'next_on' => '2027-01-18']);
        $this->assertSame([], $this->offered($this->owner));

        $this->on('2027-01-18 00:30');
        $this->assertSame([$process->name], $this->offered($this->owner));
        $this->assertSame([$process->name], $this->offered($this->manager));
        $this->assertSame([], $this->offered($this->member), 'a member may not start it');

        $this->on('2027-02-17 09:00');
        $this->assertSame([$process->name], $this->offered($this->owner));
        $this->home($this->owner)->assertSee('Due since 18 Jan')->assertSee('Start it')->assertSee('Skip this time');

        $this->actingAs($this->owner)->post(route('business.processes.repeat.start', [$this->team, $process]))->assertRedirect(route('business.processes.run', [$this->team, $process->runs()->firstOrFail()]));
        $this->assertSame('2027-02-22', $process->fresh()->repeats_next_on->toDateString());
        // A second press starts nothing more.
        $this->actingAs($this->owner)->post(route('business.processes.repeat.start', [$this->team, $process]))->assertRedirect(route('dashboard'));
        $this->assertSame(1, $process->runs()->count());
        $this->assertSame([], $this->offered($this->owner));
    }

    public function test_the_next_one_gives_each_step_to_whoever_had_it_and_says_when_the_last_is_still_open(): void
    {
        $process = $this->process();
        $count = count($process->currentVersion->stepsForLevel());
        $approvals = collect($process->currentVersion->stepsForLevel())->pluck('approval');
        $who = $approvals->map(fn (bool $approval, int $i): int => $approval ? $this->owner->id : ($i === 0 ? $this->member->id : $this->manager->id))->all();
        app(ProcessService::class)->startRun($process, $this->owner, null, $who);
        $this->repeat($process, ['repeats' => 'monthly', 'next_on' => '2027-01-13']);

        $this->home($this->owner)->assertSee('The one started on 13 Jan is still open.');
        $this->actingAs($this->owner)->post(route('business.processes.repeat.start', [$this->team, $process]));
        $this->assertCount($count, $who);
        $this->assertSame($who, $process->runs()->latest('id')->first()->steps()->orderBy('position')->pluck('assignee_id')->all());
    }

    public function test_skipping_moves_to_the_next_date_and_setting_it_aside_is_not_offered(): void
    {
        $process = $this->process();
        $this->repeat($process, ['repeats' => 'monthly', 'next_on' => '2027-01-13']);
        $key = 'repeat:'.$process->id.':2027-01-13';
        $choose = fn (array $data): TestResponse => $this->actingAs($this->owner->fresh())->post(route('business.work.choose', $this->team), ['item' => $key, ...$data]);
        $choose(['choice' => 'not_for_us', 'reason' => 'No'])->assertForbidden();
        $choose(['choice' => 'later', 'until' => '2027-01-20'])->assertRedirect();
        $this->assertSame([], $this->offered($this->owner));
        $this->assertSame([$process->name], $this->offered($this->manager), 'later is one person’s choice');

        $this->actingAs($this->member)->post(route('business.processes.repeat.skip', [$this->team, $process]))->assertForbidden();
        $this->actingAs($this->manager)->post(route('business.processes.repeat.skip', [$this->team, $process]))->assertRedirect();
        $this->assertSame('2027-02-13', $process->fresh()->repeats_next_on->toDateString());
        $this->on('2027-02-13 08:00');
        $this->assertSame([$process->name], $this->offered($this->owner), 'the choice about January does not hide February');

        app(ProcessService::class)->retire($process->fresh(), $this->owner);
        $this->assertSame([], $this->offered($this->owner));
    }

    public function test_it_starts_by_itself_only_when_told_to_and_never_piles_up(): void
    {
        $process = $this->process();
        $this->repeat($process, ['repeats' => 'weekly', 'next_on' => '2027-01-18', 'starts' => '1']);
        $this->home($this->member);
        $this->assertSame(0, $process->runs()->count());

        $this->on('2027-01-18 08:00');
        $this->home($this->member);
        $this->home($this->member);
        $run = $process->runs()->sole();
        $this->assertSame($this->owner->id, (int) $run->started_by);
        // Nobody has its first step yet, so it is on the list of those who may do it.
        $this->assertTrue(app(WorkList::class)->for($this->team, $this->manager->fresh())['lines']->contains('key', 'step:'.$run->steps()->orderBy('position')->first()->id));

        // Still open a week later: offered, not started on top.
        $this->on('2027-01-25 08:00');
        $this->home($this->owner);
        $this->assertSame(1, $process->runs()->count());
        $this->assertSame([$process->name], $this->offered($this->owner));
        $this->finish($run, $this->owner);
        $this->home($this->owner);
        $this->assertSame(2, $process->runs()->count());

        // The person who said so may no longer start it.
        $this->finish($process->runs()->latest('id')->first(), $this->owner);
        $process->update(['repeats_by' => $this->member->id]);
        $this->on('2027-02-01 08:00');
        $this->home($this->owner);
        $this->assertSame(2, $process->runs()->count());
    }

    public function test_the_first_visit_of_a_week_opens_with_a_review_until_it_is_closed(): void
    {
        $this->home($this->owner)->assertDontSee('data-week-review', false);

        $finished = app(ProcessService::class)->startRun($this->process(), $this->owner, 'January', []);
        $open = app(ProcessService::class)->startRun($this->process('monthly-bookkeeping-close'), $this->owner, null, []);
        // Sunday night in South Africa still belongs to the week that ends.
        $this->on('2027-01-17 23:30');
        $this->finish($finished, $this->manager);
        $this->home($this->owner)->assertDontSee('data-week-review', false);

        $this->on('2027-01-18 00:30');
        $this->home($this->owner)->assertSee('data-week-review', false)->assertSee('Last week, 11 to 17 January')->assertSeeInOrder(['Finished', $finished->process->name.': January', 'Still open', $open->process->name, 'Coming up this week']);
        $this->home($this->manager)->assertSee('You finished '.$finished->steps->count().' steps.');
        // A member with no part in either sees no review of them.
        $this->home($this->member)->assertDontSee('data-week-review', false);

        $this->actingAs($this->owner)->post(route('business.week.close', $this->team))->assertRedirect(route('dashboard'));
        $this->home($this->owner)->assertDontSee('data-week-review', false);
        $this->home($this->manager)->assertSee('data-week-review', false);

        // What the review suggests is named as the process is.
        $this->home($this->manager)->assertDontSee('Start Setting');

        // A month away is one review, and closing it keeps one row.
        $this->on('2027-02-16 09:00');
        $this->home($this->owner)->assertSee('Last week, 8 to 14 February')->assertSee('late');
        $this->actingAs($this->owner)->post(route('business.week.close', $this->team));
        $this->assertSame('2027-02-15', WeekReview::where('user_id', $this->owner->id)->sole()->week_of->toDateString());
    }

    public function test_a_week_over_the_year_end_names_both_months(): void
    {
        DB::table('teams')->where('id', $this->team->id)->update(['created_at' => '2026-12-01']);
        $this->on('2026-12-30 10:00');
        app(ProcessService::class)->startRun($this->process(), $this->owner, null, []);
        $this->on('2027-01-04 08:00');
        $this->home($this->owner)->assertSee('Last week, 28 December to 3 January');
    }

    public function test_a_finished_run_points_to_setting_it_to_come_round(): void
    {
        $process = $this->process();
        $run = app(ProcessService::class)->startRun($process, $this->owner, null, []);
        $this->finish($run, $this->owner);
        $page = fn (User $user): TestResponse => $this->actingAs($user)->get(route('business.processes.run', [$this->team, $run]))->assertOk();
        $page($this->owner)->assertSee('This usually comes round every month.');
        $page($this->manager)->assertDontSee('This usually comes round');
        app(Repeats::class)->set($process, $this->owner, 'monthly', CarbonImmutable::parse('2027-01-31'), false);
        $page($this->manager)->assertSee('The next one is on 31 January 2027.');
    }
}
