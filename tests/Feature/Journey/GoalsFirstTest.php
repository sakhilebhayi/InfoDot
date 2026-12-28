<?php

namespace Tests\Feature\Journey;

use App\Models\BusinessGoal;
use App\Models\BusinessKind;
use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Models\WorkChoice;
use App\Services\Journey\BusinessGoals;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneyFit;
use App\Services\Journey\WorkList;
use App\Support\IndustryPacks;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Guided onboarding G7: a goal changes what comes first, never before what the law requires, and what is missing is said in words. */
class GoalsFirstTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'industry' => null]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();

        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path('processes/industry_*.php'))] as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'journey_fit', 'journey_goals', 'workspace', 'the_week', 'home_stages'])->update(['state' => 'available']);

        BusinessKind::create(['team_id' => $this->team->id, 'kind' => 'consulting', 'main' => true]);
        TeamProfile::where('team_id', $this->team->id)->delete();
        TeamProfile::forceCreate(['team_id' => $this->team->id, 'stage' => 'running', 'business_type' => 'company']);
        JourneySetting::updateOrCreate(['team_id' => $this->team->id], ['employs' => JourneySetting::NONE, 'chosen_level' => null]);
        $this->team->refresh();
    }

    private function template(string $slug): ProcessTemplate
    {
        return ProcessTemplate::where('slug', $slug)->firstOrFail();
    }

    /** @param  list<string>  $slugs */
    private function goal(string $title, array $slugs, int $days = 60): BusinessGoal
    {
        return app(BusinessGoals::class)->create($this->team, $this->owner, [
            'title' => $title, 'starter' => null, 'unit' => 'employees', 'start_value' => 0, 'target_value' => 1, 'due_on' => today()->addDays($days)->toDateString(),
            'owner_id' => $this->owner->id, 'templates' => array_map(fn (string $s): int => $this->template($s)->id, $slugs),
        ]);
    }

    /** @return array<string, mixed> */
    private function desk(?User $reader = null): array
    {
        return app(JourneyDesk::class)->for($this->team->refresh(), $reader ?? $this->owner);
    }

    /** @return list<string> */
    private function queue(?User $reader = null): array
    {
        return JourneyDesk::queue($this->desk($reader))->map(fn (array $i): string => $i['template']->slug)->all();
    }

    public function test_every_common_goal_can_be_worked_towards(): void
    {
        $starters = (array) config('goals.starters');
        $this->assertCount(19, $starters);
        foreach ($starters as $key => $s) {
            $this->assertSame($s['processes'], ProcessTemplate::whereIn('slug', $s['processes'])->pluck('slug')->sortBy(fn (string $slug) => array_search($slug, $s['processes'], true))->values()->all(), (string) $key);
            foreach ($s['platforms'] as $platform) {
                $this->assertNotNull(config("ecosystem.platforms.{$platform}.name"), "$key $platform");
            }
            $this->assertSame(isset($s['from']), isset($s['to']), (string) $key);
        }
    }

    public function test_every_process_of_the_journey_has_a_rule_and_a_sentence_for_when_it_is_missing(): void
    {
        $journey = array_keys(require database_path('processes/journey_levels.php'));
        $gaps = require database_path('journey/gaps.php');
        $this->assertEqualsCanonicalizing($journey, array_keys($gaps));
        $this->assertSame(count($gaps), count(array_unique($gaps)));
        foreach ($gaps as $slug => $gap) {
            $this->assertDoesNotMatchRegularExpression('/[.!?]$|illegal|unlawful|breaking the law|\d%/i', $gap, $slug);
            $this->assertLessThanOrEqual(90, mb_strlen($gap), $slug);
        }
        $written = ProcessTemplate::whereIn('slug', array_diff($journey, array_keys(JourneyFit::rules()['rules'])))->pluck('slug');
        // Only the ones written for one industry are left to the general rule: they reach no other kind of business.
        foreach ($written as $slug) {
            $this->assertNotNull(IndustryPacks::industryOf($slug), $slug);
        }
    }

    public function test_a_goal_comes_after_the_musts_and_before_the_rest_whatever_its_level(): void
    {
        $before = $this->queue();
        $goalSlugs = ['writing-a-job-description-and-advert', 'interviewing-and-choosing-a-candidate'];
        $this->assertSame([], array_intersect($goalSlugs, $before));
        $this->goal('Hire my first employee', $goalSlugs);

        $desk = $this->desk();
        $queue = JourneyDesk::queue($desk);
        $musts = $queue->filter(fn (array $i): bool => $i['fit']['label'] === JourneyFit::MUST && $i['goal'] === null)->count();
        $this->assertGreaterThan(0, $musts);
        $slugs = $this->queue();
        $this->assertSame($goalSlugs, array_slice($slugs, $musts, 2));
        $this->assertSame($before, array_values(array_diff($slugs, $goalSlugs)), 'Everything else keeps its place.');

        $lines = app(WorkList::class)->for($this->team, $this->owner)['lines']->where('kind', 'journey')->values();
        $line = $lines->first(fn (array $l): bool => $l['template']->slug === $goalSlugs[0]);
        $this->assertSame('It helps with your goal “Hire my first employee”.', $line['why']);
        $this->assertSame($slugs, $lines->map(fn (array $l): string => $l['template']->slug)->all());
    }

    public function test_a_closed_goal_and_one_that_is_finished_with_move_nothing(): void
    {
        $before = $this->queue();
        $goal = $this->goal('Hire my first employee', ['writing-a-job-description-and-advert']);
        JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => $this->template('writing-a-job-description-and-advert')->id, 'answer' => JourneyAnswer::IN_PLACE, 'answered_by' => $this->owner->id]);
        $this->assertSame($before, $this->queue());

        JourneyAnswer::query()->delete();
        $this->assertNotSame($before, $this->queue());
        app(BusinessGoals::class)->close($goal, $this->owner, false, null);
        $this->assertSame($before, $this->queue());

        $this->goal('Again', ['writing-a-job-description-and-advert']);
        DB::table('platform_features')->where('key', 'journey_goals')->update(['state' => 'development']);
        $this->assertSame($before, $this->queue());
        $this->assertNull($this->desk()['goals']);
    }

    public function test_a_goal_never_brings_in_work_for_another_kind_of_business_or_not_published(): void
    {
        $before = $this->queue();
        $this->template('writing-a-job-description-and-advert')->update(['status' => ProcessTemplate::IN_REVIEW]);
        $this->goal('Mixed', ['costing-recipes-and-pricing-the-menu', 'writing-a-job-description-and-advert']);
        $this->assertSame($before, $this->queue());
    }

    public function test_a_common_goal_is_worked_through_in_the_order_the_work_is_done(): void
    {
        $steps = (array) config('goals.starters.get-the-first-customer.processes');
        $goal = $this->goal('Get my first customer', array_reverse($steps));
        $goal->update(['starter' => 'get-the-first-customer']);
        $this->assertSame($steps, $this->desk()['toward']->map(fn (array $i): string => $i['template']->slug)->all());
    }

    public function test_the_goal_due_first_leads(): void
    {
        $this->goal('Later', ['writing-a-job-description-and-advert'], 90);
        $this->goal('Sooner', ['opening-a-second-location'], 20);
        $slugs = $this->queue();
        $this->assertLessThan(array_search('writing-a-job-description-and-advert', $slugs, true), array_search('opening-a-second-location', $slugs, true));
    }

    public function test_a_goal_set_since_brings_back_what_was_set_aside(): void
    {
        $slug = $this->queue()[count($this->queue()) - 1];
        $list = app(WorkList::class);
        $line = $list->for($this->team, $this->owner)['lines']->first(fn (array $l): bool => ($l['template'] ?? null)?->slug === $slug);
        $this->assertNotNull($line);
        $this->actingAs($this->owner)->post(route('business.work.choose', $this->team), ['item' => $line['key'], 'choice' => WorkChoice::LATER, 'until' => today()->addMonths(2)->toDateString()])->assertSessionHasNoErrors();
        $this->assertNull($list->for($this->team->refresh(), $this->owner)['lines']->firstWhere('key', $line['key']));
        $this->goal('Bring it back', [$slug]);
        $found = $list->for($this->team->refresh(), $this->owner)['lines']->firstWhere('key', $line['key']);
        $this->assertNotNull($found);
        $this->assertStringContainsString('you have a goal it helps with', $found['back']);
    }

    public function test_nothing_is_said_to_be_missing_that_the_business_was_never_asked(): void
    {
        $this->team->profile()->firstOrFail()->forceFill(['registration_number' => '2026/000001/07', 'stage' => 'starting'])->save();
        $gaps = require database_path('journey/gaps.php');
        $this->actingAs($this->owner);
        foreach (['/home', route('business.journey.progress', $this->team)] as $page) {
            $html = html_entity_decode((string) $this->get($page)->assertOk()->getContent(), ENT_QUOTES);
            foreach ($gaps as $gap) {
                $this->assertStringNotContainsString($gap, $html, $page);
            }
        }
    }

    public function test_the_pages_say_what_is_missing_and_what_the_business_works_towards(): void
    {
        $this->actingAs($this->owner);
        $template = $this->template('writing-a-job-description-and-advert');
        $this->get(route('business.processes.template', [$this->team, $template]))->assertOk()
            ->assertSee('Goals this helps with')->assertSee(route('business.goals.create', [$this->team, 'starter' => 'hire-the-first-employee']), false);
        $this->get(route('business.goals.create', [$this->team, 'starter' => 'hire-the-first-employee']))->assertOk()
            ->assertSee('value="0"', false)->assertSee('move up your list');

        $page = (string) $this->get(route('business.goals.create', [$this->team, 'starter' => 'hire-the-first-employee']))->getContent();
        $this->assertMatchesRegularExpression('/name="templates\[\]" value="'.$template->id.'"\s+checked/', $page, 'What helps with a common goal is linked unless the person unticks it.');

        $goal = $this->goal('Hire my first employee', ['writing-a-job-description-and-advert', 'opening-a-second-location']);
        // Never asked, so nothing is said to be missing.
        $this->get(route('business.goals.show', [$this->team, $goal]))->assertOk()->assertSee('Not adopted yet.')->assertDontSee('There is no written job description');
        foreach (['writing-a-job-description-and-advert', 'setting-the-yearly-budget'] as $slug) {
            JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => $this->template($slug)->id, 'answer' => JourneyAnswer::NOT_YET, 'answered_by' => $this->owner->id]);
        }
        JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => $this->template('opening-a-second-location')->id, 'answer' => JourneyAnswer::INFORMAL, 'answered_by' => $this->owner->id]);
        $this->get(route('business.goals.show', [$this->team, $goal]))->assertOk()
            ->assertSee('There is no written job description to hire from.')->assertSee('You do this, but not in a set way yet.');
        $this->get('/home')->assertOk()->assertSee('Working towards')->assertSee('Hire my first employee');
        $this->get(route('business.journey.progress', $this->team))->assertOk()->assertSee('There is no budget for the year.');

        $member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($member, ['role' => 'member']);
        $this->actingAs($member)->get(route('business.processes.template', [$this->team, $template]))->assertOk()->assertDontSee('Goals this helps with');
    }
}
