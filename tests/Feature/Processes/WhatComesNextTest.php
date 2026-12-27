<?php

namespace Tests\Feature\Processes;

use App\Models\JourneyAnswer;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Knowledge\LinkRecord;
use App\Services\Processes\ProcessService;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Knowledge\Concerns\MakesCommunity;
use Tests\TestCase;

/** Business navigation N3: a finished run says what comes next for this business, and a stuck step offers written answers first. */
class WhatComesNextTest extends TestCase
{
    use MakesCommunity;
    use RefreshDatabase;

    private const NEXT = ['opening-the-business-bank-account', 'filing-the-company-annual-return'];

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        [$this->owner, $this->team] = $this->business('Quietwater Bakery');
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::whereIn('slug', ['registering-the-business', ...self::NEXT])->update(['status' => ProcessTemplate::PUBLISHED]);
        app(LinkRecord::class)->rebuild();
    }

    /** @return array{User, Team} */
    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => $name]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return [$owner, $team];
    }

    private function template(string $slug): ProcessTemplate
    {
        return ProcessTemplate::where('slug', $slug)->firstOrFail();
    }

    private function runOf(string $slug, bool $finish = true): ProcessRun
    {
        $service = app(ProcessService::class);
        $process = $service->approve($service->createFromTemplate($this->team, $this->owner, $this->template($slug))->draft, $this->owner);
        $run = $service->startRun($process, $this->owner, null, []);
        foreach ($finish ? $run->steps()->orderBy('position')->get() : [] as $step) {
            $service->tick($step, $this->owner, null);
        }

        return $run->fresh();
    }

    private function page(ProcessRun $run): TestResponse
    {
        return $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk();
    }

    public function test_finishing_registration_offers_what_follows_with_the_reason_and_the_law(): void
    {
        $page = $this->page($this->runOf('registering-the-business'))->assertSee('What comes next');
        $links = require database_path('processes/links.php');
        foreach (self::NEXT as $slug) {
            $page->assertSee(route('business.processes.template', [$this->team, $this->template($slug)]), false)
                ->assertSee($links['registering-the-business']['next'][$slug]['why']);
        }
        $page->assertSee('Required by law where it applies to you.')->assertSee($links['registering-the-business']['next']['filing-the-company-annual-return']['source'], false);
    }

    public function test_an_unpublished_process_is_never_offered(): void
    {
        $this->template(self::NEXT[0])->update(['status' => ProcessTemplate::IN_REVIEW]);
        $this->page($this->runOf('registering-the-business'))->assertSee('What comes next')->assertDontSee($this->template(self::NEXT[0])->title);
    }

    public function test_what_the_business_already_has_or_set_aside_is_left_out(): void
    {
        $run = $this->runOf('registering-the-business');
        app(ProcessService::class)->createFromTemplate($this->team, $this->owner, $this->template(self::NEXT[0]));
        $this->page($run)->assertDontSee($this->template(self::NEXT[0])->title)->assertSee($this->template(self::NEXT[1])->title);

        JourneyAnswer::forceCreate(['team_id' => $this->team->id, 'process_template_id' => $this->template(self::NEXT[1])->id, 'answer' => JourneyAnswer::NOT_FOR_US, 'reason' => 'No company', 'answered_by' => $this->owner->id]);
        $this->page($run)->assertSee('What usually follows this process is already in place, or set aside, in Quietwater Bakery.');
    }

    public function test_what_another_business_has_changes_nothing(): void
    {
        $run = $this->runOf('registering-the-business');
        [$other, $theirs] = $this->business('Another Bakery');
        app(ProcessService::class)->createFromTemplate($theirs, $other, $this->template(self::NEXT[0]));
        $this->page($run)->assertSee($this->template(self::NEXT[0])->title);
        $this->actingAs($other)->get(route('business.processes.run', [$this->team, $run]))->assertNotFound();
    }

    public function test_an_open_run_says_nothing_about_what_comes_next(): void
    {
        $this->page($this->runOf('registering-the-business', false))->assertDontSee('What comes next');
    }

    public function test_a_stuck_step_offers_the_written_answers_about_it_before_the_form(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
        app()->forgetInstance(JourneyDeskFeature::class);
        $asked = fn (string $title, string $visibility = 'public', string $process = 'registering-the-business'): Questions => tap($this->question($this->person(), $visibility, $title),
            fn (Questions $q) => $q->forceFill(['seed_key' => 'k-'.$q->id, 'library' => ['processes' => [$process]]])->save());
        $useful = $asked('How do I register a company in South Africa?');
        $aside = $asked('How do I start a borehole drilling business?');
        $private = $asked('How do I register a company for my client?', 'private');
        $elsewhere = $asked('How do I register a company abroad?', 'public', 'opening-the-business-bank-account');
        app(LinkRecord::class)->rebuild();
        $step = $this->runOf('registering-the-business', false)->steps()->orderBy('position')->firstOrFail();
        $link = fn (Questions $q): string => 'href="'.route('questions.view', ['qid' => $q->id]).'"';

        $page = $this->actingAs($this->owner)->get(route('seek', ['step' => $step->id]))->assertOk()
            ->assertSeeInOrder(['Already answered', $link($useful), 'action="'.route('questions.add').'"'], false)->getContent();
        // Only the section: the page also lists recent questions of its own.
        $section = strstr(strstr($page, 'id="written-h"'), '</section>', true);
        $this->assertStringNotContainsString($link($aside), $section, 'about something else');
        $this->assertStringNotContainsString($link($private), $section, 'not public');
        $this->assertStringNotContainsString($link($elsewhere), $section, 'about another process');
        $this->actingAs($this->owner)->get(route('seek'))->assertOk()->assertDontSee('Already answered');
        // Someone from another business gets nothing for a step that is not theirs.
        $this->actingAs($this->business('Another Bakery')[0])->get(route('seek', ['step' => $step->id]))->assertOk()->assertDontSee('Already answered');
    }
}
