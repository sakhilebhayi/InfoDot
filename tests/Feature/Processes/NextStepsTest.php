<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\JourneyMailer;
use App\Services\Journey\NextSteps;
use App\Services\Processes\ProcessService;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business journey, Phase C5: "Your next steps" (at most five, from approvals, steps given to the person and the journey), and the
 * stalled reminder email following the desk while it is open.
 */
class NextStepsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create(['last_active_at' => now()->subDays(10), 'email_verified_at' => now()->subDays(40)]);
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->manager = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->manager, ['role' => 'manager']);

        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function openDesk(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
        app()->forgetInstance(JourneyDeskFeature::class);
    }

    private function simple(int $n = 0): ProcessTemplate
    {
        return ProcessTemplate::where('journey_level', 1)->get()->filter(fn ($t) => collect($t->steps)->every(fn ($s) => ! isset($s['tool_kind'])))->values()[$n];
    }

    public function test_a_new_business_is_pointed_at_the_first_process_of_its_level(): void
    {
        $items = app(NextSteps::class)->for($this->team, $this->owner);
        $this->assertCount(1, $items);
        $this->assertSame('journey', $items[0]['kind']);
        $this->assertStringStartsWith('Start ', $items[0]['title']);
    }

    public function test_approvals_and_steps_given_to_the_person_come_first_and_there_are_never_more_than_five(): void
    {
        $service = app(ProcessService::class);

        // A manager's copy waits for the owner's approval.
        $draft = $service->createFromTemplate($this->team, $this->manager, $this->simple(0));
        $service->submit($draft->draft, $this->manager);

        // A run whose steps are all given to the owner.
        $process = $service->approve($service->createFromTemplate($this->team, $this->owner, $this->simple(1))->draft, $this->owner);
        $count = count($process->currentVersion->stepsForLevel());
        $run = $service->startRun($process, $this->owner, null, array_fill(0, $count, $this->owner->id));

        $items = app(NextSteps::class)->for($this->team, $this->owner);
        $this->assertLessThanOrEqual(NextSteps::LIMIT, count($items));
        $this->assertSame('approval', $items[0]['kind']);
        $this->assertSame('Approve '.$draft->name, $items[0]['title']);
        $this->assertSame('mine', $items[1]['kind']);

        // The manager has no approvals to give.
        $this->assertNotContains('approval', array_column(app(NextSteps::class)->for($this->team, $this->manager), 'kind'));

        $this->openDesk();
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('Your next steps')->assertSee('Approve '.$draft->name);
    }

    public function test_the_stalled_reminder_follows_the_desk_only_while_it_is_open(): void
    {
        $mailer = app(JourneyMailer::class);
        $deskNext = new \ReflectionMethod($mailer, 'deskNext');
        $this->assertNull($deskNext->invoke($mailer, $this->owner->fresh()));

        $this->openDesk();
        $next = $deskNext->invoke($mailer, $this->owner->fresh());
        $this->assertNotNull($next);
        $this->assertStringStartsWith('desk_start_', $next['stage']);
        $this->assertSame(route('dashboard'), $next['url']);
    }
}
