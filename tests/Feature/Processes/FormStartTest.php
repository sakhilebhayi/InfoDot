<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Knowledge to execution Phase 3 in Dot.Forms, InfoDot's half: an owner or administrator links a process to one of the
 * business's forms, Dot.Forms reports each new copy, and each copy starts one run in the linker's name, showing where it
 * came from. Only Dot.Forms may report, a copy reported twice starts one run, a linker who may no longer start runs
 * starts nothing and the history says so, and switching it off keeps the link and the runs.
 */
class FormStartTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'forms-test-secret';

    private Team $team;

    private User $owner;

    private User $member;

    /** What Dot.Forms answers when asked to report a form's copies. */
    private int $formsStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true,
            'connect.form_starts' => true,
            'ecosystem.service_secrets.forms' => self::SECRET,
            'ecosystem.platforms.forms.url' => 'https://forms.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'forms', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);

        Http::fake([
            'forms.example.test/api/connect/v1/records*' => Http::response(['records' => [['uuid' => '12', 'type' => 'form', 'label' => 'New client enquiry']]]),
            'forms.example.test/api/connect/v1/process-start/forms/*' => fn (HttpRequest $r) => match (true) {
                $this->formsStatus !== 200 => Http::response(['error' => 'no_access'], $this->formsStatus),
                $r->method() === 'PUT' => Http::response(['form' => '12', 'label' => 'New client enquiry', 'starts' => true]),
                default => Http::response(['starts' => false]),
            },
        ]);
    }

    private function approvedProcess(): BusinessProcess
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Answering a new client',
            'steps' => [['title' => 'Call them back', 'approval' => '0', 'due_days' => 1], ['title' => 'Send a quote', 'approval' => '0']],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    private function linked(?BusinessProcess $process = null): BusinessProcess
    {
        $process ??= $this->approvedProcess();
        $this->actingAs($this->owner)->post(route('business.processes.form', [$this->team, $process]), ['form_id' => '12'])->assertRedirect()->assertSessionHasNoErrors();

        return $process->fresh();
    }

    /** @param  array<string, mixed>  $body */
    private function report(array $body = [], string $secret = self::SECRET, string $platform = 'forms'): TestResponse
    {
        return $this->withToken($secret)->withHeader('X-Dot-Platform', $platform)->postJson('/api/connect/v1/process-starts', $body + [
            'company' => $this->team->uuid, 'form' => '12', 'form_title' => 'New client enquiry', 'submission' => '501',
            'link' => 'https://forms.example.test/teams/3/forms/12/submissions',
        ]);
    }

    public function test_an_administrator_chooses_a_form_and_links_it(): void
    {
        $process = $this->approvedProcess();

        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]).'?form=choose')
            ->assertOk()->assertSee('Started by a form')->assertSee('New client enquiry');

        $process = $this->linked($process);
        $this->assertSame('12', $process->start_form_id);
        $this->assertSame('New client enquiry', $process->start_form_title);
        $this->assertSame($this->owner->id, $process->start_form_linked_by);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && $r->url() === 'https://forms.example.test/api/connect/v1/process-start/forms/12');
        $this->assertTrue(BusinessProcessEvent::where('action', 'form_linked')->exists());

        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))
            ->assertOk()->assertSee('Each new copy of New client enquiry in Dot.Forms starts a run of this process.');
    }

    public function test_a_member_cannot_link_a_form(): void
    {
        $process = $this->approvedProcess();

        $this->actingAs($this->member)->post(route('business.processes.form', [$this->team, $process]), ['form_id' => '12'])->assertForbidden();
        $this->assertNull($process->fresh()->start_form_id);
    }

    public function test_dot_forms_refusing_the_link_is_shown_and_nothing_is_linked(): void
    {
        $process = $this->approvedProcess();
        $this->formsStatus = 403;

        $this->actingAs($this->owner)->post(route('business.processes.form', [$this->team, $process]), ['form_id' => '12'])
            ->assertSessionHasErrors(['form_id' => 'Dot.Forms says you cannot manage that form\'s copies, so it cannot start this process.']);
        $this->assertNull($process->fresh()->start_form_id);
    }

    public function test_a_copy_starts_one_run_that_shows_where_it_came_from(): void
    {
        $process = $this->linked();

        $this->report()->assertOk()->assertJson(['started' => 1, 'refused' => 0]);
        $this->report()->assertOk()->assertJson(['started' => 0]);

        $run = ProcessRun::sole();
        $this->assertSame($process->id, $run->process_id);
        $this->assertSame($this->owner->id, $run->started_by);
        $this->assertSame('New client enquiry', $run->source_label);
        $this->assertSame(2, $run->steps()->count());

        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))
            ->assertOk()->assertSee('Started by a new copy of the form New client enquiry in Dot.Forms.')
            ->assertSee('https://forms.example.test/teams/3/forms/12/submissions', false);

        $this->report(['submission' => '502'])->assertOk()->assertJson(['started' => 1]);
        $this->assertSame(2, ProcessRun::count());
    }

    public function test_a_link_to_somewhere_else_is_not_kept(): void
    {
        $this->linked();
        $this->report(['link' => 'https://evil.example.com/phish'])->assertOk();

        $this->assertNull(ProcessRun::sole()->source_url);
    }

    public function test_only_dot_forms_with_its_secret_may_report(): void
    {
        $this->linked();

        $this->report([], 'wrong-secret')->assertUnauthorized();
        $this->report([], self::SECRET, 'tasks')->assertUnauthorized();
        $this->report(['submission' => 'abc'])->assertStatus(422);
        $this->report(['company' => '00000000-0000-4000-8000-000000000000'])->assertNotFound();

        $this->assertSame(0, ProcessRun::count());
    }

    public function test_a_linker_who_may_no_longer_start_runs_starts_nothing_and_the_history_says_so(): void
    {
        $this->linked();
        $this->team->forceFill(['user_id' => $this->member->id])->save();
        $this->team->users()->detach($this->member);
        $this->team->users()->attach(User::factory()->create(), ['role' => 'member']);
        $this->owner->forceFill(['current_team_id' => null])->save();

        $this->report()->assertOk()->assertJson(['started' => 0, 'refused' => 1]);

        $this->assertSame(0, ProcessRun::count());
        $this->assertTrue(BusinessProcessEvent::where('action', 'form_start_refused')->exists());
    }

    public function test_switching_off_starts_nothing_and_keeps_the_link_and_the_runs(): void
    {
        $process = $this->linked();
        $this->report()->assertOk();

        config(['connect.form_starts' => false]);
        $this->report(['submission' => '502'])->assertNotFound();

        $this->assertSame(1, ProcessRun::count());
        $this->assertSame('12', $process->fresh()->start_form_id);
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))
            ->assertOk()->assertSee('Starting runs from forms is switched off for now');
    }

    public function test_stopping_the_form_tells_dot_forms_and_keeps_the_runs(): void
    {
        $process = $this->linked();
        $this->report()->assertOk();

        $this->actingAs($this->owner)->delete(route('business.processes.form.unlink', [$this->team, $process]))->assertRedirect();

        $this->assertNull($process->fresh()->start_form_id);
        $this->assertSame(1, ProcessRun::count());
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/process-start/forms/12'));
        $this->report(['submission' => '502'])->assertOk()->assertJson(['started' => 0]);
    }
}
