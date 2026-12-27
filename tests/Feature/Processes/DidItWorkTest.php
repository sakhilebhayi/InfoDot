<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessMilestone;
use App\Models\BusinessProcess;
use App\Models\GuidanceResult;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\SavedSolution;
use App\Models\SolutionConfirmation;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Journey\BusinessGoals;
use App\Services\Journey\JourneySetup;
use App\Services\Processes\ProcessService;
use App\Services\Results\Milestones;
use App\Services\Results\ResultTotals;
use App\Services\Results\StepHelp;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Guided onboarding G5: whether something worked, help at once when it did not, milestones, finished levels and the whole history. */
class DidItWorkTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-10 08:00');
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        [$this->team, $this->owner] = $this->business();
        $this->manager = $this->join('manager');
        $this->member = $this->join('member');
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'workspace', 'work_list', 'journey_goals'])->update(['state' => 'available']);
        $this->turn('available');
    }

    /** @return array{Team, User} */
    private function business(): array
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return [$team, $owner->fresh()];
    }

    private function join(string $role): User
    {
        $user = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($user, ['role' => $role]);

        return $user;
    }

    private function turn(string $state): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'did_it_work')->update(['state' => $state]);
        app()->forgetScopedInstances();
    }

    private function process(?Team $team = null, ?User $owner = null, string $slug = 'monthly-stock-count'): BusinessProcess
    {
        $service = app(ProcessService::class);

        return $service->approve($service->createFromTemplate($team ?? $this->team, $owner ?? $this->owner, ProcessTemplate::where('slug', $slug)->firstOrFail())->draft, $owner ?? $this->owner);
    }

    private function finished(BusinessProcess $process, ?User $by = null): ProcessRun
    {
        $by ??= $this->owner;
        $run = app(ProcessService::class)->startRun($process, $by, 'A run', []);
        foreach ($run->steps as $step) {
            app(ProcessService::class)->tick($step, $by, null);
        }

        return $run->fresh();
    }

    /** @param array<string, mixed> $more */
    private function say(ProcessRun $run, string $result, ?User $as = null, array $more = []): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->post(route('business.processes.run.worked', [$run->team_id === $this->team->id ? $this->team : $run->process->team, $run]), ['result' => $result, ...$more]);
    }

    private function solution(?User $author = null): Solutions
    {
        return Solutions::withoutSyncingToSearch(fn () => Solutions::create(['user_id' => ($author ?? User::factory()->create())->id, 'solution_title' => 'Counting stock without closing the shop',
            'solution_description' => 'Count one shelf a day.', 'tags' => 'stock', 'duration' => 1, 'duration_type' => 'days', 'steps' => 1, 'visibility' => 'public']));
    }

    /** The history itself, without the search box above it, which lists recent questions and guides on every page. */
    private function history(User $user, int $page = 0): string
    {
        return Str::between((string) $this->actingAs($user)->get(route('business.activity', [$this->team, 'page' => $page]))->assertOk()->getContent(), 'data-company-activity', '</section>');
    }

    public function test_switched_off_nothing_is_asked_kept_or_shown_and_the_migration_goes_back(): void
    {
        $this->turn('development');
        $run = $this->finished($this->process());
        $solution = $this->solution();
        SavedSolution::create(['user_id' => $this->owner->id, 'solution_id' => $solution->id, 'status' => 'saved', 'created_at' => now()->subWeek()]);

        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertDontSee('data-did-it-work', false);
        $this->actingAs($this->owner)->get(route('solutions.view', ['id' => $solution->id]))->assertOk()->assertDontSee('data-did-it-work', false);
        $this->actingAs($this->owner)->get(route('business.activity', $this->team))->assertOk()->assertDontSee('milestones')->assertDontSee('data-activity-pages', false);
        $this->say($run, 'worked')->assertNotFound();
        $this->actingAs($this->owner)->post(route('solutions.worked', $solution->id), ['result' => 'worked'])->assertNotFound();
        $this->assertSame(0, GuidanceResult::count() + BusinessMilestone::count());

        $migration = require database_path('migrations/2027_01_17_130000_create_guidance_results_and_milestones.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('guidance_results'));
        $migration->up();
        $this->assertSame('development', DB::table('platform_features')->where('key', 'did_it_work')->value('state'));
    }

    public function test_only_the_owner_administrators_and_managers_confirm_a_result_for_the_business(): void
    {
        $run = $this->finished($this->process());

        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertDontSee('data-did-it-work', false);
        $this->say($run, 'worked', $this->member)->assertForbidden();
        $this->actingAs($this->manager)->get(route('business.processes.run', [$this->team, $run]))->assertSee('Too early to say')->assertSee('Seen only in your business.');
        $this->say($run, 'worked', $this->manager)->assertRedirect();
        $this->say($run, 'brilliant')->assertSessionHasErrors('result');
        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))->assertSee('It worked, the business said on 10 February 2027.');

        [$elsewhere, $stranger] = $this->business();
        $this->actingAs($stranger)->post(route('business.processes.run.worked', [$elsewhere, $run]), ['result' => 'failed'])->assertNotFound();
        $this->assertSame(['worked'], GuidanceResult::pluck('result')->all());
    }

    public function test_an_open_run_is_not_asked_about(): void
    {
        $run = app(ProcessService::class)->startRun($this->process(), $this->owner, 'Open', []);

        $this->say($run, 'worked')->assertForbidden();
    }

    public function test_did_not_work_opens_help_at_once_and_a_change_of_mind_clears_it(): void
    {
        $run = $this->finished($this->process());
        $step = $run->steps->first();
        $other = $this->finished($this->process(slug: 'opening-the-business-bank-account'))->steps->first();

        $this->say($run, 'failed', more: ['step' => $other->id])->assertSessionHasErrors('step');
        $this->say($run, 'failed', more: ['step' => $step->id, 'problem' => 'The shelves were not numbered'])->assertSessionHasNoErrors();

        $said = GuidanceResult::firstOrFail();
        $this->assertSame($step->id, $said->step_id);
        $this->assertSame('ask', collect($said->offered)->last()['kind']);
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertSee('What could help')->assertSee('The shelves were not numbered')
            ->assertSee(route('seek', ['step' => $step->id]), false);

        $this->say($run, 'worked');
        $said->refresh();
        $this->assertNull($said->problem);
        $this->assertNull($said->offered);
    }

    public function test_a_saved_guide_is_asked_about_on_a_later_day_and_the_answer_is_seen_by_nobody_else(): void
    {
        $solution = $this->solution();
        DB::table('solutions_step')->insert(['user_id' => $solution->user_id, 'solution_id' => $solution->id, 'solution_heading' => 'Count a shelf', 'solution_body' => 'One a day', 'created_at' => now()]);
        $page = fn (): TestResponse => $this->actingAs($this->owner)->get(route('solutions.view', ['id' => $solution->id]))->assertOk();
        $page()->assertDontSee('data-did-it-work', false);
        SavedSolution::create(['user_id' => $this->owner->id, 'solution_id' => $solution->id, 'status' => 'saved']);
        $page()->assertDontSee('data-did-it-work', false);
        $this->assertSame(0, GuidanceResult::count(), 'opening a guide records nothing');

        $this->travel(1)->days();
        $page()->assertSee('data-did-it-work', false)->assertSee('Only you see your answer.')->assertDontSee('Your name is added')->assertSee('Not tried yet')->assertDontSee('Which step was the trouble?');
        $say = fn (string $result): TestResponse => $this->actingAs($this->owner)->post(route('solutions.worked', $solution->id), ['result' => $result, 'problem' => 'No time'])->assertRedirect();

        $say('failed');
        $this->assertSame(0, SolutionConfirmation::count());
        $page()->assertSee('What could help')->assertSee('Ask other businesses');
        $this->actingAs($this->member)->get(route('solutions.view', ['id' => $solution->id]))->assertDontSee('No time');
        $this->assertStringNotContainsString($solution->solution_title, $this->history($this->manager));

        $say('worked');
        $this->assertSame(0, SolutionConfirmation::count(), 'no name and no count on the page');
        $this->assertSame(0, UserNotice::where('kind', UserNotice::SOLUTION_CONFIRMED)->count(), 'the author is not told who it was');
        $this->actingAs($this->member)->get(route('solutions.view', ['id' => $solution->id]))->assertOk()->assertDontSee($this->owner->name);
        $say('partly');
        $this->assertSame(1, GuidanceResult::count());
    }

    public function test_the_public_button_stays_a_choice_of_its_own(): void
    {
        $solution = $this->solution();
        SolutionConfirmation::create(['solution_id' => $solution->id, 'user_id' => $this->owner->id]);

        foreach (['worked', 'failed', 'not_yet'] as $result) {
            $this->actingAs($this->owner)->post(route('solutions.worked', $solution->id), ['result' => $result])->assertRedirect();
            $this->assertSame(1, SolutionConfirmation::count(), 'what a person said in public changes only with the public button');
        }
    }

    public function test_milestones_say_how_they_are_known_and_go_when_the_business_takes_its_word_back(): void
    {
        $process = $this->process();
        $first = $this->finished($process);
        $second = $this->finished($process);
        $this->assertSame([['process', 'infodot']], BusinessMilestone::get(['kind', 'known'])->map(fn ($m) => [$m->kind, $m->known])->all());

        $this->say($first, 'worked');
        $this->say($second, 'worked');
        $this->assertSame('business', BusinessMilestone::where('kind', 'result')->sole()->known);
        $this->say($first, 'failed');
        $this->assertTrue(BusinessMilestone::where('kind', 'result')->exists(), 'the second run still worked');
        $this->say($second, 'partly');
        $this->assertFalse(BusinessMilestone::where('kind', 'result')->exists());
    }

    public function test_a_run_every_step_of_which_a_platform_reported_is_told_apart(): void
    {
        $run = app(ProcessService::class)->startRun($this->process(), $this->owner, 'Reported', []);
        $run->steps()->update(['done_at' => now(), 'outcome' => 'verified']);
        $run->update(['status' => ProcessRun::DONE, 'completed_at' => now()]);

        app(Milestones::class)->runFinished($run->fresh(), null);
        $this->assertSame('platform', BusinessMilestone::sole()->known);
    }

    public function test_a_level_is_finished_when_every_must_is_settled_and_one_result_is_confirmed(): void
    {
        $setup = app(JourneySetup::class);
        $templates = $setup->templates($this->team, 1);
        $run = $this->finished($this->process(slug: $templates->first()->slug));
        $level = fn (): array => app(Milestones::class)->standing($this->team->fresh())[1];

        $setup->answerLevel($this->team, $this->owner, 1, $templates->skip(1)->mapWithKeys(fn (ProcessTemplate $t) => [$t->id => 'in_place'])->all(), []);
        $this->assertSame($level()['needed'], $level()['settled']);
        $this->assertFalse($level()['finished'], 'nothing has been confirmed to work');
        $this->actingAs($this->owner)->get(route('business.journey.progress', $this->team))->assertOk()->assertSee('your word that one of its processes worked');

        $this->say($run, 'worked');
        $this->assertTrue($level()['finished']);
        $this->actingAs($this->owner)->get(route('business.journey.progress', $this->team))->assertSee('This level is finished.')->assertSee('Finished level 1')->assertSee('Confirmed by the business');

        // The answer is forgotten after two years; what was confirmed is not.
        $this->travel(25)->months();
        $this->say($this->finished($this->process(slug: 'monthly-stock-count')), 'not_yet');
        $this->assertSame(1, GuidanceResult::count());
        $this->assertTrue($level()['finished']);

        $setup->answerLevel($this->team, $this->owner, 1, [$templates->last()->id => 'not_yet'], []);
        $this->assertFalse(BusinessMilestone::where('kind', 'level')->where('ref', '1')->exists());
    }

    public function test_moderators_see_totals_only_from_five_businesses(): void
    {
        $solution = $this->solution();
        for ($i = 1; $i <= 4; $i++) {
            [$team, $owner] = $this->business();
            $this->say($this->finished($this->process($team, $owner), $owner), 'worked', $owner);
            $this->actingAs($owner)->post(route('solutions.worked', $solution->id), ['result' => 'failed', 'problem' => 'Secret words']);
        }
        // More answers from one of them are still four businesses, and "not tried yet" says nothing.
        $this->say($this->finished(BusinessProcess::where('team_id', $team->id)->firstOrFail(), $owner), 'partly', $owner);
        $this->actingAs($this->owner)->post(route('solutions.worked', $solution->id), ['result' => 'not_yet']);
        $this->assertCount(0, app(ResultTotals::class)->all());

        $this->say($this->finished($this->process()), 'failed');
        $this->actingAs($this->owner)->post(route('solutions.worked', $solution->id), ['result' => 'worked']);
        $lines = app(ResultTotals::class)->all();
        $this->assertSame([[5, 1, 0, 4], [5, 4, 1, 1]], $lines->map(fn (array $l) => [$l['businesses'], $l['worked'], $l['partly'], $l['failed']])->all());

        $this->actingAs($this->owner)->get(route('moderation.results'))->assertForbidden();
        $moderator = User::factory()->create();
        $moderator->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($moderator)->get(route('moderation.results'))->assertOk()->assertSee($solution->solution_title)->assertDontSee('Secret words')->assertDontSee($this->team->name);
    }

    public function test_the_history_holds_goals_questions_results_and_older_pages(): void
    {
        $this->team->forceFill(['created_at' => now()->subDays(70)])->save();
        $goals = app(BusinessGoals::class);
        $goal = $goals->create($this->team, $this->owner, ['title' => 'Sell more bread', 'starter' => null, 'unit' => 'loaves', 'start_value' => 10, 'target_value' => 20, 'due_on' => '2027-06-01', 'owner_id' => $this->owner->id, 'templates' => []]);
        DB::table('business_goals')->update(['created_at' => now()->subDays(40)]);
        $goals->close($goal, $this->owner, true, null);
        Questions::withoutSyncingToSearch(fn () => Questions::create(['user_id' => $this->owner->id, 'team_id' => $this->team->id, 'visibility' => 'private', 'question' => 'Who counts the flour?', 'description' => 'x', 'status' => 0]));
        $this->say($this->finished($this->process()), 'worked');

        $page = fn (int $n): TestResponse => $this->actingAs($this->owner)->get(route('business.activity', [$this->team, 'page' => $n]))->assertOk();
        $page(0)->assertSee('Goal reached. Confirmed by the business')->assertSee('Who counts the flour?')->assertSee('It worked, the business said')->assertSee('Milestone. Done in InfoDot')->assertDontSee('Goal set')->assertSee('The 30 days before');
        $page(1)->assertSee('Back to the last days');
        $this->assertStringContainsString('Who counts the flour?', $this->history($this->owner));
        $this->assertStringContainsString('Goal set', $this->history($this->owner, 1));
        $this->assertStringNotContainsString('Who counts the flour?', $this->history($this->owner, 1));
        $page(99)->assertSee('Nothing in this time that you can see.')->assertDontSee('The 30 days before');
        $this->assertTrue(BusinessMilestone::where('kind', 'goal')->exists());

        $goals->reopen($goal->fresh());
        $this->assertFalse(BusinessMilestone::where('kind', 'goal')->exists());
    }

    public function test_the_guide_helps_with_the_step_a_person_is_on(): void
    {
        $run = app(ProcessService::class)->startRun($this->process(), $this->owner, 'Open', []);
        $here = route('business.processes.run', [$this->team, $run]);
        $ask = fn (User $user, string $q, string $here): array => $this->actingAs($user)->postJson(route('guide.answer'), ['q' => $q, 'here' => $here, 'team' => $user->current_team_id])->assertOk()->json('results');
        $step = $run->steps()->orderBy('position')->firstOrFail();

        $help = $ask($this->owner, StepHelp::QUESTION, $here);
        $this->assertSame('ask', end($help)['kind']);
        $this->assertStringContainsString($step->title, $help[0]['text']);
        $this->assertNotContains('ask', array_column($ask($this->owner, StepHelp::QUESTION, route('dashboard')), 'kind'));
        [, $stranger] = $this->business();
        $this->assertStringNotContainsString($step->title, (string) json_encode($ask($stranger, StepHelp::QUESTION, $here)));

        $this->actingAs($this->owner)->postJson(route('guide.suggestions'), ['page' => 'business.processes.run'])->assertJsonPath('suggestions.0', StepHelp::QUESTION);
        $this->turn('development');
        $this->assertNotContains(StepHelp::QUESTION, $this->actingAs($this->owner)->postJson(route('guide.suggestions'), ['page' => 'business.processes.run'])->json('suggestions'));
    }

    public function test_deleting_an_account_takes_its_own_answers_and_leaves_the_business_its_result(): void
    {
        $run = $this->finished($this->process());
        $this->say($run, 'worked', $this->manager);
        $this->actingAs($this->manager)->post(route('solutions.worked', $this->solution()->id), ['result' => 'failed']);

        $this->manager->delete();
        $this->assertNull(GuidanceResult::sole()->said_by);
        $this->team->delete();
        $this->assertSame(0, GuidanceResult::count() + BusinessMilestone::count());
    }
}
