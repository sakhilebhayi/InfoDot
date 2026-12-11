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
 * Actionable workflows W2, InfoDot's half (work contract 0.4.2): a step can be done as a document in Dot.docs, blank or
 * from one of its built-in templates; unlike onboarding it need not be given to anyone, the order says which template,
 * and Dot.docs ticks the step when the document is marked final.
 */
class DocsStepWorkTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'docs-test-secret';

    private Team $team;

    private User $owner;

    private User $starter;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true,
            'connect.work_platforms' => ['tasks', 'docs'],
            'ecosystem.service_secrets.docs' => self::SECRET,
            'ecosystem.platforms.docs.url' => 'https://docs.example.test',
            'ecosystem.platforms.tasks.url' => 'https://tasks.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->starter = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->starter, ['role' => 'member']);

        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'docs', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
    }

    /** @param  array<string, mixed>  $answer */
    private function fakeDocs(array $answer = ['ref' => 'doc-7', 'status' => 'open', 'url' => 'https://docs.example.test/documents/doc-7'], int $status = 201): void
    {
        Http::fake(['docs.example.test/api/connect/v1/work' => fn (HttpRequest $r) => Http::response(['source' => $r['source']] + $answer, $status)]);
    }

    private function approvedProcess(string $tool = 'docs:meeting-notes'): BusinessProcess
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Running the monthly meeting',
            'steps' => [
                ['title' => 'Write up the meeting', 'approval' => '0', 'tool' => $tool, 'due_days' => 3],
                ['title' => 'Send the notes round', 'approval' => '1'],
            ],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    public function test_the_editor_offers_a_document_and_each_template(): void
    {
        $this->actingAs($this->owner)->get(route('business.processes.create', $this->team))->assertOk()
            ->assertSee('As a document in Dot.docs')
            ->assertSee('As meeting notes in Dot.docs')
            ->assertSee('As a board memorandum in Dot.docs');
    }

    public function test_a_run_needs_nobody_named_and_the_order_says_which_template(): void
    {
        $this->fakeDocs();
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, null]])
            ->assertSessionHasNoErrors()->assertRedirect();
        $run = ProcessRun::firstOrFail();
        $step = $run->steps()->where('position', 1)->firstOrFail();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://docs.example.test/api/connect/v1/work'
            && $r['kind'] === 'meeting-notes'
            && $r['source'] === 'infodot:process-step:'.$step->uuid);
        $this->assertSame('open', $step->platform_status);

        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('Meeting notes in Dot.docs')
            ->assertSee('https://docs.example.test/documents/doc-7', false);

        $this->postJson(route('api.connect.work-updates'), ['source' => 'infodot:process-step:'.$step->uuid, 'ref' => 'doc-7', 'status' => 'done', 'done_by' => (string) $this->owner->uuid],
            ['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'docs'])->assertOk()->assertJson(['changed' => true]);
        $this->assertTrue($step->fresh()->isDone());
    }

    public function test_onboarding_still_needs_the_person_joining(): void
    {
        $this->assertFalse(StepWork::needsPerson('document'));
        $this->assertTrue(StepWork::needsPerson('onboarding'));
        $this->assertFalse(StepWork::needsPerson(null));
    }

    public function test_docs_refusals_are_shown_in_plain_words(): void
    {
        $this->fakeDocs(['error' => 'refused', 'reason' => 'not_allowed'], 422);
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [null, null]])->assertRedirect();

        $this->assertSame('refused', ProcessRun::firstOrFail()->steps()->where('position', 1)->value('platform_status'));
    }
}
