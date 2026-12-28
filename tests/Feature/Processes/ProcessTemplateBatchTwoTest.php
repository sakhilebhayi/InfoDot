<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Support\Processes\ProcessShape;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Business journey, Phase B, batch B1: the first ten Start templates, written in the full Phase A shape. They load into the review queue
 * with every section, a stage and a level on every step, and they keep to the house writing rules.
 */
class ProcessTemplateBatchTwoTest extends TestCase
{
    use RefreshDatabase;

    /** The batch file prefix under database/processes. */
    protected const BATCH = 'templates_batch2_';

    /** The lifecycle stage every template in the batch belongs to. */
    protected const STAGE = 'start';

    /** The stages allowed when a batch has more than one, instead of STAGE. */
    protected const STAGES = [];

    /** Whether the batch also has the four sections of a way of finding customers. */
    protected const EXTRA = false;

    /** The ten titles approved in docs/programme/business-journey/CATALOGUE.md, numbers 1 to 10. */
    protected const SLUGS = [
        'testing-a-business-idea',
        'researching-customers-and-the-market',
        'researching-competitors',
        'defining-what-you-sell-and-to-whom',
        'writing-a-one-page-business-plan',
        'working-out-start-up-costs-and-a-first-budget',
        'setting-prices-that-cover-your-costs',
        'choosing-a-legal-structure',
        'agreeing-ownership-and-roles-between-founders',
        'choosing-and-protecting-the-business-name-and-brand',
    ];

    private User $library;

    protected function setUp(): void
    {
        parent::setUp();
        $this->library = User::factory()->create(['email' => (string) config('knowledge.official.email')]);
    }

    protected function load(): int
    {
        $added = 0;
        foreach ((array) glob(database_path('processes/'.static::BATCH.'*.php')) as $path) {
            $added += TemplateDrafts::load((string) $path);
        }

        return $added;
    }

    public function test_the_batch_loads_the_approved_titles_into_the_review_queue_once(): void
    {
        $this->assertSame(count(static::SLUGS), $this->load());
        $this->assertEqualsCanonicalizing(static::SLUGS, ProcessTemplate::pluck('slug')->all());
        $this->assertSame(count(static::SLUGS), ProcessTemplate::where('status', ProcessTemplate::IN_REVIEW)->where('drafted_by_user_id', $this->library->id)->count());
        $this->assertSame(0, ProcessTemplate::where('status', 'published')->count());

        $this->assertSame(0, $this->load());
    }

    public function test_every_template_has_the_full_shape(): void
    {
        $this->load();
        $platforms = array_keys(ProcessShape::platformChoices());

        foreach (ProcessTemplate::all() as $t) {
            $this->assertContains($t->stage, static::STAGES ?: [static::STAGE], $t->slug);
            $this->assertSame(array_search($t->stage, ProcessShape::STAGE_OF_MATURITY, true), $t->maturity, $t->slug);
            $this->assertArrayHasKey($t->function, ProcessTemplate::FUNCTIONS, $t->slug);

            foreach (ProcessShape::SECTIONS as $field => $rule) {
                // The four sections of a way of finding customers are for those only (ProcessTemplateCustomerMethodsTest).
                if (in_array($field, ProcessShape::EXTRA_SECTIONS, true) && ! static::EXTRA) {
                    $this->assertNull($t->{$field}, $t->slug.' '.$field);

                    continue;
                }
                $this->assertNotEmpty(trim((string) $t->{$field}), $t->slug.' has no '.$field);
                $this->assertLessThanOrEqual($rule['max'], mb_strlen((string) $t->{$field}), $t->slug.' '.$field.' is too long');
            }
            foreach (['summary', 'dot_tools'] as $field) {
                $this->assertNotEmpty(trim((string) $t->{$field}), $t->slug.' has no '.$field);
            }
            $this->assertLessThanOrEqual(400, mb_strlen($t->summary), $t->slug);
            $this->assertLessThanOrEqual(500, mb_strlen((string) $t->dot_tools), $t->slug);

            $this->assertNotEmpty($t->platforms, $t->slug);
            $this->assertEmpty(array_diff($t->platforms, $platforms), $t->slug.' names an unknown platform');
            $this->assertGreaterThanOrEqual(2, count($t->indicators), $t->slug);
            $this->assertLessThanOrEqual(ProcessShape::MAX_INDICATORS, count($t->indicators), $t->slug);

            $this->assertNotEmpty(collect($t->sourceLinks())->whereNotNull('url'), $t->slug.' has no source address');
            $this->assertContains($t->review_months, [3, 6, 12, 24], $t->slug);
        }
    }

    public function test_every_step_has_a_level_and_the_essential_steps_stand_alone(): void
    {
        $this->load();

        foreach (ProcessTemplate::all() as $t) {
            $this->assertGreaterThanOrEqual(6, count($t->steps), $t->slug);
            $this->assertLessThanOrEqual(10, count($t->steps), $t->slug);
            $levels = array_column($t->steps, 'level');
            $this->assertCount(count($t->steps), $levels, $t->slug.' has a step without a level');
            $this->assertEmpty(array_diff($levels, ProcessShape::levelKeys()), $t->slug);
            $this->assertGreaterThanOrEqual(count($levels) / 2, count(array_keys($levels, 'essential')), $t->slug.' is mostly above Essential');
            $this->assertContains('structured', $levels, $t->slug);

            foreach ($t->steps as $s) {
                $this->assertLessThanOrEqual(160, mb_strlen($s['title']), $t->slug);
                $this->assertLessThanOrEqual(2000, mb_strlen((string) $s['instructions']), $t->slug);
                $this->assertLessThanOrEqual(500, mb_strlen((string) $s['needs']), $t->slug);
                $this->assertContains($s['role'], [null, 'owner', 'admin', 'manager', 'member'], $t->slug);
                $this->assertTrue($s['due_days'] === null || ($s['due_days'] >= 0 && $s['due_days'] <= 365), $t->slug);
            }

            $this->assertGreaterThanOrEqual(4, count($t->stepsForLevel('essential')), $t->slug.' has too few Essential steps');
        }
    }

    public function test_each_template_opens_for_review_and_once_published_for_a_business_at_every_level(): void
    {
        $this->load();
        $moderator = User::factory()->create();
        $moderator->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);

        foreach (ProcessTemplate::all() as $i => $t) {
            if ($i > 0 && $i % 25 === 0) {
                // Publishing one at a time is limited to 30 a minute; the creative library has more than that.
                $this->travel(61)->seconds();
            }
            $this->actingAs($moderator)->get(route('process-templates.review.edit', $t))->assertOk()->assertSee('Common mistakes');
            $this->actingAs($moderator)->post(route('process-templates.review.publish', $t))->assertRedirect(route('process-templates.review'));

            foreach (ProcessShape::levelKeys() as $level) {
                $this->actingAs($owner)->get(route('business.processes.template', [$team, $t->fresh(), 'level' => $level]))
                    ->assertOk()->assertSee($t->title)->assertSee($t->fresh()->stepsForLevel($level)[0]['title']);
            }
        }
    }

    public function test_the_writing_keeps_to_the_house_rules(): void
    {
        $this->load();
        $names = collect(ProcessShape::platformChoices())->values()->all();

        foreach (ProcessTemplate::all() as $t) {
            $words = json_encode($t->only([
                'title', 'summary', 'purpose', 'trigger', 'involved', 'resources', 'documents', 'dot_tools', 'expected_outcome', 'measures', 'steps',
                'prerequisites', 'required_information', 'approvers', 'duration', 'common_mistakes', 'completion_criteria', 'indicators', ...ProcessShape::EXTRA_SECTIONS,
            ]), JSON_UNESCAPED_UNICODE);
            $this->assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]/u', $words, $t->slug.' has a dash');
            $this->assertDoesNotMatchRegularExpression('/\b(crucial|seamless|robust|leverage|streamline|empower|journey|unlock|delve)\b/i', $words, $t->slug);
            $this->assertDoesNotMatchRegularExpression('/\bautomatic(ally)?\b/i', (string) $t->dot_tools, $t->slug);

            preg_match_all('/Dot\.[A-Z][A-Za-z]+/', (string) $t->dot_tools, $named);
            $this->assertEmpty(array_diff($named[0], $names), $t->slug.' names a platform that is not in the registry');
        }
    }
}
