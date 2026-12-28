<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessService;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Guided onboarding G8: the help page a Dot platform links to by the step's own id. InfoDot alone decides who may read it. */
class HelpWithAStepTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private Team $team;

    private ProcessRunStep $step;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create(['name' => 'Lindiwe Dube']);
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Quietwater Bakery']);
        $this->member = User::factory()->create();
        $this->team->users()->attach($this->member, ['role' => 'member']);

        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        $template = ProcessTemplate::get()->first(fn (ProcessTemplate $t) => collect($t->steps)->every(fn ($s) => ! isset($s['tool_kind'])));
        $template->forceFill(['status' => ProcessTemplate::PUBLISHED])->save();
        $service = app(ProcessService::class);
        $process = $service->approve($service->createFromTemplate($this->team, $this->owner, $template)->draft, $this->owner);
        $run = $service->startRun($process, $this->owner, 'January', [1 => $this->member->id]);
        $this->step = $run->steps()->orderBy('position')->firstOrFail();
        $this->step->forceFill(['assignee_id' => $this->member->id])->save();
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
    }

    public function test_the_person_doing_the_step_reads_what_to_do_and_who_to_ask(): void
    {
        $this->actingAs($this->member)->get(route('business.step-help', $this->step))->assertOk()
            ->assertSee($this->step->title)->assertSee(Str::limit((string) $this->step->instructions, 40, ''))
            ->assertSee('Lindiwe Dube started this work, so ask them first.')
            ->assertSee(route('seek', ['step' => $this->step->id]))
            ->assertSee(route('business.processes.run', [$this->team, $this->step->run]).'#step-'.$this->step->position, false);

        $this->actingAs($this->owner)->get(route('business.step-help', $this->step))->assertOk()->assertDontSee('so ask them first');
    }

    public function test_someone_outside_the_business_is_told_the_same_as_for_a_step_that_does_not_exist(): void
    {
        $this->get(route('business.step-help', $this->step))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(route('business.step-help', $this->step))->assertNotFound()->assertDontSee($this->step->title);
        $this->actingAs($this->owner)->get(route('business.step-help', (string) Str::uuid()))->assertNotFound();
    }
}
