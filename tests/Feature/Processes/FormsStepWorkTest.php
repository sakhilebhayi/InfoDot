<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\StepWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Actionable workflows W2, InfoDot's half (work contract 0.4.2): a step can be done as a form in Dot.Forms, empty or from
 * one of its templates; it need not be given to anyone, the order says which template, and Dot.Forms ticks the step when
 * the form is published.
 */
class FormsStepWorkTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'forms-test-secret';

    private Team $team;

    private User $owner;

    private User $starter;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true,
            'connect.work_platforms' => ['tasks', 'forms'],
            'ecosystem.service_secrets.forms' => self::SECRET,
            'ecosystem.platforms.forms.url' => 'https://forms.example.test',
            'ecosystem.platforms.tasks.url' => 'https://tasks.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->starter = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->starter, ['role' => 'member']);

        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'forms', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
    }

    /** @param  array<string, mixed>  $answer */
    private function fakeForms(array $answer = ['ref' => '7', 'status' => 'open', 'url' => 'https://forms.example.test/teams/1/forms/7/builder'], int $status = 201): void
    {
        Http::fake(['forms.example.test/api/connect/v1/work' => fn (HttpRequest $r) => Http::response(['source' => $r['source']] + $answer, $status)]);
    }

    private function approvedProcess(string $tool = 'forms:customer-enquiry'): BusinessProcess
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Answering new customers',
            'steps' => [
                ['title' => 'Take enquiries from the website', 'approval' => '0', 'tool' => $tool, 'due_days' => 3],
                ['title' => 'Reply to the first enquiry', 'approval' => '1'],
            ],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    public function test_the_editor_offers_a_form_and_each_template(): void
    {
        $this->actingAs($this->owner)->get(route('business.processes.create', $this->team))->assertOk()
            ->assertSee('As a form in Dot.Forms')
            ->assertSee('As a customer enquiry form in Dot.Forms')
            ->assertSee('As a client satisfaction survey in Dot.Forms');
    }

    public function test_a_run_needs_nobody_named_and_the_order_says_which_template(): void
    {
        $this->fakeForms();
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, null]])
            ->assertSessionHasNoErrors()->assertRedirect();
        $run = ProcessRun::firstOrFail();
        $step = $run->steps()->where('position', 1)->firstOrFail();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://forms.example.test/api/connect/v1/work'
            && $r['kind'] === 'customer-enquiry'
            && $r['source'] === 'infodot:process-step:'.$step->uuid);
        $this->assertSame('open', $step->platform_status);

        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('A customer enquiry form in Dot.Forms')
            ->assertSee('https://forms.example.test/teams/1/forms/7/builder', false);

        $this->postJson(route('api.connect.work-updates'), ['source' => 'infodot:process-step:'.$step->uuid, 'ref' => '7', 'status' => 'done', 'done_by' => (string) $this->owner->uuid],
            ['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'forms'])->assertOk()->assertJson(['changed' => true]);
        $this->assertTrue($step->fresh()->isDone());
    }

    public function test_forms_keeps_its_process_start_scopes_beside_the_work_scopes(): void
    {
        $this->assertSame(['records.read', 'starts.manage', 'work.create', 'work.read'], config('connect.connections.infodot.forms'));

        // A key written twice in one PHP array silently keeps only the last: every platform appears once per block.
        $source = (string) file_get_contents(config_path('connect.php'));
        // The caller block opens at eight spaces of indent; another caller's own 'infodot' entry (twelve spaces) is not it.
        $start = (int) strpos($source, "\n        'infodot' => [\n");
        $block = substr($source, $start, (int) strpos($source, "\n        ],", $start) - $start);
        preg_match_all("/^\s{12}'([a-z]+)' => \[/m", $block, $keys);
        $this->assertSame(array_unique($keys[1]), $keys[1], 'A platform is listed twice in connections.infodot.');
    }

    public function test_a_form_needs_nobody_named(): void
    {
        $this->assertFalse(StepWork::needsPerson('form'));
        $this->assertFalse(StepWork::needsPerson('customer-enquiry'));
    }

    public function test_forms_refusals_are_shown_in_plain_words(): void
    {
        $this->fakeForms(['error' => 'refused', 'reason' => 'not_allowed'], 422);
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, null]])->assertRedirect();

        $this->assertSame('refused', ProcessRun::firstOrFail()->steps()->where('position', 1)->value('platform_status'));
    }
}
