<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\JourneyAnswer;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneySetup;
use App\Services\Processes\ProcessService;
use App\Support\IndustryPacks;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Guided onboarding G0: a process written for one kind of business (config/industry_packs.php) is only in the journey of businesses of that kind. */
class JourneyIndustryTest extends TestCase
{
    use RefreshDatabase;

    private const FOOD = 'doing-the-daily-food-safety-checks';

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();

        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function isA(?string $industry): void
    {
        $this->team->forceFill(['industry' => $industry])->save();
        $this->team->refresh();
    }

    /** @return list<string> every process in this business's journey */
    private function journey(): array
    {
        return collect(app(JourneyDesk::class)->levelItems($this->team))->flatMap(fn (array $l) => $l['items']->map(fn (array $i) => $i['template']->slug))->values()->all();
    }

    /** @return list<string> every process written for one kind of business, or for one named kind */
    private function packs(?string $industry = null): array
    {
        return collect(IndustryPacks::all())->when($industry !== null, fn ($p) => $p->only([$industry]))->flatMap(fn (array $p) => array_keys($p['processes']))->all();
    }

    public function test_each_kind_of_business_gets_its_own_processes_and_nobody_elses(): void
    {
        foreach (array_keys(IndustryPacks::all()) as $industry) {
            $this->isA($industry);
            $this->assertEqualsCanonicalizing($this->packs($industry), array_values(array_intersect($this->journey(), $this->packs())), $industry);
        }
    }

    public function test_a_consultant_or_a_business_with_no_industry_is_never_told_to_check_food_safety(): void
    {
        foreach (['professional', 'general', null] as $industry) {
            $this->isA($industry);
            $journey = $this->journey();
            $this->assertSame([], array_values(array_intersect($journey, $this->packs())), (string) $industry);
            $this->assertContains('monthly-bookkeeping-close', $journey);
        }
    }

    public function test_the_level_does_not_wait_for_a_process_meant_for_another_kind_of_business(): void
    {
        $this->isA('professional');
        $setup = app(JourneySetup::class);
        foreach ([1, 2, 3] as $level) {
            foreach ($setup->templates($this->team, $level) as $template) {
                JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => $template->id, 'answer' => JourneyAnswer::IN_PLACE, 'answered_by' => $this->owner->id]);
            }
        }
        $this->assertSame(4, $setup->suggestedLevel($this->team));

        $this->isA('hospitality');
        $this->assertSame(3, $setup->suggestedLevel($this->team));
    }

    public function test_a_process_the_business_already_made_its_own_stays_after_it_changes_what_it_does(): void
    {
        $this->isA('hospitality');
        $food = ProcessTemplate::where('slug', self::FOOD)->firstOrFail();
        $process = app(ProcessService::class)->createFromTemplate($this->team, $this->owner, $food, null);

        $this->isA('professional');
        $this->assertSame([self::FOOD], array_values(array_intersect($this->journey(), $this->packs())));

        $process->forceFill(['status' => BusinessProcess::RETIRED])->save();
        $this->assertNotContains(self::FOOD, $this->journey());
    }

    public function test_what_comes_next_never_offers_another_kind_of_businesss_process(): void
    {
        $both = ProcessTemplate::whereIn('slug', [self::FOOD, 'monthly-bookkeeping-close'])->get();

        $this->isA('professional');
        $this->assertSame(['monthly-bookkeeping-close'], app(JourneyDesk::class)->stillToDo($this->team, $both)->pluck('slug')->all());
        $this->isA('hospitality');
        $this->assertCount(2, app(JourneyDesk::class)->stillToDo($this->team, $both));
    }

    public function test_the_set_up_page_asks_only_about_processes_for_this_kind_of_business(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
        $title = (string) ProcessTemplate::where('slug', self::FOOD)->value('title');

        $this->isA('professional');
        $this->actingAs($this->owner)->get(route('business.journey.setup', [$this->team, 'level' => 3]))->assertOk()->assertDontSee($title);
        $this->isA('hospitality');
        $this->actingAs($this->owner)->get(route('business.journey.setup', [$this->team, 'level' => 3]))->assertOk()->assertSee($title);
    }
}
