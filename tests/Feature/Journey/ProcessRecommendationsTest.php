<?php

namespace Tests\Feature\Journey;

use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\ProcessRecommendations;
use App\Services\Journey\RecommendationsFeature;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Business journey, Phase D (part 1): library processes recommended to a business from what it said about itself, each with the reason
 * and ranked do first, can wait or later. Missing facts lead to a question, never a guess; processes the business already has or set
 * aside are never recommended; the page shows them only behind the recommendations switch and the journey desk switch.
 */
class ProcessRecommendationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Northwind']);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();

        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    /** @param  array<string, mixed>  $profile */
    private function business(?string $industry, array $profile): void
    {
        $this->team->forceFill(['industry' => $industry])->save();
        $this->team->profileOrNew()->forceFill($profile)->save();
    }

    /** @return array<string, array<string, mixed>> the recommendations by slug */
    private function recommended(): array
    {
        return collect(app(ProcessRecommendations::class)->for($this->team->fresh())['items'])->keyBy(fn ($i) => $i['template']->slug)->all();
    }

    private function open(bool $recommendations = true): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_recommendations')->update(['state' => $recommendations ? 'available' : 'development']);
        app()->forgetInstance(JourneyDeskFeature::class);
        app()->forgetInstance(RecommendationsFeature::class);
    }

    public function test_every_rule_names_a_library_process_a_known_priority_and_known_conditions(): void
    {
        $levels = require database_path('processes/journey_levels.php');
        $priorities = array_keys((array) config('process_recommendations.priorities'));
        $conditions = ['industry', 'stage', 'offering', 'model', 'size', 'employees', 'employs', 'challenges', 'objectives', 'lacks'];

        foreach ((array) config('process_recommendations.rules') as $rule) {
            $this->assertArrayHasKey($rule['process'], $levels, $rule['process'].' is not a library process.');
            $this->assertContains($rule['priority'], $priorities);
            $this->assertNotSame([], $rule['when']);
            $this->assertSame([], array_diff(array_keys($rule['when']), $conditions), $rule['process'].' tests something the rules cannot read.');
            $this->assertNotSame('', trim($rule['reason']));
        }
    }

    public function test_a_retailer_selling_products_is_told_to_count_stock_first_and_why(): void
    {
        $this->business('retail', ['stage' => 'running', 'offering' => 'products', 'business_model' => 'public', 'size_band' => '2-5', 'employee_count' => 3]);

        $r = $this->recommended();

        $this->assertSame('first', $r['monthly-stock-count']['priority']);
        $this->assertSame('You sell products and have no stock count yet. A monthly count shows what is really on the shelf and what has gone missing.', $r['monthly-stock-count']['reason']);
        $this->assertSame('Northwind is in retail and e-commerce. Opening and closing the same way every day protects the cash, the stock and the premises.', $r['opening-and-closing-the-business-each-day']['reason']);
        $this->assertSame('Northwind employs 3 people. Pay and the monthly EMP201 return to SARS are due every month.', $r['monthly-payroll-and-emp201']['reason']);
        $this->assertArrayNotHasKey('writing-and-sending-a-quote', $r, 'A product retailer is not told to write service quotes.');
        $this->assertArrayNotHasKey('workplace-health-and-safety-basics', $r);
    }

    public function test_a_professional_services_firm_gets_terms_contracts_and_invoicing_not_stock(): void
    {
        $this->business('professional', ['stage' => 'running', 'offering' => 'services', 'business_model' => 'businesses', 'size_band' => '2-5', 'employee_count' => 2]);

        $r = $this->recommended();

        foreach (['writing-customer-terms-and-conditions', 'running-a-customer-contract-and-its-renewal', 'invoicing-and-following-up', 'writing-and-sending-a-quote'] as $slug) {
            $this->assertArrayHasKey($slug, $r);
        }
        $this->assertArrayNotHasKey('monthly-stock-count', $r);
        $this->assertArrayNotHasKey('opening-and-closing-the-business-each-day', $r);
        $this->assertSame('wait', $r['writing-a-privacy-notice-and-meeting-popia-basics']['priority']);
    }

    public function test_a_mining_services_company_with_staff_is_told_about_safety_first(): void
    {
        $this->business('mining', ['stage' => 'growing', 'offering' => 'services', 'business_model' => 'businesses', 'size_band' => '6-20', 'employee_count' => 14]);

        $r = $this->recommended();
        $first = array_keys(array_filter($r, fn ($i) => $i['priority'] === 'first'));

        $this->assertContains('workplace-health-and-safety-basics', $first);
        $this->assertContains('reporting-an-injury-at-work', $first);
        $this->assertContains('maintaining-equipment-and-vehicles', $first);
        $this->assertStringStartsWith('Northwind is in mining and quarrying, where work can be dangerous.', $r['workplace-health-and-safety-basics']['reason']);
        $this->assertArrayNotHasKey('monthly-stock-count', $r);
        // Recommendations come do first, then can wait, then later.
        $order = array_map(fn ($i) => $i['priority'], array_values($r));
        $this->assertSame($order, collect($order)->sortBy(fn ($p) => array_search($p, ['first', 'wait', 'later'], true))->values()->all());
    }

    /** @return array<string, array{0: ?string, 1: array<string, mixed>}> */
    public static function businesses(): array
    {
        return [
            'a retail idea' => ['retail', ['stage' => 'idea', 'offering' => 'products', 'size_band' => 'solo', 'employee_count' => 0]],
            'a small shop' => ['retail', ['stage' => 'running', 'offering' => 'both', 'business_model' => 'public', 'size_band' => '2-5', 'employee_count' => 4]],
            'a growing practice' => ['professional', ['stage' => 'growing', 'offering' => 'services', 'business_model' => 'businesses', 'size_band' => '21-100', 'employee_count' => 40]],
            'a solo consultant' => ['professional', ['stage' => 'starting', 'offering' => 'services', 'business_model' => 'businesses', 'size_band' => 'solo', 'employee_count' => 0]],
            'a mining contractor' => ['mining', ['stage' => 'established', 'offering' => 'services', 'business_model' => 'businesses', 'size_band' => '100+', 'employee_count' => 180]],
            'a business that said little' => [null, []],
        ];
    }

    /** @param  array<string, mixed>  $profile */
    #[DataProvider('businesses')]
    public function test_every_recommendation_has_its_reason_with_nothing_left_to_fill_in(?string $industry, array $profile): void
    {
        $this->business($industry, $profile);

        $result = app(ProcessRecommendations::class)->for($this->team->fresh());

        $this->assertLessThanOrEqual((int) config('process_recommendations.limit'), count($result['items']));
        foreach ($result['items'] as $item) {
            $this->assertNotSame('', $item['reason']);
            $this->assertDoesNotMatchRegularExpression('/:[a-z]+/', $item['reason'], 'A placeholder was left in: '.$item['reason']);
            $this->assertStringNotContainsString('  ', $item['reason']);
        }
    }

    public function test_a_missing_fact_is_asked_for_and_never_guessed(): void
    {
        // An industry and a stage, but not what it sells or how many it employs.
        $this->business('retail', ['stage' => 'running']);

        $result = app(ProcessRecommendations::class)->for($this->team->fresh());
        $slugs = array_map(fn ($i) => $i['template']->slug, $result['items']);
        $asked = collect($result['questions'])->keyBy('fact');

        $this->assertNotContains('monthly-stock-count', $slugs, 'Nobody said it sells products.');
        $this->assertNotContains('monthly-payroll-and-emp201', $slugs, 'Nobody said it employs anyone.');
        $this->assertTrue($asked->has('offering'));
        $this->assertSame('Does the business sell products, services or both?', $asked['offering']['ask']);
        $this->assertContains('Monthly stock count', $asked['offering']['for']);
        $this->assertTrue($asked->has('employees'));
        $this->assertLessThanOrEqual((int) config('process_recommendations.question_limit'), count($result['questions']));

        // Answered: the question goes and the recommendation comes.
        $this->team->profile()->first()->forceFill(['offering' => 'products'])->save();
        $again = app(ProcessRecommendations::class)->for($this->team->fresh());
        $this->assertContains('monthly-stock-count', array_map(fn ($i) => $i['template']->slug, $again['items']));
        $this->assertNotContains('offering', array_column($again['questions'], 'fact'));
    }

    public function test_a_business_that_employs_nobody_is_not_asked_about_employees(): void
    {
        $this->business('retail', ['stage' => 'running', 'offering' => 'products']);
        JourneySetting::create(['team_id' => $this->team->id, 'employs' => JourneySetting::NONE]);

        $result = app(ProcessRecommendations::class)->for($this->team->fresh());

        $this->assertNotContains('employees', array_column($result['questions'], 'fact'));
        $this->assertNotContains('monthly-payroll-and-emp201', array_map(fn ($i) => $i['template']->slug, $result['items']));
    }

    public function test_a_process_already_in_place_or_set_aside_is_never_recommended(): void
    {
        $this->business('retail', ['stage' => 'running', 'offering' => 'products', 'employee_count' => 3]);
        $count = ProcessTemplate::where('slug', 'monthly-stock-count')->firstOrFail();
        $doors = ProcessTemplate::where('slug', 'opening-and-closing-the-business-each-day')->firstOrFail();
        JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => $count->id, 'answer' => JourneyAnswer::IN_PLACE, 'answered_by' => $this->owner->id]);
        JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => $doors->id, 'answer' => JourneyAnswer::NOT_FOR_US, 'answered_by' => $this->owner->id]);

        $r = $this->recommended();

        $this->assertArrayNotHasKey('monthly-stock-count', $r);
        $this->assertArrayNotHasKey('opening-and-closing-the-business-each-day', $r);
        $this->assertArrayHasKey('monthly-payroll-and-emp201', $r);
    }

    public function test_a_rule_with_no_condition_or_an_unknown_one_never_fires(): void
    {
        $engine = app(ProcessRecommendations::class);
        $facts = $engine->facts($this->team);

        $this->assertFalse($engine->holds([], $facts));
        $this->assertFalse($engine->holds(['mood' => ['happy']], $facts));
        $this->assertTrue($engine->holds(['lacks' => ['finance']], $facts));
        $this->assertSame(['offering'], $engine->holds(['offering' => ['products']], $facts));
    }

    public function test_a_personal_workspace_gets_none(): void
    {
        $this->team->forceFill(['personal_team' => true])->save();
        $this->business('retail', ['stage' => 'running', 'offering' => 'products']);

        $this->assertSame(['items' => [], 'questions' => []], app(ProcessRecommendations::class)->for($this->team->fresh()));
    }

    public function test_the_progress_page_shows_them_only_behind_the_switch(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $page = route('business.journey.progress', $this->team);

        $this->open(recommendations: false);
        $this->actingAs($this->owner)->get($page)->assertOk()->assertDontSee('data-recommended', false)->assertDontSee('To recommend more, tell us');

        $this->open();
        $this->actingAs($this->owner)->get($page)->assertOk()
            ->assertSee('Do first')
            ->assertSee('Northwind is in retail and e-commerce. Opening and closing the same way every day protects the cash, the stock and the premises.')
            ->assertSee('To recommend more, tell us')
            ->assertSee(route('journey.discovery').'#ask-offering', false);
    }

    public function test_a_member_sees_the_question_but_is_told_who_can_answer_it(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($member, ['role' => 'member']);
        $this->open();

        $this->actingAs($member)->get(route('business.journey.progress', $this->team))->assertOk()
            ->assertSee('Does the business sell products, services or both?')
            ->assertSee('The owner or an administrator can answer it.')
            ->assertDontSee(route('journey.discovery').'#ask-offering', false);
    }

    public function test_discovery_asks_for_the_new_facts_and_keeps_what_is_typed(): void
    {
        $this->business('retail', ['size_band' => '2-5']);

        $this->actingAs($this->owner)->get(route('journey.discovery'))->assertOk()
            ->assertSee('id="ask-employees"', false)->assertSee('id="ask-model"', false)->assertSee('id="ask-size"', false)->assertSee('id="ask-offering"', false);

        $this->actingAs($this->owner)->post(route('journey.discovery.update'), ['employee_count' => '-1'])->assertSessionHasErrors('employee_count');
        $this->actingAs($this->owner)->post(route('journey.discovery.update'), ['business_model' => 'aliens'])->assertSessionHasErrors('business_model');

        $this->actingAs($this->owner)->post(route('journey.discovery.update'), ['offering' => 'products', 'business_model' => 'public', 'employee_count' => '7'])->assertRedirect();
        $profile = $this->team->profile()->first();
        $this->assertSame(7, $profile->employee_count);
        $this->assertSame('public', $profile->business_model);
        $this->assertSame('2-5', $profile->size_band, 'The size chosen during onboarding is kept when the question is left alone, never worked out from the count.');

        $this->actingAs($this->owner)->post(route('journey.discovery.update'), ['offering' => 'products', 'employee_count' => ''])->assertRedirect();
        $this->assertNull($this->team->profile()->first()->employee_count, 'Left empty means not said, not zero.');
    }
}
