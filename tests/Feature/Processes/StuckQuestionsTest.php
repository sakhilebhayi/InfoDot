<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Team;
use App\Models\Topic;
use App\Models\User;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Processes\ProcessService;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business journey, Phase C4: "I'm stuck, ask other businesses". The ask form starts from the process and the step, public by default
 * and without the company's name; the question remembers the step and links back to it for the company only. Behind the switch.
 */
class StuckQuestionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    private ProcessRun $run;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Quietwater Bakery']);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();

        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        $template = ProcessTemplate::get()->first(fn (ProcessTemplate $t) => collect($t->steps)->every(fn ($s) => ! isset($s['tool_kind'])));
        $template->forceFill(['status' => ProcessTemplate::PUBLISHED])->save();
        $service = app(ProcessService::class);
        $process = $service->approve($service->createFromTemplate($this->team, $this->owner, $template)->draft, $this->owner);
        $this->run = $service->startRun($process, $this->owner, null, []);
    }

    private function openDesk(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
        app()->forgetInstance(JourneyDeskFeature::class);
    }

    private function firstStep()
    {
        return $this->run->steps()->orderBy('position')->firstOrFail();
    }

    public function test_nothing_is_filled_or_linked_while_the_switch_is_off(): void
    {
        $step = $this->firstStep();
        $this->actingAs($this->owner)->get(route('seek', ['step' => $step->id]))->assertOk()->assertDontSee('Asking other businesses about step');
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $this->run]))->assertDontSee("I'm stuck, ask other businesses");
    }

    public function test_the_ask_form_starts_from_the_step_public_and_without_the_company_name(): void
    {
        $this->openDesk();
        $step = $this->firstStep();

        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $this->run]))->assertSee(route('seek', ['step' => $step->id]));
        $page = $this->actingAs($this->owner)->get(route('seek', ['step' => $step->id]))->assertOk()
            ->assertSee('Asking other businesses about step 1 of')
            ->assertSee('How do other businesses handle')
            ->assertSee('On for a question from a process step')
            ->assertSee('name="step" value="'.$step->id.'"', false)
            ->getContent();
        $start = (int) strpos($page, 'action="'.route('questions.add').'"');
        $form = substr($page, $start, (int) strpos($page, '</form>', $start) - $start);
        $this->assertStringNotContainsString('Quietwater Bakery', $form, 'the company name is never put in the question');
        $this->assertMatchesRegularExpression('/name="publish"[^>]*checked/', $form);
    }

    public function test_the_question_remembers_the_step_and_links_back_for_the_company_only(): void
    {
        $this->openDesk();
        $step = $this->firstStep();
        $topic = Topic::query()->first() ?? Topic::factory()->create();

        $this->actingAs($this->owner)->post(route('questions.add'), [
            'question' => 'How do other businesses handle this step?', 'description' => 'We are stuck on it.', 'publish' => '1', 'step' => $step->id, 'topics' => [$topic->id],
        ])->assertRedirect();
        $question = Questions::latest('id')->firstOrFail();
        $this->assertSame($step->id, $question->process_run_step_id);
        $this->assertSame(Questions::VISIBILITY_PUBLIC, $question->visibility);

        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $this->run]))->assertSee('How do other businesses handle this step?');
        $this->actingAs($this->owner)->get(route('questions.view', $question->id))->assertOk()->assertSee('Asked from step 1 of');

        // Someone from another business reads the public question but never sees the link to the step.
        $outsider = User::factory()->create();
        $other = Team::factory()->create(['user_id' => $outsider->id, 'personal_team' => false]);
        $outsider->forceFill(['current_team_id' => $other->id])->save();
        $this->actingAs($outsider)->get(route('questions.view', $question->id))->assertOk()->assertDontSee('Asked from step');

        // An outsider cannot attach a question to another company's step, nor see it filled.
        $this->actingAs($outsider)->get(route('seek', ['step' => $step->id]))->assertOk()->assertDontSee('Asking other businesses about step');
        $this->actingAs($outsider)->post(route('questions.add'), [
            'question' => 'Another question here', 'description' => 'Details here.', 'step' => $step->id, 'topics' => [$topic->id],
        ])->assertRedirect();
        $this->assertNull(Questions::latest('id')->firstOrFail()->process_run_step_id);
    }
}
