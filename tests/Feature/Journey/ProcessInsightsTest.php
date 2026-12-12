<?php

namespace Tests\Feature\Journey;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\InsightsFeature;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\ProcessInsights;
use App\Services\Processes\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business journey, Phase F: how each process runs, counted only from recorded runs, steps and holds. Fewer than three finished runs
 * shows nothing; a suggestion appears only when a pattern repeats, and names the runs behind it.
 */
class ProcessInsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $member;

    private Team $team;

    private BusinessProcess $process;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Northwind']);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        foreach (['manager', 'member'] as $role) {
            $this->{$role} = User::factory()->create(['current_team_id' => $this->team->id]);
            $this->team->users()->attach($this->{$role}, ['role' => $role]);
        }

        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), [
            'name' => 'Taking on a new client',
            'steps' => [
                ['title' => 'Send the welcome letter', 'role' => 'member', 'approval' => '0'],
                ['title' => 'Check the deposit arrived', 'role' => 'member', 'approval' => '0'],
                ['title' => 'Book the kick-off meeting', 'role' => 'member', 'approval' => '0'],
            ],
        ])->assertRedirect();
        $this->process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $this->process]))->assertRedirect();
        $this->process->refresh();
    }

    private function open(bool $insights = true): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_insights')->update(['state' => $insights ? 'available' : 'development']);
        app()->forgetInstance(JourneyDeskFeature::class);
        app()->forgetInstance(InsightsFeature::class);
    }

    /**
     * A finished run started on $start. Each step is due on day $due[i] after the start and done on day $done[i] (null = set aside).
     * Steps listed in $held were said to be blocked first, with the reason.
     *
     * @param  list<int>  $due
     * @param  list<?int>  $done
     * @param  array<int, string>  $held  step position => reason
     */
    private function finishedRun(Carbon $start, array $due, array $done, array $held = [], ?string $label = null): ProcessRun
    {
        $this->travelTo($start);
        $service = app(ProcessService::class);
        $run = $service->startRun($this->process->fresh(), $this->manager, $label, []);

        foreach ($held as $position => $reason) {
            $service->hold($run->steps()->where('position', $position)->firstOrFail(), $this->manager, ProcessRunStep::BLOCKED, $reason);
        }

        foreach ($run->steps()->get() as $i => $step) {
            $step->forceFill([
                'due_on' => $start->copy()->addDays($due[$i])->toDateString(),
                'done_at' => $done[$i] === null ? $start->copy()->addDay() : $start->copy()->addDays($done[$i])->setTime(12, 0),
                'done_by' => $this->manager->id,
                'outcome' => $done[$i] === null ? ProcessRunStep::NOT_APPLICABLE : null,
                'hold' => null, 'hold_reason' => null, 'held_by' => null, 'held_at' => null,
            ])->save();
        }
        $last = max(array_map(fn ($d) => $d ?? 1, $done));
        $run->forceFill(['status' => ProcessRun::DONE, 'completed_at' => $start->copy()->addDays($last)->setTime(12, 0)])->save();
        $this->travelBack();

        return $run;
    }

    private function insights(): array
    {
        return app(ProcessInsights::class)->process($this->process->fresh());
    }

    public function test_fewer_than_three_finished_runs_shows_no_figures(): void
    {
        $this->finishedRun(Carbon::parse('2026-11-02'), [1, 2, 3], [5, 6, 7]);
        $this->finishedRun(Carbon::parse('2026-11-09'), [1, 2, 3], [5, 6, 7]);

        $i = $this->insights();

        $this->assertFalse($i['enough']);
        $this->assertSame(2, $i['finished']);
        $this->assertNull($i['median_days']);
        $this->assertSame([], $i['suggestions']);
        $this->assertSame([], $i['steps']);
    }

    public function test_a_step_late_in_most_runs_is_suggested_with_the_runs_behind_it(): void
    {
        // Step 2 is due on day 2 and done on day 5 in three of four runs.
        $a = $this->finishedRun(Carbon::parse('2026-11-02'), [1, 2, 3], [1, 5, 5], label: 'Mokoena Builders');
        $b = $this->finishedRun(Carbon::parse('2026-11-09'), [1, 2, 3], [1, 5, 5]);
        $c = $this->finishedRun(Carbon::parse('2026-11-16'), [1, 2, 3], [1, 5, 5]);
        $this->finishedRun(Carbon::parse('2026-11-23'), [1, 2, 3], [1, 2, 3]);

        $i = $this->insights();

        $this->assertTrue($i['enough']);
        $this->assertSame(4, $i['counted']);
        $this->assertSame(1, $i['on_time']);
        $this->assertSame(3, $i['steps'][1]['late']);
        $this->assertSame(3, $i['steps'][2]['late'], 'Step 3 was done after its day too.');
        $late = collect($i['suggestions'])->first(fn ($s) => str_starts_with($s['text'], 'Step 2'));
        $this->assertSame('Step 2, check the deposit arrived, was late in 3 of the last 4 runs. Check who it is given to, or give it more days.', $late['text']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], array_map(fn ($r) => $r->id, $late['runs']));
    }

    public function test_one_late_step_is_not_a_pattern(): void
    {
        $this->finishedRun(Carbon::parse('2026-11-02'), [1, 2, 3], [1, 2, 9]);
        $this->finishedRun(Carbon::parse('2026-11-09'), [1, 2, 3], [1, 2, 3]);
        $this->finishedRun(Carbon::parse('2026-11-16'), [1, 2, 3], [1, 2, 3]);

        $i = $this->insights();

        $this->assertSame(1, $i['steps'][2]['late']);
        $this->assertSame([], array_filter($i['suggestions'], fn ($s) => str_contains($s['text'], 'was late')));
    }

    public function test_held_up_steps_are_counted_from_the_log_with_the_reasons_given(): void
    {
        $this->finishedRun(Carbon::parse('2026-11-02'), [1, 9, 9], [1, 3, 3], [2 => 'The client has not paid the deposit']);
        $this->finishedRun(Carbon::parse('2026-11-09'), [1, 9, 9], [1, 3, 3], [2 => 'Waiting for the bank to clear it']);
        $this->finishedRun(Carbon::parse('2026-11-16'), [1, 9, 9], [1, 3, 3]);

        $i = $this->insights();

        $this->assertSame(2, $i['steps'][1]['held']);
        $this->assertSame(0, $i['steps'][1]['late']);
        $held = collect($i['suggestions'])->first(fn ($s) => str_contains($s['text'], 'held up'));
        $this->assertStringContainsString('Step 2, check the deposit arrived, was held up as waiting or blocked in 2 of the last 3 runs.', $held['text']);
        $this->assertStringContainsString('“The client has not paid the deposit”', $held['text']);
        $this->assertSame(2, BusinessProcessEvent::where('action', 'step_blocked')->whereNotNull('detail->reason')->count(), 'The hold reason is kept on the event.');
    }

    public function test_a_step_set_aside_in_most_runs_is_suggested_for_the_next_version(): void
    {
        $this->finishedRun(Carbon::parse('2026-11-02'), [1, 2, 3], [1, 2, null]);
        $this->finishedRun(Carbon::parse('2026-11-09'), [1, 2, 3], [1, 2, null]);
        $this->finishedRun(Carbon::parse('2026-11-16'), [1, 2, 3], [1, 2, 3]);

        $i = $this->insights();

        $this->assertSame(2, $i['steps'][2]['set_aside']);
        $this->assertSame(3, $i['on_time'], 'A step set aside is not late.');
        $this->assertNotNull(collect($i['suggestions'])->first(fn ($s) => str_starts_with($s['text'], 'Step 3, book the kick-off meeting, was set aside as not needed in 2 of the last 3 runs.')));
    }

    public function test_runs_much_slower_than_their_step_dates_are_pointed_out(): void
    {
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            // Planned to the end of day 3 (4 days); every step done on time but the run closes on day 12.
            $run = $this->finishedRun(Carbon::parse($d), [1, 2, 3], [1, 2, 3]);
            $run->forceFill(['completed_at' => Carbon::parse($d)->addDays(12)])->save();
        }

        $i = $this->insights();

        $this->assertSame(12.0, $i['median_days']);
        $this->assertSame(4.0, $i['planned_days']);
        $this->assertNotNull(collect($i['suggestions'])->first(fn ($s) => $s['text'] === 'A run usually takes 12 days against 4 days planned in its step dates. Either the dates are too tight or the work waits between steps.'));
    }

    public function test_cancelled_and_open_runs_are_counted_apart_from_finished_ones(): void
    {
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->finishedRun(Carbon::parse($d), [1, 2, 3], [1, 2, 3]);
        }
        $service = app(ProcessService::class);
        $service->cancelRun($service->startRun($this->process->fresh(), $this->manager, null, []), $this->owner);
        $open = $service->startRun($this->process->fresh(), $this->manager, null, []);
        $open->steps()->where('position', 1)->update(['due_on' => today()->subDays(2)]);

        $i = $this->insights();

        $this->assertSame(3, $i['counted']);
        $this->assertSame(1, $i['cancelled']);
        $this->assertSame(1, $i['open']);
        $this->assertSame(1, $i['late_now']);
        $this->assertSame([], $i['suggestions']);
    }

    public function test_the_page_is_for_managers_up_and_behind_the_switch(): void
    {
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->finishedRun(Carbon::parse($d), [1, 2, 3], [1, 5, 5]);
        }
        $page = route('business.processes.insights', $this->team);

        $this->open(insights: false);
        $this->actingAs($this->owner)->get($page)->assertNotFound();
        $this->actingAs($this->owner)->get(route('business.processes', $this->team))->assertDontSee($page);

        $this->open();
        $this->actingAs($this->member)->get($page)->assertForbidden();
        $this->actingAs(User::factory()->create())->get($page)->assertNotFound();
        $this->actingAs($this->owner)->get(route('business.processes', $this->team))->assertSee($page);
        $this->actingAs($this->manager)->get($page)->assertOk()
            ->assertSee('Taking on a new client')
            ->assertSee('Step 2, check the deposit arrived, was late in 3 of the last 3 runs.')
            ->assertSee('data-step-table', false)
            ->assertSee(route('business.processes.run', [$this->team, ProcessRun::firstOrFail()]), false);
    }

    public function test_a_process_without_enough_runs_says_so_on_the_page(): void
    {
        $this->open();
        $this->finishedRun(Carbon::parse('2026-11-02'), [1, 2, 3], [1, 2, 3]);

        $this->actingAs($this->owner)->get(route('business.processes.insights', $this->team))->assertOk()
            ->assertSee('1 of 3 finished runs needed before there is enough to go on.')
            ->assertDontSee('data-step-table', false);
    }
}
