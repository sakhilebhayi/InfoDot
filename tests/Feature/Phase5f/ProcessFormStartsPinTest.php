<?php

namespace Tests\Feature\Phase5f;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\PlatformEntitlement;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessFormStarts;
use App\Services\Processes\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins ProcessFormStarts as it is today, so its methods can be split safely: the switch, the list
 * of forms and each way it comes back empty, every sentence link() can return, when Dot.Forms is told to stop reporting
 * a form and what is logged, and start() for each process linked to a copy, including each refusal, the kept link and
 * the copy reported twice at once.
 */
class ProcessFormStartsPinTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config([
            'connect.enabled' => true,
            'connect.form_starts' => true,
            'ecosystem.service_secrets.forms' => 'forms-pin-secret',
            'ecosystem.platforms.forms.url' => 'https://forms.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'forms', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);

        $this->formsAnswers(['*' => Http::response(['label' => 'New client enquiry', 'starts' => true])]);
    }

    /** @param  array<string, mixed>  $stubs */
    private function formsAnswers(array $stubs): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($stubs);
    }

    private function service(): ProcessFormStarts
    {
        return app(ProcessFormStarts::class);
    }

    private function approvedProcess(string $name = 'Answering a new client'): BusinessProcess
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => $name,
            'steps' => [['title' => 'Call them back', 'approval' => '0', 'due_days' => 1], ['title' => 'Send a quote', 'approval' => '0']],
        ])->assertRedirect();
        $process = BusinessProcess::latest('id')->firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    /** @param  array<string, mixed>  $over */
    private function copy(array $over = []): array
    {
        return $over + ['form' => '12', 'submission' => '501', 'form_title' => 'New client enquiry', 'link' => 'https://forms.example.test/teams/3/forms/12/submissions'];
    }

    private function linkTo(BusinessProcess $process, string $formId = '12'): BusinessProcess
    {
        $process->forceFill(['start_form_id' => $formId, 'start_form_title' => 'New client enquiry', 'start_form_linked_by' => $this->owner->id])->save();

        return $process->fresh();
    }

    public function test_is_on_needs_the_form_starts_switch_connect_and_the_starts_manage_scope(): void
    {
        $this->assertTrue($this->service()->isOn());
        $this->assertTrue($this->service()->isOnFor($this->team));

        config(['connect.form_starts' => false]);
        $this->assertFalse($this->service()->isOn());

        config(['connect.form_starts' => true, 'connect.enabled' => false]);
        $this->assertFalse($this->service()->isOn());

        config(['connect.enabled' => true, 'connect.connections.infodot.forms' => ['records.read']]);
        $this->assertFalse($this->service()->isOn());

        config(['connect.connections.infodot.forms' => ['starts.manage']]);
        PlatformEntitlement::query()->delete();
        $this->assertTrue($this->service()->isOn());
        $this->assertFalse($this->service()->isOnFor($this->team->fresh()));
    }

    public function test_forms_keeps_only_records_with_a_string_uuid_and_label_and_shortens_them(): void
    {
        $this->formsAnswers(['forms.example.test/api/connect/v1/records*' => Http::response(['records' => [
            ['uuid' => '12', 'label' => 'New client enquiry'],
            ['uuid' => 13, 'label' => 'Number id'],
            ['uuid' => '14'],
            'not an array',
            ['uuid' => str_repeat('a', 60), 'label' => str_repeat('b', 250)],
        ]])]);

        $forms = $this->service()->forms($this->owner, $this->team);

        $this->assertSame([['id' => '12', 'title' => 'New client enquiry'], ['id' => str_repeat('a', 40), 'title' => str_repeat('b', 200)]], $forms);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET'
            && $r->url() === 'https://forms.example.test/api/connect/v1/records?type=form&limit=50'
            && str_starts_with($r->header('Authorization')[0], 'Bearer '));
    }

    public function test_forms_is_an_empty_list_when_dot_forms_has_none(): void
    {
        $this->formsAnswers(['*' => Http::response(['records' => []])]);

        $this->assertSame([], $this->service()->forms($this->owner, $this->team));
    }

    public function test_forms_is_null_when_dot_forms_cannot_be_asked_or_answers_badly(): void
    {
        $this->formsAnswers(['*' => Http::response(['records' => 'nope'])]);
        $this->assertNull($this->service()->forms($this->owner, $this->team), 'records not a list');

        $this->formsAnswers(['*' => Http::response(['records' => []], 500)]);
        $this->assertNull($this->service()->forms($this->owner, $this->team), 'not successful');

        $this->formsAnswers(['*' => fn () => throw new ConnectionException('down')]);
        $this->assertNull($this->service()->forms($this->owner, $this->team), 'unreachable');

        $this->formsAnswers([]);
        config(['ecosystem.platforms.forms.url' => 'https://forms.elsewhere.test']);
        $this->assertNull($this->service()->forms($this->owner, $this->team), 'no trusted address');
        Http::assertNothingSent();
    }

    public function test_link_saves_the_form_records_the_event_and_returns_null(): void
    {
        $process = $this->approvedProcess();

        $this->assertNull($this->service()->link($process, $this->owner, '12'));

        $process->refresh();
        $this->assertSame(['12', 'New client enquiry', $this->owner->id], [$process->start_form_id, $process->start_form_title, $process->start_form_linked_by]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && $r->url() === 'https://forms.example.test/api/connect/v1/process-start/forms/12');
        $event = BusinessProcessEvent::where('action', 'form_linked')->sole();
        $this->assertSame([['form' => 'New client enquiry'], $this->owner->id, null], [$event->detail, $event->user_id, $event->run_id]);
    }

    public function test_link_names_the_form_a_form_without_a_label_and_shortens_a_long_one(): void
    {
        $process = $this->approvedProcess();

        $this->formsAnswers(['*' => Http::response(['starts' => true])]);
        $this->service()->link($process, $this->owner, '12');
        $this->assertSame('a form', $process->fresh()->start_form_title);

        $this->formsAnswers(['*' => Http::response(['label' => str_repeat('L', 300)])]);
        $this->service()->link($process->fresh(), $this->owner, '12');
        $this->assertSame(str_repeat('L', 200), $process->fresh()->start_form_title);
    }

    /**
     * The contract with Dot.Forms (decided 2026-12-12): its forms have number ids, its record list sends that number as text in
     * the field called "uuid", and its link endpoint accepts digits only. So InfoDot refuses anything else before asking.
     */
    public function test_link_refuses_an_id_that_is_not_digits_or_a_platform_without_a_trusted_address(): void
    {
        $process = $this->approvedProcess();
        $this->formsAnswers([]);

        foreach (['abc', '12a', '', '-1', '1.5'] as $id) {
            $this->assertSame('That form could not be linked. Choose it again from the list.', $this->service()->link($process, $this->owner, $id), "id '$id'");
        }

        // Owner decision 2026-12-12: an address InfoDot does not trust (or none) is not the person's mistake, so it says so plainly.
        config(['ecosystem.platforms.forms.url' => 'https://forms.elsewhere.test']);
        $this->assertSame('Dot.Forms is not connected here yet, so no form can be linked. Try again later.', $this->service()->link($process, $this->owner, '12'));

        Http::assertNothingSent();
        $this->assertNull($process->fresh()->start_form_id);
    }

    public function test_link_returns_the_sentence_for_each_refusal_and_links_nothing(): void
    {
        $process = $this->approvedProcess();
        $cases = [
            [fn () => throw new ConnectionException('down'), 'Dot.Forms could not be reached. Try again in a minute.'],
            [Http::response(['error' => 'no_access'], 403), 'Dot.Forms says you cannot manage that form\'s copies, so it cannot start this process.'],
            [Http::response(['error' => 'not_found'], 404), 'Dot.Forms does not have that form for this business any more.'],
            [Http::response(['error' => 'something_else'], 422), 'Dot.Forms did not link the form. Try again in a minute.'],
            [Http::response('', 500), 'Dot.Forms did not link the form. Try again in a minute.'],
            [Http::response(['error' => 'no_access'], 302), 'Dot.Forms says you cannot manage that form\'s copies, so it cannot start this process.'],
        ];

        foreach ($cases as $i => [$answer, $sentence]) {
            $this->formsAnswers(['*' => $answer]);
            $this->assertSame($sentence, $this->service()->link($process, $this->owner, '12'), "case $i");
        }

        $this->assertNull($process->fresh()->start_form_id);
        $this->assertSame(0, BusinessProcessEvent::where('action', 'form_linked')->count());
    }

    public function test_linking_a_different_form_tells_dot_forms_to_stop_reporting_the_old_one(): void
    {
        $process = $this->linkTo($this->approvedProcess(), '7');

        $this->assertNull($this->service()->link($process, $this->owner, '12'));

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === 'https://forms.example.test/api/connect/v1/process-start/forms/7');
        $this->assertSame('12', $process->fresh()->start_form_id);
    }

    public function test_linking_the_same_form_again_releases_nothing(): void
    {
        $process = $this->linkTo($this->approvedProcess(), '12');

        $this->service()->link($process, $this->owner, '12');

        Http::assertSentCount(1);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'DELETE');
    }

    public function test_an_old_form_another_process_still_uses_is_not_released(): void
    {
        $other = $this->linkTo($this->approvedProcess('Another process'), '7');
        $process = $this->linkTo($this->approvedProcess(), '7');

        $this->service()->link($process, $this->owner, '12');

        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'DELETE');
        $this->assertSame('7', $other->fresh()->start_form_id);
    }

    public function test_unlink_clears_the_form_tells_dot_forms_and_records_the_old_title(): void
    {
        $process = $this->linkTo($this->approvedProcess(), '12');

        $this->service()->unlink($process, $this->owner);

        $process->refresh();
        $this->assertSame([null, null, null], [$process->start_form_id, $process->start_form_title, $process->start_form_linked_by]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === 'https://forms.example.test/api/connect/v1/process-start/forms/12');
        $this->assertSame(['form' => 'New client enquiry'], BusinessProcessEvent::where('action', 'form_unlinked')->sole()->detail);
    }

    public function test_unlink_without_a_form_does_nothing(): void
    {
        $process = $this->approvedProcess();
        $this->formsAnswers([]);

        $this->service()->unlink($process, $this->owner);

        Http::assertNothingSent();
        $this->assertSame(0, BusinessProcessEvent::where('action', 'form_unlinked')->count());
    }

    public function test_unlink_while_switched_off_or_without_an_address_still_unlinks_but_tells_nobody(): void
    {
        $process = $this->linkTo($this->approvedProcess(), '12');
        $this->formsAnswers([]);
        config(['connect.form_starts' => false]);

        $this->service()->unlink($process, $this->owner);
        $this->assertNull($process->fresh()->start_form_id);

        config(['connect.form_starts' => true, 'ecosystem.platforms.forms.url' => 'https://forms.elsewhere.test']);
        $process = $this->linkTo($process->fresh(), '12');
        $this->service()->unlink($process, $this->owner);

        Http::assertNothingSent();
        $this->assertSame(2, BusinessProcessEvent::where('action', 'form_unlinked')->count());
    }

    public function test_a_failed_release_is_logged_but_a_404_or_an_outage_is_not(): void
    {
        $process = $this->approvedProcess();
        Log::spy();

        foreach ([Http::response('', 404), fn () => throw new ConnectionException('down')] as $answer) {
            $this->formsAnswers(['*' => $answer]);
            $this->service()->unlink($this->linkTo($process->fresh(), '12'), $this->owner);
        }
        Log::shouldNotHaveReceived('warning');

        $this->formsAnswers(['*' => Http::response('', 500)]);
        $this->service()->unlink($this->linkTo($process->fresh(), '12'), $this->owner);
        Log::shouldHaveReceived('warning')->with('Dot.Forms did not stop reporting a form.', ['process' => $process->id, 'status' => 500])->once();

        $this->assertSame(3, BusinessProcessEvent::where('action', 'form_unlinked')->count());
    }

    public function test_a_copy_starts_a_run_in_the_linkers_name_with_its_source_and_event(): void
    {
        $process = $this->linkTo($this->approvedProcess());
        $this->formsAnswers([]);

        $this->assertSame(['started' => 1, 'refused' => 0], $this->service()->start($this->team, $this->copy()));

        $run = ProcessRun::sole();
        $this->assertSame(
            ['Form copy 501', 'forms:submission:501:process:'.$process->id, 'New client enquiry', 'https://forms.example.test/teams/3/forms/12/submissions', $this->owner->id],
            [$run->label, $run->source, $run->source_label, $run->source_url, $run->started_by],
        );
        $event = BusinessProcessEvent::where('action', 'run_started_by_form')->sole();
        $this->assertSame([['form' => 'New client enquiry'], null, $run->id], [$event->detail, $event->user_id, $event->run_id]);

        $this->assertSame(['started' => 0, 'refused' => 0], $this->service()->start($this->team, $this->copy()), 'the same copy again');
        $this->assertSame(1, ProcessRun::count());
    }

    public function test_every_process_linked_to_the_form_starts_once_and_others_are_left(): void
    {
        $a = $this->linkTo($this->approvedProcess('First'), '12');
        $b = $this->linkTo($this->approvedProcess('Second'), '12');
        $this->linkTo($this->approvedProcess('Third'), '99');
        $this->formsAnswers([]);

        $this->assertSame(['started' => 2, 'refused' => 0], $this->service()->start($this->team, $this->copy()));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], ProcessRun::pluck('process_id')->all());

        $elsewhere = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->assertSame(['started' => 0, 'refused' => 0], $this->service()->start($elsewhere, $this->copy(['submission' => '900'])));
    }

    public function test_a_copy_with_no_linker_is_refused_and_the_history_says_why(): void
    {
        $process = $this->linkTo($this->approvedProcess());
        $process->forceFill(['start_form_linked_by' => null])->save();
        $this->formsAnswers([]);

        $this->assertSame(['started' => 0, 'refused' => 1], $this->service()->start($this->team, $this->copy()));

        $event = BusinessProcessEvent::where('action', 'form_start_refused')->sole();
        $this->assertSame(['form' => 'New client enquiry', 'why' => 'The person who linked the form can no longer start this process. Link the form again.'], $event->detail);
        $this->assertNull($event->user_id);
        $this->assertSame(0, ProcessRun::count());
    }

    public function test_a_linker_who_left_or_a_process_no_longer_in_use_is_refused(): void
    {
        $process = $this->linkTo($this->approvedProcess());
        $stranger = User::factory()->create();
        $process->forceFill(['start_form_linked_by' => $stranger->id])->save();
        $this->formsAnswers([]);

        $this->assertSame(['started' => 0, 'refused' => 1], $this->service()->start($this->team, $this->copy()));

        $process->forceFill(['start_form_linked_by' => $this->owner->id, 'current_version_id' => null])->save();
        $this->assertSame(['started' => 0, 'refused' => 1], $this->service()->start($this->team, $this->copy()));
        $this->assertSame(2, BusinessProcessEvent::where('action', 'form_start_refused')->count());
    }

    public function test_a_run_the_process_service_refuses_is_counted_with_its_first_message(): void
    {
        $this->linkTo($this->approvedProcess());
        $this->formsAnswers([]);
        $this->mock(ProcessService::class, fn ($mock) => $mock->shouldReceive('startRun')
            ->andThrow(ValidationException::withMessages(['assignees.0' => ['Choose the person first.', 'Second line.'], 'other' => 'Later.'])));

        $this->assertSame(['started' => 0, 'refused' => 1], $this->service()->start($this->team, $this->copy()));

        $this->assertSame(['form' => 'New client enquiry', 'why' => 'Choose the person first.'], BusinessProcessEvent::where('action', 'form_start_refused')->sole()->detail);
    }

    public function test_only_an_https_link_on_the_dot_forms_host_is_kept_and_it_is_shortened(): void
    {
        $this->linkTo($this->approvedProcess());
        $this->formsAnswers([]);
        $long = 'https://forms.example.test/'.str_repeat('p', 600);
        $cases = [
            '1' => [null, null],
            '2' => ['http://forms.example.test/x', null],
            '3' => ['https://evil.example.test/x', null],
            '4' => ['https://forms.example.test.evil.test/x', null],
            '5' => ['not a url', null],
            '6' => [$long, substr($long, 0, 500)],
            '7' => ['https://FORMS.example.test/x', null],
        ];

        foreach ($cases as $submission => [$link, $kept]) {
            $this->service()->start($this->team, $this->copy(['submission' => (string) $submission, 'link' => $link]));
            $this->assertSame($kept, ProcessRun::latest('id')->first()->source_url, "copy $submission");
        }
    }

    public function test_no_link_is_kept_when_dot_forms_has_no_trusted_address(): void
    {
        $this->linkTo($this->approvedProcess());
        $this->formsAnswers([]);
        config(['ecosystem.platforms.forms.url' => 'https://forms.elsewhere.test']);

        $this->service()->start($this->team, $this->copy(['link' => 'https://forms.elsewhere.test/x']));

        $this->assertNull(ProcessRun::sole()->source_url);
    }

    public function test_a_copy_reported_twice_at_once_drops_the_second_run_and_its_steps(): void
    {
        $process = $this->linkTo($this->approvedProcess());
        $this->formsAnswers([]);
        $source = 'forms:submission:501:process:'.$process->id;
        Event::listen('eloquent.updating: '.ProcessRun::class, function (ProcessRun $run) use ($source) {
            if ($run->source === $source && ! DB::table('process_runs')->where('source', $source)->exists()) {
                DB::table('process_runs')->insert([
                    'uuid' => (string) Str::uuid(), 'team_id' => $run->team_id, 'process_id' => $run->process_id, 'version_id' => $run->version_id,
                    'status' => ProcessRun::OPEN, 'started_by' => $run->started_by, 'source' => $source, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->assertSame(['started' => 0, 'refused' => 0], $this->service()->start($this->team, $this->copy()));

        $this->assertSame(1, ProcessRun::count(), 'only the other report\'s run is left');
        $this->assertSame(0, DB::table('process_run_steps')->count(), 'the dropped run took its steps with it');
        $this->assertSame(0, BusinessProcessEvent::where('action', 'run_started_by_form')->count());
        $this->assertSame(1, BusinessProcessEvent::where('action', 'run_started')->count(), 'the run_started event of the dropped run stays');
    }

    public function test_the_platform_and_source_prefix_are_fixed(): void
    {
        $this->assertSame(['forms', 'forms:submission:'], [ProcessFormStarts::PLATFORM, ProcessFormStarts::SOURCE_PREFIX]);
    }
}
