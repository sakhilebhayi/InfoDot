<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\JourneyAnswer;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneySetup;
use App\Services\Processes\ProcessService;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business journey, Phase C2: the journey on the desk. It reads the company's setup answers, processes and runs; starting a process from
 * the desk approves an owner's copy at once and starts a run, and sends a manager's copy for approval. Closed behind the switch.
 */
class JourneyDeskTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        // What each page says before the switches of guided onboarding; what it says with all of them on is in GuidedOnboardingOpenTest.
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_fit', 'continue', 'the_week', 'usual_week'])->update(['state' => 'development']);
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->manager = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->manager, ['role' => 'manager']);
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function openDesk(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
    }

    /** A level 1 template whose steps start without anyone being chosen. */
    private function simpleTemplate(): ProcessTemplate
    {
        return ProcessTemplate::published()->where('journey_level', 1)->get()
            ->first(fn (ProcessTemplate $t) => collect($t->steps)->every(fn ($s) => ! isset($s['tool_kind'])));
    }

    public function test_home_keeps_the_earlier_panel_while_the_switch_is_off(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertDontSee('data-journey-desk', false);
        $template = $this->simpleTemplate();
        $this->actingAs($this->owner)->post(route('business.journey.start', [$this->team, $template]))->assertNotFound();
        $this->assertSame(0, BusinessProcess::count());
    }

    public function test_home_keeps_the_earlier_panel_while_nothing_is_published(): void
    {
        $this->openDesk();
        ProcessTemplate::query()->update(['status' => ProcessTemplate::IN_REVIEW]);

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertDontSee('data-journey-desk', false);
        $this->assertSame(1, app(JourneySetup::class)->suggestedLevel($this->team));
    }

    public function test_a_level_with_nothing_published_says_so_and_never_claims_it_was_set_aside(): void
    {
        $this->openDesk();
        ProcessTemplate::where('journey_level', 2)->update(['status' => ProcessTemplate::IN_REVIEW]);
        app(JourneySetup::class)->chooseLevel($this->team, $this->owner, 2);

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('data-journey-desk', false)
            ->assertSee('No processes for this level are published in the library yet.')
            ->assertDontSee('set aside as not for you');
    }

    public function test_the_desk_shows_the_current_level_and_the_answers(): void
    {
        $this->openDesk();
        $levelOne = ProcessTemplate::published()->where('journey_level', 1)->get();
        JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => $levelOne[0]->id, 'answer' => JourneyAnswer::IN_PLACE]);
        JourneyAnswer::create(['team_id' => $this->team->id, 'process_template_id' => $levelOne[1]->id, 'answer' => JourneyAnswer::NOT_FOR_US, 'reason' => 'A partner holds it']);

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('data-journey-desk', false)->assertSee('Business foundations')
            ->assertSee('Already in place')->assertSee('Not for this business (1)')->assertSee('A partner holds it')
            ->assertSee('1 of '.($levelOne->count() - 1).' processes in place')
            ->assertSee('Start this process');

        // A member sees the journey but cannot start a process.
        $this->actingAs($this->member)->get(route('dashboard'))->assertOk()->assertSee('data-journey-desk', false)->assertDontSee('Start this process');
        $this->actingAs($this->member)->post(route('business.journey.start', [$this->team, $levelOne[2]]))->assertForbidden();

        // A personal workspace keeps the earlier panel.
        $this->owner->forceFill(['current_team_id' => $this->owner->ownedTeams()->where('personal_team', true)->value('id') ?? Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => true])->id])->save();
        $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->assertDontSee('data-journey-desk', false);
    }

    public function test_a_person_with_two_businesses_has_two_separate_journeys(): void
    {
        $this->openDesk();
        $template = $this->simpleTemplate();
        $second = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $state = fn (Team $team) => collect(app(JourneyDesk::class)->for($team, $this->owner->fresh())['items'])
            ->first(fn (array $item) => $item['template']->is($template))['state'];

        $this->actingAs($this->owner)->post(route('business.journey.start', [$this->team, $template]));
        $run = ProcessRun::firstOrFail();
        app(ProcessService::class)->tick($run->steps()->orderBy('position')->firstOrFail(), $this->owner, null);

        $this->assertSame('running', $state($this->team));
        $this->assertSame('todo', $state($second), 'progress in one business never shows in the other');

        // Starting the same process in the second business makes that business its own copy.
        $this->actingAs($this->owner)->post(route('business.journey.start', [$second, $template]));
        $this->assertSame(2, BusinessProcess::where('source_template_id', $template->id)->count());
        $secondRun = ProcessRun::where('process_id', BusinessProcess::where('team_id', $second->id)->value('id'))->firstOrFail();
        $this->assertGreaterThan(0, $secondRun->steps()->count());
        $this->assertSame(0, $secondRun->steps()->whereNotNull('done_at')->count(), 'it starts with nothing done');

        // A step of the first business cannot be ticked through the second.
        $open = $run->steps()->whereNull('done_at')->orderBy('position')->firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.step.done', [$second, $run, $open]))->assertNotFound();
    }

    public function test_an_owner_starts_a_process_from_the_desk_and_ticks_the_step_up_next(): void
    {
        $this->openDesk();
        $template = $this->simpleTemplate();

        $response = $this->actingAs($this->owner)->post(route('business.journey.start', [$this->team, $template]));
        $process = BusinessProcess::where('source_template_id', $template->id)->firstOrFail();
        $run = ProcessRun::where('process_id', $process->id)->firstOrFail();
        $response->assertRedirect(route('business.processes.run', [$this->team, $run]));
        $this->assertTrue($process->isApproved());

        // Starting it again sends the owner to what exists.
        $this->actingAs($this->owner)->post(route('business.journey.start', [$this->team, $template]))->assertRedirect(route('business.processes.show', [$this->team, $process]));
        $this->assertSame(1, BusinessProcess::where('source_template_id', $template->id)->count());

        $first = $run->steps()->orderBy('position')->firstOrFail();
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('Up next: '.$first->title)->assertSee('0 of '.$run->steps()->count().' steps')->assertSee('Mark done');

        $this->actingAs($this->owner)->from(route('dashboard'))->post(route('business.processes.step.done', [$this->team, $run, $first]))->assertRedirect(route('dashboard'));
        $this->actingAs($this->owner)->get(route('dashboard'))->assertSee('1 of '.$run->steps()->count().' steps')->assertSee('Step marked done.');

        // Finishing the run counts the process as done.
        foreach ($run->steps()->whereNull('done_at')->get() as $step) {
            app(ProcessService::class)->tick($step, $this->owner, null);
        }
        $this->actingAs($this->owner)->get(route('dashboard'))->assertSee('data-state="done"', false);
    }

    public function test_a_manager_start_goes_to_the_owner_for_approval(): void
    {
        $this->openDesk();
        $template = $this->simpleTemplate();

        $this->actingAs($this->manager)->post(route('business.journey.start', [$this->team, $template]))->assertRedirect()
            ->assertSessionHas('status', 'Your copy is saved and sent to the owner for approval. You can change it until it is approved.');
        $process = BusinessProcess::where('source_template_id', $template->id)->firstOrFail();
        $this->assertFalse($process->isApproved());
        $this->assertNotNull($process->draft->submitted_at);
        $this->assertSame(0, ProcessRun::count());

        $this->actingAs($this->owner)->get(route('dashboard'))->assertSee('Waiting for approval');
    }
}
