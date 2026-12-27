<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessKind;
use App\Models\BusinessProcess;
use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneyFacts;
use App\Services\Journey\JourneyFit;
use App\Services\Journey\JourneyMailer;
use App\Services\Journey\JourneySetup;
use App\Services\Processes\ProcessService;
use App\Services\Workspace\Progress;
use App\Support\BusinessKinds;
use App\Support\Industry;
use App\Support\Processes\SkillCatalogue;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\OfficialSources;
use Tests\TestCase;

/** Guided onboarding G1: the journey follows the kind of business, starts where the business is, and never says the law applies on a guess. */
class JourneyFitTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = $this->business($this->owner);

        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path('processes/industry_*.php'))] as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        $this->switch('journey_desk', 'available');
        $this->switch('journey_fit', 'available');
    }

    private function switch(string $key, string $state): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', $key)->update(['state' => $state]);
    }

    private function business(User $owner): Team
    {
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'industry' => null]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return $team;
    }

    /** @param  array<string, mixed>  $profile */
    private function is(?string $kind, array $profile = [], ?string $employs = null): void
    {
        BusinessKind::where('team_id', $this->team->id)->delete();
        if ($kind !== null) {
            BusinessKind::create(['team_id' => $this->team->id, 'kind' => $kind, 'main' => true]);
        }
        TeamProfile::where('team_id', $this->team->id)->delete();
        TeamProfile::forceCreate(['team_id' => $this->team->id, ...$profile]);
        JourneySetting::updateOrCreate(['team_id' => $this->team->id], ['employs' => $employs, 'chosen_level' => null]);
        $this->team->refresh();
    }

    private function template(string $slug): ProcessTemplate
    {
        return ProcessTemplate::where('slug', $slug)->firstOrFail();
    }

    private function label(string $slug): string
    {
        $template = $this->template($slug);

        return app(JourneyFit::class)->labels($this->team, collect([$template]))[$template->id]['label'];
    }

    private function level(): int
    {
        return app(JourneySetup::class)->suggestedLevel($this->team);
    }

    /** @return array<string, array<string, mixed>> every process in the journey, by slug */
    private function items(): array
    {
        return collect(app(JourneyDesk::class)->levelItems($this->team))->flatMap(fn (array $l) => $l['items'])->keyBy(fn (array $i) => $i['template']->slug)->all();
    }

    private function answer(string $slug, string $answer): void
    {
        JourneyAnswer::updateOrCreate(['team_id' => $this->team->id, 'process_template_id' => $this->template($slug)->id], ['answer' => $answer, 'answered_by' => $this->owner->id]);
    }

    public function test_the_rules_are_sound(): void
    {
        ['rules' => $rules, 'default' => $default] = JourneyFit::rules();
        $slugs = ProcessTemplate::pluck('slug')->all();
        $facts = app(JourneyFacts::class)->for($this->team);
        $options = [
            'stage' => array_keys((array) config('onboarding.stages')), 'legal' => array_keys(TeamProfile::BUSINESS_TYPES), 'size' => array_keys((array) config('onboarding.size_bands')),
            'model' => array_keys((array) config('journey.business_models')), 'offering' => array_keys(JourneyFacts::OFFERING_WORDS), 'employs' => array_keys(JourneySetting::EMPLOYS), 'industry' => array_keys(Industry::options()),
        ];
        $this->assertNotSame('', $default);

        foreach ($rules as $slug => $list) {
            $this->assertContains($slug, $slugs);
            foreach ($list as $n => $rule) {
                $where = "$slug rule $n";
                $this->assertSame([], array_diff(array_keys($rule), ['label', 'when', 'reason', 'source', 'before']), $where);
                $this->assertArrayHasKey($rule['label'], JourneyFit::LABELS, $where);
                $this->assertDoesNotMatchRegularExpression('/[–—@]|\bfree\b|\bteams?\b/iu', $rule['reason'], $where);
                $this->assertStringEndsWith('.', $rule['reason'], $where);
                foreach ($rule['when'] as $condition => $wanted) {
                    $this->assertTrue($condition === 'employees_below' || array_key_exists($condition, $facts), "$where: $condition is not a fact");
                    if (isset($options[$condition])) {
                        $this->assertSame([], array_diff((array) $wanted, $options[$condition]), "$where: $condition");
                    }
                }
                if ($rule['label'] === JourneyFit::MUST) {
                    $this->assertNotSame([], $rule['when'], "$where says must to everybody");
                    $this->assertTrue(isset($rule['source']) xor isset($rule['before']), "$where needs a source or what depends on it");
                    isset($rule['source']) ? $this->assertTrue(OfficialSources::has($rule['source']), "$where: not an official source") : $this->assertContains($rule['before'], $slugs, $where);
                } else {
                    $this->assertFalse(isset($rule['source']) || isset($rule['before']), $where);
                }
            }
        }
    }

    public function test_the_kinds_are_sound(): void
    {
        $slugs = ProcessTemplate::pluck('slug')->all();
        // A trade added to the skills catalogue has to be a kind of business too, or its people cannot choose it.
        $this->assertSame([], array_values(array_diff(array_keys(SkillCatalogue::all()), array_keys(BusinessKinds::all()))));
        foreach (BusinessKinds::all() as $key => $kind) {
            $this->assertSame([], array_diff($kind['traits'], BusinessKinds::TRAITS), $key);
            $this->assertDoesNotMatchRegularExpression('/[–—@]|\bfree\b|\bteams?\b/iu', $kind['name'], $key);
            foreach (array_filter([$kind['start'], $kind['run']]) as $slug) {
                $this->assertContains($slug, $slugs, $key);
            }
            if ($kind['industry'] !== null) {
                $this->assertTrue(Industry::valid($kind['industry']), $key);
            }
        }
    }

    public function test_people_find_their_kind_in_their_own_words(): void
    {
        foreach (['spaza shop' => 'spaza', 'hair salon' => 'salon', 'bakery' => 'bak', 'I install cameras' => 'cctv', 'consultant' => 'consult', 'I sell clothes' => 'cloth', 'restaurant' => 'restaurant', 'plumber' => 'plumb', 'builder' => 'build', 'painter' => 'paint', 'I tile floors' => 'til', 'welder' => 'weld', 'paving' => 'paving', 'shop' => 'shop'] as $typed => $expected) {
            $found = BusinessKinds::search($typed);
            $this->assertNotSame([], $found, $typed);
            $first = array_key_first($found);
            $this->assertMatchesRegularExpression("/$expected/i", $first.' '.$found[$first]['name'].' '.implode(' ', $found[$first]['words']), "$typed gave $first");
        }
        $this->assertSame([], BusinessKinds::search('the and of'));
        $this->assertSame([], BusinessKinds::search('zzzqqq'));
    }

    public function test_nothing_said_means_nothing_is_a_duty_and_nothing_is_left_out(): void
    {
        $this->is(null);
        $labels = array_unique(array_column(array_column($this->items(), 'fit'), 'label'));
        $this->assertNotContains(JourneyFit::MUST, $labels);
        $this->assertNotContains(JourneyFit::LEFT_OUT, $labels);
        $this->assertSame(1, $this->level());
    }

    public function test_a_consultant_working_alone_is_not_told_to_count_stock_or_find_premises(): void
    {
        $this->is('consulting', ['stage' => 'running', 'business_type' => 'sole_proprietor'], JourneySetting::NONE);
        foreach (['monthly-stock-count', 'finding-and-leasing-premises', 'opening-and-closing-the-business-each-day', 'filing-the-company-annual-return', 'writing-the-first-company-policies'] as $slug) {
            $this->assertSame(JourneyFit::LEFT_OUT, $this->label($slug), $slug);
        }
        $this->assertSame(JourneyFit::MUST, $this->label('setting-up-bookkeeping-from-day-one'));
        $this->assertArrayNotHasKey(4, app(JourneySetup::class)->levels($this->team));
        $this->assertSame(3, $this->level());
    }

    public function test_a_restaurant_with_staff_gets_its_duties(): void
    {
        $this->is('restaurant', ['stage' => 'running', 'business_type' => 'company', 'employee_count' => 8]);
        foreach (['getting-a-trading-licence-and-zoning-approval', 'doing-the-daily-food-safety-checks', 'training-food-handlers-and-keeping-the-records', 'filing-the-company-annual-return', 'monthly-payroll-and-emp201', 'keeping-working-time-and-overtime-records'] as $slug) {
            $this->assertSame(JourneyFit::MUST, $this->label($slug), $slug);
        }
        $this->assertArrayHasKey('doing-the-daily-food-safety-checks', $this->items());
        $this->assertSame(JourneyFit::LEFT_OUT, $this->label('preparing-the-employment-equity-plan-and-report'));
    }

    public function test_the_second_reading_of_the_rules_holds(): void
    {
        // Somebody selling food alone needs the training too, and still keeps food to sell when they call it a service.
        $this->is('food-truck', ['stage' => 'running', 'business_type' => 'informal', 'offering' => 'services'], JourneySetting::NONE);
        $this->assertSame(JourneyFit::MUST, $this->label('training-food-handlers-and-keeping-the-records'));
        $this->assertSame(JourneyFit::MUST, $this->label('paying-provisional-tax'));
        $this->assertSame(JourneyFit::SHOULD, $this->label('monthly-stock-count'));

        // A guest house may serve no food, so it is not told that the law applies.
        $this->is('guest-house', ['stage' => 'running']);
        $this->assertSame(JourneyFit::OPTIONAL, $this->label('doing-the-daily-food-safety-checks'));

        $this->is('vegetable-farm', ['stage' => 'running', 'business_type' => 'cooperative', 'employee_count' => 3]);
        $this->assertSame(JourneyFit::MUST, $this->label('filing-the-company-annual-return'));
        $this->assertSame(JourneyFit::MUST, $this->label('approving-and-recording-leave'));
        $this->assertSame(JourneyFit::SHOULD, $this->label('keeping-working-time-and-overtime-records'));
    }

    public function test_what_the_business_says_it_sells_comes_before_what_its_kind_usually_sells(): void
    {
        $this->is('consulting', ['stage' => 'running', 'offering' => 'products']);
        $this->assertSame(JourneyFit::SHOULD, $this->label('monthly-stock-count'));
    }

    public function test_an_established_business_starts_further_on_and_is_asked_once_about_what_it_must_have(): void
    {
        $this->is('restaurant', ['stage' => 'established', 'business_type' => 'company', 'registration_number' => '2015/123456/07', 'employee_count' => 8]);
        $setup = app(JourneySetup::class);
        $this->assertSame(5, $this->level());

        $earlier = $setup->earlier($this->team);
        $this->assertNotEmpty($earlier);
        $this->assertLessThan(5, $earlier->max('level'));
        $this->assertNotContains('registering-the-business', $earlier->map(fn (array $i) => $i['template']->slug)->all());

        // Nothing is ticked in advance: that a duty is met is for the business to say.
        $this->assertStringNotContainsString('checked', str($this->actingAs($this->owner)->get(route('business.journey.setup', $this->team))->getContent())->between('data-journey-earlier', '</section>')->toString());

        $keep = $earlier->first()['template'];
        $this->actingAs($this->owner)->post(route('business.journey.setup.earlier', $this->team), [
            // One of them is left unticked, and a process it was not asked about is ignored.
            'in_place' => [...$earlier->skip(1)->map(fn (array $i) => $i['template']->id)->all(), $this->template('exporting-for-the-first-time')->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([$keep->id], $setup->earlier($this->team)->map(fn (array $i) => $i['template']->id)->all());
        $this->assertSame($earlier->count() - 1, JourneyAnswer::where('team_id', $this->team->id)->count());

        $this->post(route('business.journey.setup.earlier', $this->team), [])->assertSessionHasErrors('in_place');
        $this->post(route('business.journey.setup.earlier', $this->team), ['all' => 1, 'listed' => [$keep->id]])->assertSessionHasNoErrors();
        $this->assertCount(0, $setup->earlier($this->team));
    }

    public function test_the_starting_level_follows_the_stage(): void
    {
        foreach ([['idea', null, 1], ['starting', null, 1], ['running', null, 3], ['growing', JourneySetting::YES, 4], ['growing', JourneySetting::NONE, 5], ['established', null, 5]] as [$stage, $employs, $level]) {
            $this->is(null, ['stage' => $stage], $employs);
            $this->assertSame($level, $this->level(), "$stage $employs");
        }
        $this->is(null, ['stage' => 'starting', 'registration_number' => '2026/000001/07']);
        $this->assertSame(2, $this->level());
    }

    public function test_something_optional_never_holds_a_business_at_a_level_or_counts_as_outstanding(): void
    {
        $this->is('consulting', ['stage' => 'running'], JourneySetting::NONE);
        foreach (app(JourneySetup::class)->templates($this->team, 3) as $template) {
            if (in_array($this->label($template->slug), [JourneyFit::MUST, JourneyFit::SHOULD], true)) {
                $this->answer($template->slug, JourneyAnswer::IN_PLACE);
            }
        }
        $this->assertSame(5, $this->level());

        $this->assertStringNotContainsString('responding-to-a-data-breach', (string) json_encode(collect($this->progress()['levels'])->pluck('outstanding')->flatten(1)));
    }

    public function test_the_next_step_and_the_weekly_email_never_name_something_optional_or_left_out(): void
    {
        $this->is('consulting', ['stage' => 'running', 'business_type' => 'company'], JourneySetting::NONE);
        $next = JourneyDesk::nextToStart(collect(app(JourneyDesk::class)->for($this->team, $this->owner)['items']));
        $this->assertSame(JourneyFit::MUST, $next['fit']['label'] ?? null);
        $email = (new \ReflectionMethod(JourneyMailer::class, 'deskNext'))->invoke(app(JourneyMailer::class), $this->owner->refresh());
        $this->assertSame('desk_start_'.$next['template']->slug, $email['stage']);
        $this->actingAs($this->owner)->get('/home')->assertOk()->assertSee('Start '.$next['template']->title);

        // A chosen level with nothing left but offers has no next process, rather than an optional one.
        app(JourneySetup::class)->chooseLevel($this->team, $this->owner, 6);
        foreach (app(JourneySetup::class)->templates($this->team, 6) as $template) {
            if ($this->label($template->slug) !== JourneyFit::OPTIONAL) {
                $this->answer($template->slug, JourneyAnswer::IN_PLACE);
            }
        }
        $items = collect(app(JourneyDesk::class)->for($this->team->refresh(), $this->owner)['items']);
        $this->assertNotEmpty($items->filter(JourneyDesk::isOffer(...)));
        $this->assertNull(JourneyDesk::nextToStart($items));
        $this->assertNull((new \ReflectionMethod(JourneyMailer::class, 'deskNext'))->invoke(app(JourneyMailer::class), $this->owner));
    }

    /** @return array<string, mixed> */
    private function progress(): array
    {
        return app(Progress::class)->for($this->team, $this->owner);
    }

    public function test_the_owner_level_is_kept(): void
    {
        $this->is('restaurant', ['stage' => 'established']);
        app(JourneySetup::class)->chooseLevel($this->team, $this->owner, 2);
        $this->assertSame(2, app(JourneySetup::class)->currentLevel($this->team->refresh()));
    }

    public function test_what_the_business_says_or_has_comes_before_a_rule(): void
    {
        $this->is('consulting', ['stage' => 'running'], JourneySetting::NONE);
        $this->assertSame('not_for_us', $this->items()['monthly-stock-count']['state']);

        $this->answer('monthly-stock-count', JourneyAnswer::NOT_YET);
        $item = $this->items()['monthly-stock-count'];
        $this->assertSame(['todo', JourneyFit::OPTIONAL], [$item['state'], $item['fit']['label']]);

        app(ProcessService::class)->createFromTemplate($this->team, $this->owner, $this->template('opening-and-closing-the-business-each-day'), null);
        $this->assertNotSame('not_for_us', $this->items()['opening-and-closing-the-business-each-day']['state']);

        $this->answer('monthly-bookkeeping-close', JourneyAnswer::NOT_FOR_US);
        $this->assertSame('not_for_us', $this->items()['monthly-bookkeeping-close']['state']);
    }

    public function test_a_process_written_for_the_kind_is_first_and_only_once_it_is_published(): void
    {
        $this->is('electrical-contracting', ['stage' => 'running']);
        $own = (string) BusinessKinds::all()['electrical-contracting']['run'];
        $this->assertSame($own, app(JourneySetup::class)->templates($this->team, 3)->first()->slug);

        ProcessTemplate::whereIn('slug', array_keys(app(JourneyFit::class)->own($this->team)))->update(['status' => ProcessTemplate::IN_REVIEW]);
        $this->assertArrayNotHasKey($own, $this->items());
        $this->assertNotSame([], app(JourneyFit::class)->waiting($this->team));
        $this->actingAs($this->owner)->get(route('business.journey.setup', $this->team))->assertOk()->assertSee('is still being checked');

        $this->is('consulting', ['stage' => 'running']);
        $this->get(route('business.journey.setup', $this->team))->assertOk()->assertSee('no process written only for')->assertDontSee('is still being checked');
    }

    public function test_with_the_switch_off_the_journey_is_as_it_was(): void
    {
        $this->is('consulting', ['stage' => 'established', 'business_type' => 'sole_proprietor'], JourneySetting::NONE);
        $this->switch('journey_fit', 'development');

        $this->assertSame(1, $this->level());
        $this->assertCount(0, app(JourneySetup::class)->earlier($this->team));
        foreach ($this->items() as $slug => $item) {
            $this->assertNull($item['fit'], $slug);
            $this->assertSame('todo', $item['state'], $slug);
        }
        $this->actingAs($this->owner)->get(route('business.journey.kind', $this->team))->assertNotFound();
        $this->post(route('business.journey.kind.store', $this->team), ['kind' => 'restaurant'])->assertNotFound();
        $this->post(route('business.journey.setup.earlier', $this->team), ['in_place' => [1]])->assertNotFound();
        $this->get(route('business.journey.setup', $this->team))->assertOk()->assertDontSee('data-journey-kind', false)->assertDontSee('data-guidance-note', false)->assertDontSee('data-fit', false);
    }

    public function test_the_owner_chooses_a_kind_and_the_industry_is_filled_only_when_it_is_empty(): void
    {
        $this->actingAs($this->owner)->get(route('business.journey.kind', [$this->team, 'q' => 'restaurant']))->assertOk()->assertSee('Restaurant');
        $this->post(route('business.journey.kind.store', $this->team), ['kind' => 'restaurant'])->assertRedirect(route('business.journey.setup', $this->team));
        $this->assertSame('hospitality', $this->team->refresh()->industry);

        $this->post(route('business.journey.kind.store', $this->team), ['kind' => 'consulting'])->assertSessionHasNoErrors();
        $this->assertSame('hospitality', $this->team->refresh()->industry);
        $this->assertSame(['restaurant', 'consulting'], array_keys(BusinessKinds::of($this->team)));

        $this->post(route('business.journey.kind.store', $this->team), ['kind' => 'cleaning'])->assertSessionHasNoErrors();
        $this->post(route('business.journey.kind.store', $this->team), ['kind' => 'electrical-contracting'])->assertSessionHasErrors('kind');
        $this->post(route('business.journey.kind.store', $this->team), ['kind' => 'no-such-kind'])->assertSessionHasErrors('kind');

        $this->delete(route('business.journey.kind.destroy', [$this->team, 'restaurant']))->assertRedirect();
        $this->assertTrue((bool) BusinessKind::where('team_id', $this->team->id)->where('kind', 'consulting')->value('main'));
    }

    public function test_someone_whose_kind_is_not_listed_keeps_their_words(): void
    {
        $this->actingAs($this->owner)->post(route('business.journey.kind.store', $this->team), ['words' => 'I train guide dogs'])->assertRedirect();
        $this->get(route('business.journey.setup', $this->team))->assertOk()->assertSee('I train guide dogs');
        $this->post(route('business.journey.kind.store', $this->team), [])->assertSessionHasErrors(['kind', 'words']);
    }

    public function test_only_the_owner_and_administrators_choose_and_nobody_outside_sees_it(): void
    {
        $member = User::factory()->create();
        $this->team->users()->attach($member, ['role' => 'member']);
        $this->actingAs($member)->get(route('business.journey.kind', $this->team))->assertForbidden();
        $this->post(route('business.journey.kind.store', $this->team), ['kind' => 'restaurant'])->assertForbidden();

        $other = User::factory()->create();
        $this->business($other);
        $this->actingAs($other)->get(route('business.journey.kind', $this->team))->assertNotFound();
        $this->post(route('business.journey.setup.earlier', $this->team), ['in_place' => [1]])->assertNotFound();
        $this->assertSame(0, BusinessKind::count());
    }

    public function test_the_set_up_page_shows_the_labels_the_reasons_and_what_was_left_out(): void
    {
        $this->is('consulting', ['stage' => 'running', 'business_type' => 'company'], JourneySetting::NONE);
        $this->actingAs($this->owner)->get(route('business.journey.setup', $this->team))->assertOk()
            ->assertSee('Must do')->assertSee('Required by law: official source')->assertSee('Left out for this business')->assertSee('Bring back')->assertSee('data-guidance-note', false);

        $stock = $this->template('monthly-stock-count');
        $this->post(route('business.journey.setup.answer', [$this->team, 3]), ['answers' => [$stock->id => JourneyAnswer::NOT_YET]])->assertSessionHasNoErrors();
        $this->assertSame('todo', $this->items()['monthly-stock-count']['state']);
    }

    public function test_the_guidance_note_is_there_while_a_library_process_is_followed(): void
    {
        $service = app(ProcessService::class);
        $process = $service->createFromTemplate($this->team, $this->owner, $this->template('monthly-bookkeeping-close'), null);
        $service->submit($process->refresh()->draft, $this->owner);
        $service->approve($process->refresh()->draft, $this->owner);
        $run = $service->startRun($process->refresh(), $this->owner, null, []);
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertSee('data-guidance-note', false);
        $this->switch('journey_fit', 'development');
        $this->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertDontSee('data-guidance-note', false);
    }

    public function test_a_retired_process_does_not_bring_back_what_was_left_out(): void
    {
        $this->is('consulting', ['stage' => 'running'], JourneySetting::NONE);
        app(ProcessService::class)->createFromTemplate($this->team, $this->owner, $this->template('monthly-stock-count'), null)->forceFill(['status' => BusinessProcess::RETIRED])->save();
        $this->assertSame('not_for_us', $this->items()['monthly-stock-count']['state']);
    }
}
