<?php

namespace Tests\Feature\Phase5h;

use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\ProcessRecommendations;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Refactoring Phase 5h: pins what App\Services\Journey\ProcessRecommendations returns today (facts, for and holds), every branch of the
 * long for() method with its ordering, caps, questions and wording, so the method can be split without changing behaviour.
 */
class ProcessRecommendationsPinTest extends TestCase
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

    /**
     * Replaces the rules (and optionally limits and questions) with these.
     *
     * @param  list<array<string, mixed>>  $rules
     * @param  array<string, mixed>  $extra
     */
    private function rules(array $rules, array $extra = []): void
    {
        config(['process_recommendations.rules' => $rules]);
        foreach ($extra as $key => $value) {
            config(["process_recommendations.{$key}" => $value]);
        }
    }

    /** @return array{items: list<array<string, mixed>>, questions: list<array<string, mixed>>} */
    private function recommend(?Team $team = null): array
    {
        return app(ProcessRecommendations::class)->for(($team ?? $this->team)->fresh());
    }

    /** @return list<string> */
    private function slugs(array $result): array
    {
        return array_map(fn (array $i) => $i['template']->slug, $result['items']);
    }

    private function entitlement(int $teamId, string $platform, string $status): void
    {
        DB::table('platform_entitlements')->insert(['team_id' => $teamId, 'platform_key' => $platform, 'status' => $status, 'source' => 'free', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function engine(): ProcessRecommendations
    {
        return app(ProcessRecommendations::class);
    }

    public function test_facts_for_a_business_that_said_nothing_are_all_unknown(): void
    {
        $facts = $this->engine()->facts($this->team->fresh());

        // The last eight came with guided onboarding G1 (the journey's own rules read them); the recommendations use the others.
        $this->assertEqualsCanonicalizing(['industry', 'stage', 'offering', 'model', 'size', 'employees', 'challenges', 'objectives', 'holds', 'employs', 'legal', 'registered', 'stock', 'premises', 'jobs', 'equipment', 'food'], array_keys($facts));
        $this->assertSame([], array_filter($facts, fn (mixed $fact, string $key): bool => $key !== 'holds' && $fact !== null, ARRAY_FILTER_USE_BOTH));
        $this->assertSame([], $facts['holds']);
    }

    public function test_facts_read_every_valid_answer_filter_lists_and_count_only_active_or_trial_platforms_of_this_team(): void
    {
        $this->business('retail', [
            'stage' => 'running', 'offering' => 'both', 'business_model' => 'public', 'size_band' => '2-5', 'employee_count' => 7,
            'challenges' => ['finances', 'bogus', 'customers'], 'objectives' => ['bogus', 'manage_money'],
        ]);
        $this->entitlement($this->team->id, 'finance', 'active');
        $this->entitlement($this->team->id, 'hr', 'trial');
        $this->entitlement($this->team->id, 'tasks', 'expired');
        $this->entitlement($this->team->id, 'forms', 'pending');
        $other = Team::factory()->create(['user_id' => $this->owner->id]);
        $this->entitlement($other->id, 'sheet', 'active');

        $facts = $this->engine()->facts($this->team->fresh());

        $this->assertSame('retail', $facts['industry']);
        $this->assertSame('running', $facts['stage']);
        $this->assertSame('both', $facts['offering']);
        $this->assertSame('public', $facts['model']);
        $this->assertSame('2-5', $facts['size']);
        $this->assertSame(7, $facts['employees']);
        $this->assertSame(['finances', 'customers'], $facts['challenges']);
        $this->assertSame(['manage_money'], $facts['objectives']);
        $this->assertEqualsCanonicalizing(['finance', 'hr'], $facts['holds']);
    }

    public function test_facts_turn_unknown_values_and_empty_lists_into_null(): void
    {
        $this->business('not-an-industry', [
            'stage' => 'dreaming', 'offering' => 'magic', 'business_model' => 'aliens', 'size_band' => 'huge',
            'challenges' => ['bogus'], 'objectives' => [],
        ]);

        $facts = $this->engine()->facts($this->team->fresh());

        foreach (['industry', 'stage', 'offering', 'model', 'size', 'employees', 'challenges', 'objectives'] as $key) {
            $this->assertNull($facts[$key], $key);
        }
    }

    public function test_employees_come_from_the_count_or_zero_only_when_the_business_says_it_employs_nobody(): void
    {
        $this->business('retail', ['employee_count' => 0]);
        $this->assertSame(0, $this->engine()->facts($this->team->fresh())['employees'], 'A count of nought stays nought.');

        $this->team->profile()->first()->forceFill(['employee_count' => null])->save();
        $this->assertNull($this->engine()->facts($this->team->fresh())['employees']);

        $setting = JourneySetting::create(['team_id' => $this->team->id, 'employs' => JourneySetting::PLANNING]);
        $this->assertNull($this->engine()->facts($this->team->fresh())['employees'], 'Planning to employ is not a count.');

        $setting->forceFill(['employs' => JourneySetting::NONE])->save();
        $this->assertSame(0, $this->engine()->facts($this->team->fresh())['employees']);

        $this->team->profile()->first()->forceFill(['employee_count' => 5])->save();
        $this->assertSame(5, $this->engine()->facts($this->team->fresh())['employees'], 'A count given wins over employing nobody.');
    }

    public function test_holds_with_no_condition_or_an_unknown_condition_is_false(): void
    {
        $facts = ['industry' => null, 'stage' => 'running', 'holds' => []];

        $this->assertFalse($this->engine()->holds([], $facts));
        $this->assertFalse($this->engine()->holds(['mood' => ['happy']], $facts));
        $this->assertFalse($this->engine()->holds(['industry' => ['retail'], 'mood' => ['happy']], $facts), 'Unknown after a missing fact is still false.');
        $this->assertFalse($this->engine()->holds(['stage' => ['running'], 'mood' => ['happy']], $facts));
    }

    public function test_holds_returns_the_missing_facts_in_rule_order_only_when_every_known_condition_holds(): void
    {
        $facts = ['industry' => null, 'stage' => 'running', 'offering' => null, 'holds' => []];

        $this->assertSame(['offering', 'industry'], $this->engine()->holds(['offering' => ['products'], 'stage' => ['running'], 'industry' => ['retail']], $facts));
        $this->assertFalse($this->engine()->holds(['offering' => ['products'], 'stage' => ['idea']], $facts), 'A failing condition after a missing one is false.');
        $this->assertSame(['offering'], $this->engine()->holds(['offering' => ['products']], []), 'A fact absent from the facts is missing.');
        $this->assertTrue($this->engine()->holds(['stage' => ['running']], $facts));
    }

    public function test_holds_matches_single_values_strictly_and_accepts_a_single_wanted_value(): void
    {
        $facts = ['industry' => 'retail', 'stage' => 'running', 'offering' => 'products', 'model' => 'public', 'size' => '2-5'];

        $this->assertTrue($this->engine()->holds(['industry' => 'retail'], $facts));
        $this->assertTrue($this->engine()->holds(['industry' => ['mining', 'retail'], 'stage' => ['running'], 'offering' => ['products'], 'model' => ['public'], 'size' => ['2-5']], $facts));
        $this->assertFalse($this->engine()->holds(['size' => ['6-20']], $facts));
        $this->assertFalse($this->engine()->holds(['model' => ['businesses']], $facts));
    }

    public function test_holds_employees_needs_at_least_the_wanted_number_and_never_less_than_one(): void
    {
        $this->assertFalse($this->engine()->holds(['employees' => 0], ['employees' => 0]), 'Wanting none still needs one.');
        $this->assertTrue($this->engine()->holds(['employees' => 0], ['employees' => 1]));
        $this->assertFalse($this->engine()->holds(['employees' => 1], ['employees' => 0]));
        $this->assertFalse($this->engine()->holds(['employees' => 5], ['employees' => 4]));
        $this->assertTrue($this->engine()->holds(['employees' => 5], ['employees' => 5]));
        $this->assertSame(['employees'], $this->engine()->holds(['employees' => 1], ['employees' => null]));
    }

    public function test_holds_challenges_and_objectives_need_any_one_and_lacks_needs_none_held(): void
    {
        $facts = ['challenges' => ['finances', 'customers'], 'objectives' => ['manage_money'], 'holds' => ['finance']];

        $this->assertTrue($this->engine()->holds(['challenges' => ['customers', 'marketing']], $facts));
        $this->assertFalse($this->engine()->holds(['challenges' => ['marketing']], $facts));
        $this->assertTrue($this->engine()->holds(['objectives' => ['manage_money']], $facts));
        $this->assertFalse($this->engine()->holds(['objectives' => ['manage_people']], $facts));
        $this->assertFalse($this->engine()->holds(['lacks' => ['finance', 'hr']], $facts));
        $this->assertTrue($this->engine()->holds(['lacks' => ['hr']], $facts));
        $this->assertTrue($this->engine()->holds(['lacks' => ['hr']], []), 'No holds key reads as holding nothing, never as missing.');
        $this->assertSame(['challenges'], $this->engine()->holds(['challenges' => ['finances']], ['challenges' => null]));
    }

    public function test_an_unsaved_team_gets_none(): void
    {
        $this->assertSame(['items' => [], 'questions' => []], $this->engine()->for(new Team(['name' => 'Ghost'])));
    }

    public function test_a_personal_workspace_gets_none(): void
    {
        $this->team->forceFill(['personal_team' => true])->save();
        $this->business('retail', ['stage' => 'running', 'offering' => 'products']);

        $this->assertSame(['items' => [], 'questions' => []], $this->recommend());
    }

    public function test_a_business_with_nothing_left_to_do_gets_none(): void
    {
        $this->business('retail', ['stage' => 'running', 'offering' => 'products']);
        ProcessTemplate::query()->update(['status' => 'draft']);

        $this->assertSame(['items' => [], 'questions' => []], $this->recommend());
    }

    public function test_an_item_has_its_template_level_priority_label_reason_and_link(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $this->rules([['process' => 'monthly-stock-count', 'priority' => 'wait', 'when' => ['stage' => ['running']], 'reason' => '  :company counts stock.  ']]);

        $result = $this->recommend();

        $this->assertSame(['items', 'questions'], array_keys($result));
        $this->assertCount(1, $result['items']);
        $item = $result['items'][0];
        $this->assertSame(['template', 'level', 'priority', 'priority_label', 'reason', 'url'], array_keys($item));
        $this->assertSame('monthly-stock-count', $item['template']->slug);
        $this->assertSame(3, $item['level']);
        $this->assertSame('wait', $item['priority']);
        $this->assertSame('Can wait', $item['priority_label']);
        $this->assertSame('Northwind counts stock.', $item['reason'], 'The reason is filled in and trimmed.');
        $this->assertSame(route('business.processes.template', [$this->team, $item['template']]), $item['url']);
        $this->assertSame([], $result['questions']);
    }

    public function test_rules_for_a_process_not_to_do_or_with_an_unknown_priority_are_skipped(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $count = ProcessTemplate::where('slug', 'monthly-stock-count')->firstOrFail();
        JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => $count->id, 'answer' => JourneyAnswer::IN_PLACE, 'answered_by' => $this->owner->id]);
        $this->rules([
            ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['stage' => ['running']], 'reason' => 'In place.'],
            ['process' => 'no-such-process', 'priority' => 'first', 'when' => ['stage' => ['running']], 'reason' => 'Not a template.'],
            ['process' => 'registering-the-business', 'priority' => 'urgent', 'when' => ['stage' => ['running']], 'reason' => 'Unknown priority.'],
            ['process' => 'registering-the-business', 'when' => ['stage' => ['running']], 'reason' => 'No priority.'],
            ['process' => 'opening-the-business-bank-account', 'priority' => 'later', 'when' => ['offering' => ['products']], 'reason' => 'Asks.'],
        ]);

        $result = $this->recommend();

        $this->assertSame([], $result['items']);
        $this->assertSame(['offering'], array_column($result['questions'], 'fact'), 'Only the rule that was read asks a question.');
    }

    public function test_a_level_hidden_from_the_business_is_never_recommended(): void
    {
        $this->business('retail', ['stage' => 'running']);
        JourneySetting::create(['team_id' => $this->team->id, 'employs' => JourneySetting::NONE]);
        $this->rules([['process' => 'monthly-payroll-and-emp201', 'priority' => 'first', 'when' => ['stage' => ['running']], 'reason' => 'Payroll.']]);

        $this->assertSame([], $this->recommend()['items']);
    }

    public function test_the_first_rule_that_holds_for_a_process_wins_and_a_failing_one_lets_a_later_one_fire(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $this->rules([
            ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['stage' => ['idea']], 'reason' => 'Fails.'],
            ['process' => 'monthly-stock-count', 'priority' => 'wait', 'when' => ['stage' => ['running']], 'reason' => 'Second rule.'],
            ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['stage' => ['running']], 'reason' => 'Third rule.'],
        ]);

        $items = $this->recommend()['items'];

        $this->assertCount(1, $items);
        $this->assertSame('Second rule.', $items[0]['reason']);
        $this->assertSame('wait', $items[0]['priority']);
    }

    public function test_a_rule_with_an_empty_reason_is_skipped_so_the_next_rule_for_the_process_can_take_it(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $this->rules([
            ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['offering' => ['products']], 'reason' => 'Asks first.'],
            ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['stage' => ['running']], 'reason' => '   '],
            ['process' => 'monthly-stock-count', 'priority' => 'wait', 'when' => ['stage' => ['running']], 'reason' => 'Reached now.'],
        ]);

        $result = $this->recommend();
        $this->assertSame(['Reached now.'], array_column($result['items'], 'reason'));
        $this->assertSame([], $result['questions'], 'the process is taken, so its question is not asked');
    }

    public function test_items_are_ordered_by_priority_then_level_then_rule_order(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $when = ['stage' => ['running']];
        $this->rules([
            ['process' => 'monthly-stock-count', 'priority' => 'later', 'when' => $when, 'reason' => 'a'],
            ['process' => 'invoicing-and-following-up', 'priority' => 'first', 'when' => $when, 'reason' => 'b'],
            ['process' => 'writing-and-sending-a-quote', 'priority' => 'first', 'when' => $when, 'reason' => 'c'],
            ['process' => 'registering-the-business', 'priority' => 'first', 'when' => $when, 'reason' => 'd'],
            ['process' => 'researching-competitors', 'priority' => 'wait', 'when' => $when, 'reason' => 'e'],
            ['process' => 'opening-the-business-bank-account', 'priority' => 'later', 'when' => $when, 'reason' => 'f'],
        ]);

        $items = $this->recommend()['items'];

        $this->assertSame(['d', 'b', 'c', 'e', 'f', 'a'], array_column($items, 'reason'));
        $this->assertSame([1, 2, 2, 1, 1, 3], array_column($items, 'level'));
        $this->assertSame(['Do first', 'Do first', 'Do first', 'Can wait', 'Later', 'Later'], array_column($items, 'priority_label'));
    }

    public function test_items_are_capped_at_the_limit_after_ordering(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $when = ['stage' => ['running']];
        $rules = [
            ['process' => 'monthly-stock-count', 'priority' => 'later', 'when' => $when, 'reason' => 'a'],
            ['process' => 'invoicing-and-following-up', 'priority' => 'first', 'when' => $when, 'reason' => 'b'],
            ['process' => 'registering-the-business', 'priority' => 'wait', 'when' => $when, 'reason' => 'c'],
        ];

        $this->rules($rules, ['limit' => 2]);
        $this->assertSame(['b', 'c'], array_column($this->recommend()['items'], 'reason'));

        $this->rules($rules, ['limit' => 3]);
        $this->assertSame(['b', 'c', 'a'], array_column($this->recommend()['items'], 'reason'));

        $this->rules($rules, ['limit' => 0]);
        $this->assertSame([], $this->recommend()['items']);

        $this->rules($rules, ['limit' => -4]);
        $this->assertSame([], $this->recommend()['items'], 'A negative limit shows nothing.');
    }

    public function test_the_default_limits_are_eight_items_and_three_questions(): void
    {
        $this->assertSame(8, config('process_recommendations.limit'));
        $this->assertSame(3, config('process_recommendations.question_limit'));
        $this->assertSame(['first' => 'Do first', 'wait' => 'Can wait', 'later' => 'Later'], config('process_recommendations.priorities'));
    }

    public function test_questions_have_their_shape_and_name_the_processes_they_decide(): void
    {
        $this->business(null, []);
        $this->rules([
            ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['offering' => ['products'], 'stage' => ['running']], 'reason' => 'x'],
        ]);

        $questions = $this->recommend()['questions'];

        $this->assertSame([
            ['fact' => 'offering', 'ask' => 'Does the business sell products, services or both?', 'where' => 'discovery', 'for' => ['Monthly stock count'], 'for_words' => 'monthly stock count'],
            ['fact' => 'stage', 'ask' => 'Where is the business now: an idea, just starting, running, growing or established?', 'where' => 'discovery', 'for' => ['Monthly stock count'], 'for_words' => 'monthly stock count'],
        ], $questions);
    }

    public function test_for_words_name_up_to_three_lowercased_then_say_how_many_more(): void
    {
        $this->business(null, []);
        $ask = fn (string $slug, string $fact) => ['process' => $slug, 'priority' => 'first', 'when' => [$fact => ['x']], 'reason' => 'x'];
        $this->rules([
            $ask('monthly-payroll-and-emp201', 'industry'),
            $ask('monthly-payroll-and-emp201', 'model'), $ask('monthly-stock-count', 'model'),
            $ask('monthly-payroll-and-emp201', 'size'), $ask('monthly-stock-count', 'size'), $ask('registering-the-business', 'size'),
            $ask('monthly-payroll-and-emp201', 'stage'), $ask('monthly-stock-count', 'stage'), $ask('registering-the-business', 'stage'), $ask('researching-competitors', 'stage'),
        ], ['question_limit' => 10]);

        $words = array_column($this->recommend()['questions'], 'for_words', 'fact');

        $this->assertSame([
            'stage' => 'monthly payroll and EMP201, monthly stock count, registering the business and 1 more',
            'size' => 'monthly payroll and EMP201, monthly stock count and registering the business',
            'model' => 'monthly payroll and EMP201 and monthly stock count',
            'industry' => 'monthly payroll and EMP201',
        ], $words);
    }

    public function test_questions_are_ordered_by_how_many_processes_they_decide_ties_in_first_asked_order_and_capped(): void
    {
        $this->business(null, []);
        $ask = fn (string $slug, string $fact) => ['process' => $slug, 'priority' => 'first', 'when' => [$fact => ['x']], 'reason' => 'x'];
        $rules = [
            $ask('monthly-stock-count', 'industry'),
            $ask('registering-the-business', 'model'),
            $ask('monthly-payroll-and-emp201', 'size'), $ask('researching-competitors', 'size'),
            $ask('invoicing-and-following-up', 'offering'),
        ];

        $this->rules($rules);
        $this->assertSame(['size', 'industry', 'model'], array_column($this->recommend()['questions'], 'fact'));

        $this->rules($rules, ['question_limit' => 0]);
        $this->assertSame([], $this->recommend()['questions']);
    }

    public function test_a_question_is_dropped_when_its_processes_are_recommended_or_it_has_no_wording(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $questions = (array) config('process_recommendations.questions');
        unset($questions['model']);
        $this->rules([
            ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['offering' => ['products']], 'reason' => 'Asks.'],
            ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['stage' => ['running']], 'reason' => 'Found.'],
            ['process' => 'registering-the-business', 'priority' => 'first', 'when' => ['model' => ['public']], 'reason' => 'No wording for model.'],
            ['process' => 'researching-competitors', 'priority' => 'first', 'when' => ['size' => ['solo']], 'reason' => 'Asks size.'],
        ], ['questions' => $questions]);

        $result = $this->recommend();

        $this->assertSame(['monthly-stock-count'], $this->slugs($result));
        $this->assertSame(['size'], array_column($result['questions'], 'fact'));
        $this->assertSame(['Researching competitors'], $result['questions'][0]['for']);
    }

    public function test_a_later_question_for_the_same_process_and_fact_is_named_once(): void
    {
        $this->business(null, []);
        $this->rules([
            ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['offering' => ['products']], 'reason' => 'x'],
            ['process' => 'monthly-stock-count', 'priority' => 'wait', 'when' => ['offering' => ['both']], 'reason' => 'y'],
        ]);

        $this->assertSame([['fact' => 'offering', 'for' => ['Monthly stock count']]], array_map(fn ($q) => ['fact' => $q['fact'], 'for' => $q['for']], $this->recommend()['questions']));
    }

    public function test_every_placeholder_is_filled_in_from_the_facts(): void
    {
        $this->business('retail', ['stage' => 'starting', 'offering' => 'both', 'business_model' => 'both', 'size_band' => '21-100', 'employee_count' => 1]);
        $this->rules([['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['stage' => ['starting']],
            'reason' => ':company|:industry|:stage|:offering|:model|:size|:employees|:unknown']]);

        $this->assertSame('Northwind|retail and e-commerce|just starting|products and services|both businesses and the public|21 to 100 people|1 person|:unknown', $this->recommend()['items'][0]['reason']);
    }

    public function test_placeholders_for_facts_not_given_read_empty_and_no_employees_reads_as_nought_people(): void
    {
        $this->business(null, ['stage' => 'idea']);
        $this->rules([['process' => 'testing-a-business-idea', 'priority' => 'first', 'when' => ['stage' => ['idea']],
            'reason' => ':company is in :industry and sells :offering to :model, :size, :employees, :stage.']]);

        $this->assertSame('Northwind is in  and sells  to , , 0 people, still an idea.', $this->recommend()['items'][0]['reason']);
    }

    public function test_every_stage_reads_as_its_words(): void
    {
        $this->rules([['process' => 'testing-a-business-idea', 'priority' => 'first', 'when' => ['stage' => ['idea', 'starting', 'running', 'growing', 'established']], 'reason' => ':stage']]);

        $read = [];
        foreach (['idea', 'starting', 'running', 'growing', 'established'] as $stage) {
            $this->business(null, ['stage' => $stage]);
            $read[$stage] = $this->recommend()['items'][0]['reason'];
        }

        $this->assertSame(['idea' => 'still an idea', 'starting' => 'just starting', 'running' => 'up and running', 'growing' => 'growing', 'established' => 'established'], $read);
    }

    public function test_the_shipped_rules_for_a_full_retail_profile(): void
    {
        $this->business('retail', ['stage' => 'running', 'offering' => 'products', 'business_model' => 'public', 'size_band' => '2-5', 'employee_count' => 3]);

        $result = $this->recommend();

        $this->assertSame([
            ['setting-up-bookkeeping-from-day-one', 'first', 2],
            ['monthly-stock-count', 'first', 3],
            ['taking-and-fulfilling-a-customer-order', 'first', 3],
            ['opening-and-closing-the-business-each-day', 'first', 3],
            ['handling-returns-and-refunds', 'first', 3],
            ['monthly-payroll-and-emp201', 'first', 4],
            ['reordering-stock-before-it-runs-out', 'wait', 3],
            ['receiving-stock-and-checking-deliveries', 'wait', 3],
        ], array_map(fn ($i) => [$i['template']->slug, $i['priority'], $i['level']], $result['items']), 'Capped at eight.');
        $this->assertSame(['challenges'], array_column($result['questions'], 'fact'));
    }

    public function test_the_shipped_rules_for_a_business_that_said_only_its_industry_and_stage(): void
    {
        $this->business('retail', ['stage' => 'running']);

        $result = $this->recommend();

        $this->assertSame([
            ['setting-up-bookkeeping-from-day-one', 'first', 2],
            ['opening-and-closing-the-business-each-day', 'first', 3],
            ['handling-returns-and-refunds', 'first', 3],
            ['handling-petty-cash', 'wait', 3],
        ], array_map(fn ($i) => [$i['template']->slug, $i['priority'], $i['level']], $result['items']));
        $this->assertSame([
            ['offering', 'monthly stock count, taking and fulfilling a customer order, writing and sending a quote and 3 more'],
            ['challenges', 'forecasting cash flow each month, running the yearly compliance calendar, planning and running a marketing campaign and 2 more'],
            ['employees', 'monthly payroll and EMP201, approving and recording leave, drawing the first organisation chart and roles and 1 more'],
        ], array_map(fn ($q) => [$q['fact'], $q['for_words']], $result['questions']));
    }

    public function test_nothing_is_cached_between_calls(): void
    {
        $this->business('retail', ['stage' => 'running']);
        $this->rules([['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['offering' => ['products']], 'reason' => 'Stock.']]);
        $engine = $this->engine();

        $this->assertSame([], $this->slugs($engine->for($this->team->fresh())));

        $this->team->profile()->first()->forceFill(['offering' => 'products'])->save();

        $this->assertSame(['monthly-stock-count'], $this->slugs($engine->for($this->team->fresh())));
    }

    public function test_every_rule_names_only_facts_it_requires_so_no_sentence_has_a_gap(): void
    {
        foreach (config('process_recommendations.rules') as $i => $rule) {
            preg_match_all('/:(industry|stage|offering|model|size)\b/', (string) ($rule['reason'] ?? ''), $named);
            $missing = array_diff(array_unique($named[1]), array_keys($rule['when'] ?? []));
            $this->assertSame([], array_values($missing), "rule {$i} ({$rule['process']}) names a fact it does not require");
        }
    }
}
