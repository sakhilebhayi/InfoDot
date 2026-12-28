<?php

namespace Tests\Feature\Journey;

use App\Models\BusinessGoal;
use App\Models\BusinessKind;
use App\Models\GuidanceResult;
use App\Models\JourneySetting;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Team;
use App\Models\Topic;
use App\Models\User;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\ProcessRecommendations;
use App\Services\Journey\WorkList;
use App\Services\Knowledge\AnswerService;
use App\Services\Knowledge\LinkRecord;
use App\Services\Onboarding\Joining;
use App\Services\Processes\ProcessService;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Guided onboarding G9: the thirteen situations of the owner's brief, each walked through the real pages with every switch as it is on the
 * live site. The trade processes are still being checked, as they are there, so nothing of them may show.
 */
class ThirteenSituationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-01-13 08:00');
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path('processes/industry_*.php'))] as $file) {
            TemplateDrafts::load((string) $file);
        }
        $trades = array_keys(array_merge(...array_map(fn (string $file): array => require $file, (array) glob(database_path('processes/industry_trade_*.php')))));
        ProcessTemplate::whereNotIn('slug', $trades)->update(['status' => ProcessTemplate::PUBLISHED]);
        $this->assertNotSame(0, ProcessTemplate::where('status', '!=', ProcessTemplate::PUBLISHED)->count());
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'workspace'])->update(['state' => 'available']);
        app(LinkRecord::class)->rebuild();
        app()->forgetScopedInstances();
    }

    /**
     * Joins through the real screens.
     *
     * @param  array<string, string>  $now
     * @return array{User, Team}
     */
    private function joins(string $situation, ?string $kind, ?string $name, array $now): array
    {
        $user = User::factory()->create(['name' => 'Lindiwe Dube', 'email_verified_at' => now()]);
        $user->forceFill(['current_team_id' => Team::factory()->create(['user_id' => $user->id, 'personal_team' => true])->id])->save();
        app()->forgetScopedInstances();
        $this->flushSession();
        $this->actingAs($user)->post(route('joining.situation.save'), ['situation' => $situation])->assertSessionHasNoErrors();
        $this->post(route('joining.kind.save'), $kind === null ? [] : ['kind' => $kind])->assertSessionHasNoErrors();
        $this->post(route('joining.name.save'), $name === null ? ['no_name' => 1] : ['name' => $name, 'visibility' => 'private'])->assertSessionHasNoErrors();
        $team = Team::where('user_id', $user->id)->where('personal_team', false)->sole();
        $this->post(route('joining.now.save', $team), $now)->assertSessionHasNoErrors();

        return [$user->fresh(), $team->fresh()];
    }

    private function page(User $user, string $url): TestResponse
    {
        app()->forgetScopedInstances();

        return $this->actingAs($user->fresh())->get($url)->assertOk();
    }

    /** @return array<string, mixed> */
    private function desk(User $user, Team $team): array
    {
        app()->forgetScopedInstances();

        return app(JourneyDesk::class)->for($team->fresh(), $user->fresh());
    }

    /** @return Collection<int, array<string, mixed>> */
    private function lines(User $user, Team $team): Collection
    {
        app()->forgetScopedInstances();

        return app(WorkList::class)->for($team->fresh(), $user->fresh())['lines'];
    }

    private function starts(User $user, Team $team, string $slug): ProcessRun
    {
        $this->actingAs($user->fresh())->post(route('business.journey.start', [$team, ProcessTemplate::where('slug', $slug)->sole()]))->assertSessionHasNoErrors();

        return ProcessRun::where('team_id', $team->id)->latest('id')->firstOrFail();
    }

    private function finishes(User $user, ProcessRun $run): void
    {
        foreach ($run->steps()->orderBy('position')->get() as $step) {
            app(ProcessService::class)->tick($step, $user, null);
        }
    }

    /**
     * Whatever is offered opens for the person it is offered to, says why it is there, and is published.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function everythingOfferedOpens(User $user, Team $team): Collection
    {
        $lines = $this->lines($user, $team);
        $this->assertNotEmpty($lines);
        foreach ($lines as $line) {
            $this->assertNotSame('', trim($line['why']), $line['title']);
            $this->page($user, $line['url']);
            $this->assertTrue(! isset($line['template']) || $line['template']->status === ProcessTemplate::PUBLISHED, $line['title']);
        }

        return $lines;
    }

    public function test_1_somebody_with_only_an_idea(): void
    {
        [$user, $team] = $this->joins('idea', null, null, ['challenge' => 'idea']);

        $this->assertSame([Joining::NO_NAME, 'idea'], [$team->name, $team->profile->stage]);
        $this->page($user, route('joining.first', $team))->assertSee('Start here')->assertSee('Testing a business idea before spending money')
            ->assertSee('You said finding a profitable idea is one of your biggest challenges.');
        // They never said they have a skill, so the page does not speak of one.
        $this->page($user, route('dashboard'))->assertSee('Do this today')->assertSee('What you offer, said so a customer understands it')->assertDontSee('Your skill');
        $this->assertSame(1, $this->desk($user, $team)['current']);
        $this->everythingOfferedOpens($user, $team);
    }

    public function test_2_somebody_starting_a_plumbing_business(): void
    {
        [$user, $team] = $this->joins('start', 'plumbing', null, ['stage' => 'starting', 'employs' => JourneySetting::NONE, 'challenge' => 'customers']);

        $this->assertSame('construction', $team->industry);
        $this->page($user, route('joining.first', $team))->assertSee('InfoDot has work written for Plumbing that is still being checked')
            ->assertSee('may only be done by someone qualified or registered for it')->assertSee('and your business is just starting.');
        $lines = $this->everythingOfferedOpens($user, $team);
        $this->assertStringContainsString('finding customers', $lines->firstWhere('key', 'process:finding-your-first-customers')['why']);
        // The musts come first, then what they asked for help with.
        $this->assertSame('asked', $lines->where('kind', '!=', 'profile')->first(fn (array $l): bool => ($l['facts']['must'] ?? null) !== true)['kind']);
        $this->page($user, route('dashboard'))->assertSee('Start Finding your first customers')->assertDontSee('Running plumbing jobs');
    }

    public function test_3_a_shop_that_has_been_trading_for_years(): void
    {
        [$user, $team] = $this->joins('have', 'shop', 'Corner Shop', ['stage' => 'established', 'employs' => JourneySetting::YES, 'challenge' => 'finances']);

        $this->assertSame(5, $this->desk($user, $team)['current'], 'it does not start at the beginning');
        $this->page($user, route('joining.first', $team))->assertSee('from earlier levels to confirm')->assertDontSee('Testing a business idea');
        $this->page($user, route('dashboard'))->assertSee('Say what the business already does')->assertSee('Start Forecasting cash flow each month')->assertDontSee('Testing a business idea');
        $this->everythingOfferedOpens($user, $team);
    }

    public function test_4_a_consultant_working_alone(): void
    {
        [$user, $team] = $this->joins('self', 'consulting', 'Dube Advice', ['stage' => 'running', 'employs' => JourneySetting::NONE, 'challenge' => 'customers']);

        $this->page($user, route('dashboard'))->assertSee('Start Planning and running a marketing campaign')
            ->assertDontSee('stock')->assertDontSee('premises')->assertDontSee('payroll')->assertDontSee('employee');
        $this->everythingOfferedOpens($user, $team);
    }

    public function test_5_a_builder_with_staff(): void
    {
        [$user, $team] = $this->joins('have', 'small-building', 'Nkosi Build', ['stage' => 'growing', 'employs' => JourneySetting::YES, 'challenge' => 'employees']);

        $this->assertSame(4, $this->desk($user, $team)['current']);
        $lines = $this->everythingOfferedOpens($user, $team);
        $must = $lines->filter(fn (array $l): bool => ($l['facts']['must'] ?? null) === true)->pluck('key');
        foreach (['hiring-and-onboarding-an-employee', 'monthly-payroll-and-emp201', 'workplace-health-and-safety-basics', 'approving-and-recording-leave'] as $slug) {
            $this->assertContains('process:'.$slug, $must);
        }
        $this->assertSame('asked', $lines->firstWhere('key', 'process:running-the-weekly-staff-meeting')['kind']);
        $this->page($user, route('dashboard'))->assertSee('You said managing employees is one of your biggest challenges.');
    }

    public function test_6_one_owner_with_two_businesses(): void
    {
        [$user, $shop] = $this->joins('have', 'shop', 'Corner Shop', ['stage' => 'running', 'employs' => JourneySetting::NONE, 'challenge' => 'finances']);
        $advice = Team::factory()->create(['user_id' => $user->id, 'personal_team' => false, 'name' => 'Dube Advice']);
        $advice->profileOrNew()->forceFill(['stage' => 'running', 'challenges' => ['customers']])->save();
        BusinessKind::choose($advice, $user, 'consulting');
        $run = $this->starts($user, $shop, 'monthly-stock-count');

        $this->page($user, route('dashboard'))->assertSee('Corner Shop')->assertSee($run->steps()->orderBy('position')->first()->title);
        $user->forceFill(['current_team_id' => $advice->id])->save();
        $this->page($user, route('dashboard'))->assertSee('Start Planning and running a marketing campaign')->assertDontSee('stock')->assertDontSee('managing finances is one of your biggest challenges');
        $this->assertSame([], $this->lines($user, $advice)->whereIn('kind', ['step', 'stopped'])->all());
        $this->get(route('business.processes.run', [$advice, $run]))->assertNotFound();
        // Coming back, everything is as it was left.
        $user->forceFill(['current_team_id' => $shop->id])->save();
        $this->page($user, route('dashboard'))->assertSee('Continue where you stopped');
    }

    public function test_7_and_8_stuck_halfway_then_the_question_is_solved(): void
    {
        [$user, $team] = $this->joins('have', 'shop', 'Corner Shop', ['stage' => 'running', 'employs' => JourneySetting::NONE]);
        $run = $this->starts($user, $team, 'monthly-stock-count');
        [$first, $step] = $run->steps()->orderBy('position')->take(2)->get()->all();
        app(ProcessService::class)->tick($first, $user, null);

        $this->page($user, route('business.processes.run', [$team, $run]))->assertSee(route('seek', ['step' => $step->id]), false);
        $this->page($user, route('seek', ['step' => $step->id]))->assertSee('Asking other businesses about step 2 of');
        $topic = Topic::query()->first() ?? Topic::factory()->create();
        $this->travel(5)->minutes();
        $this->post(route('questions.add'), ['question' => 'How do you count loose sweets?', 'description' => 'We sell them by weight.', 'publish' => '1', 'step' => $step->id, 'topics' => [$topic->id]])->assertSessionHasNoErrors();
        $question = Questions::latest('id')->firstOrFail();

        $this->page($user, route('dashboard'))->assertSee('Continue where you stopped')->assertSee('you asked a question about it');
        $this->page($user, route('business.processes.run', [$team, $run]))->assertSee('How do you count loose sweets?')->assertSee('No answer yet');

        [$helper] = $this->joins('have', 'restaurant', 'Helpful Kitchen', ['stage' => 'running']);
        $answer = app(AnswerService::class)->publish($question, $helper, 'Weigh the jar full, then take off the weight of the jar when it is empty.');
        $this->page($user, route('business.processes.run', [$team, $run]))->assertSee('1 answer to read');

        app(AnswerService::class)->accept($answer, $user);
        $this->page($user, route('business.processes.run', [$team, $run]))->assertSee('Solved')->assertDontSee('1 answer to read');
        $this->page($user, route('dashboard'))->assertSee('the question you asked about it is solved');
        // A solved question is not a finished step: only the person ticks it.
        $this->assertNull($step->fresh()->done_at);
        // The one who helped sees the question and never the step.
        $this->page($helper, route('questions.view', $question->id))->assertDontSee('Asked from step');
        $this->get(route('business.processes.run', [$team, $run]))->assertNotFound();
    }

    public function test_9_the_way_they_followed_did_not_work(): void
    {
        [$user, $team] = $this->joins('have', 'shop', 'Corner Shop', ['stage' => 'running', 'employs' => JourneySetting::NONE]);
        $run = $this->starts($user, $team, 'monthly-stock-count');
        $this->finishes($user, $run);
        $this->page($user, route('business.processes.run', [$team, $run]))->assertSee('Did it work?');
        $step = $run->steps()->orderBy('position')->first();
        $this->post(route('business.processes.run.worked', [$team, $run]), ['result' => 'failed', 'step' => $step->id, 'problem' => 'The shelves have no numbers'])->assertSessionHasNoErrors();

        $offered = collect(GuidanceResult::sole()->offered);
        $this->assertNotEmpty($offered);
        $offered->each(fn (array $offer) => $this->page($user, $offer['url']));
        $this->page($user, route('business.processes.run', [$team, $run]))->assertSee('What could help')->assertSee('The shelves have no numbers');
        $this->page($user, route('business.activity', $team))->assertSee('Monthly stock count');
    }

    public function test_10_and_11_a_week_that_was_finished_and_one_that_was_not(): void
    {
        [$user, $team] = $this->joins('have', 'shop', 'Corner Shop', ['stage' => 'running', 'employs' => JourneySetting::NONE]);
        $count = $this->starts($user, $team, 'monthly-stock-count');
        $this->finishes($user, $count);
        // Everything is done: the page says what follows, and why.
        $next = $this->everythingOfferedOpens($user, $team);
        $this->assertNotContains('process:monthly-stock-count', $next->pluck('key'));
        $this->assertContains('follows', $next->pluck('kind'));

        $open = $this->starts($user, $team, 'monthly-bookkeeping-close');
        $step = $open->steps()->orderBy('position')->first();
        app(ProcessService::class)->tick($step, $user, null);
        $this->travelTo('2027-01-18 08:00');
        $this->page($user, route('dashboard'))->assertSee('Last week, 11 to 17 January')->assertSeeInOrder(['Finished', $count->process->name, 'Still open', $open->process->name]);
        $this->post(route('business.week.close', $team))->assertRedirect(route('dashboard'));
        // What was done stays done, and what was not is still first.
        $this->assertNotNull($step->fresh()->done_at);
        $this->page($user, route('dashboard'))->assertDontSee('data-week-review', false)->assertSee('Continue where you stopped')->assertSee($open->steps()->whereNull('done_at')->orderBy('position')->first()->title);
    }

    public function test_12_somebody_back_after_nine_days(): void
    {
        [$user, $team] = $this->joins('self', 'consulting', 'Dube Advice', ['stage' => 'running', 'employs' => JourneySetting::NONE]);
        $run = $this->starts($user, $team, 'monthly-bookkeeping-close');
        [$first, $second] = $run->steps()->orderBy('position')->take(2)->get()->all();
        app(ProcessService::class)->tick($first, $user, null);

        $this->travelTo('2027-01-22 09:00');
        $this->page($user, route('dashboard'))->assertSee('Continue where you stopped')->assertSee($second->title)->assertSee('You stopped here on 13 Jan');
        $this->assertSame('step:'.$second->id, $this->lines($user, $team)->first()['key']);
        $this->page($user, $this->lines($user, $team)->first()['url']);
    }

    public function test_13_the_kind_of_business_and_the_goal_change(): void
    {
        [$user, $team] = $this->joins('self', 'consulting', 'Dube and Daughters', ['stage' => 'running', 'employs' => JourneySetting::NONE]);
        $done = $this->starts($user, $team, 'monthly-bookkeeping-close');
        $this->finishes($user, $done);
        $state = fn (string $slug): ?string => collect($this->desk($user, $team)['items'])->first(fn (array $i): bool => $i['template']->slug === $slug)['state'] ?? null;
        $this->assertSame('not_for_us', $state('monthly-stock-count'));

        $this->actingAs($user->fresh())->post(route('business.journey.kind.store', $team), ['kind' => 'shop'])->assertSessionHasNoErrors();
        $this->delete(route('business.journey.kind.destroy', [$team, 'consulting']))->assertRedirect();
        $this->assertSame('todo', $state('monthly-stock-count'), 'the journey follows');
        $this->assertSame('done', $state('monthly-bookkeeping-close'), 'what was done is kept');

        $this->post(route('business.goals.store', $team), ['title' => 'Win more customers', 'unit' => 'customers', 'start_value' => 10, 'target_value' => 30,
            'due_on' => '2027-07-31', 'owner_id' => $user->id, 'templates' => [ProcessTemplate::where('slug', 'planning-and-running-a-marketing-campaign')->value('id')]])->assertSessionHasNoErrors();
        $goal = BusinessGoal::sole();
        $this->assertStringContainsString('Win more customers', $this->lines($user, $team)->firstWhere('key', 'process:planning-and-running-a-marketing-campaign')['why']);

        $this->post(route('business.goals.close', [$team, $goal]), ['outcome' => 'not_achieved'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Win more customers', (string) ($this->lines($user, $team)->firstWhere('key', 'process:planning-and-running-a-marketing-campaign')['why'] ?? ''));
        $this->everythingOfferedOpens($user, $team);
    }

    public function test_everything_a_person_can_ask_help_with_gets_an_answer(): void
    {
        foreach (array_keys((array) config('journey.challenges')) as $challenge) {
            // Expanding is for a business that is already growing.
            foreach ($challenge === 'expansion' ? ['growing', 'established'] : ['starting', 'running', 'growing', 'established'] as $stage) {
                [$user, $team] = $this->joins('have', 'shop', 'Corner Shop', ['stage' => $stage, 'employs' => JourneySetting::YES, 'challenge' => $challenge]);
                $asked = app(ProcessRecommendations::class)->asked($team);
                $this->assertNotNull($asked, $challenge.' at '.$stage);
                $this->assertStringStartsWith('You said ', $asked['reason']);
                $this->assertTrue($this->lines($user, $team)->contains('key', 'process:'.$asked['template']->slug), $challenge.' at '.$stage);
            }
        }

        // A manager did not say it, so they are not told that they did.
        $manager = User::factory()->create(['current_team_id' => $team->id]);
        $team->users()->attach($manager, ['role' => 'manager']);
        $this->assertNotContains('asked', $this->lines($manager, $team)->pluck('kind'));
    }
}
