<?php

namespace Tests\Feature\Phase5h;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\ProcessInsights;
use App\Services\Processes\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Refactoring Phase 5h: pins what App\Services\Journey\ProcessInsights returns today (for, process and dayWords), every branch of the
 * long process() method with its thresholds, wording, ordering and caps, so the method can be split without changing behaviour.
 */
class ProcessInsightsPinTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private Team $team;

    private BusinessProcess $process;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Northwind']);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->manager = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->manager, ['role' => 'manager']);

        $this->process = $this->approvedProcess('Taking on a new client');
    }

    private function approvedProcess(string $name, ?Team $team = null, ?User $owner = null, ?User $manager = null): BusinessProcess
    {
        $team ??= $this->team;
        $owner ??= $this->owner;
        $manager ??= $this->manager;
        $this->actingAs($manager)->post(route('business.processes.store', $team), [
            'name' => $name,
            'steps' => [
                ['title' => 'Send the welcome letter', 'role' => 'member', 'approval' => '0'],
                ['title' => 'Check the deposit arrived', 'role' => 'member', 'approval' => '0'],
                ['title' => 'Book the kick-off meeting', 'role' => 'member', 'approval' => '0'],
            ],
        ])->assertRedirect();
        $process = BusinessProcess::where('team_id', $team->id)->where('name', $name)->firstOrFail();
        $this->actingAs($owner)->post(route('business.processes.draft.approve', [$team, $process]))->assertRedirect();

        return $process->fresh();
    }

    /**
     * A finished run started at $start (created_at). $due holds day offsets per step (null = no due day). $done holds, per step, a day
     * offset (done at 12:00 that day), an absolute date and time, 'aside' (set aside as not applicable) or null (never done).
     *
     * @param  list<?int>  $due
     * @param  list<int|string|null>  $done
     */
    private function finished(string $start, array $due = [1, 2, 3], array $done = [1, 2, 3], ?string $completed = null, ?BusinessProcess $process = null, string $status = ProcessRun::DONE): ProcessRun
    {
        $at = Carbon::parse($start);
        $this->travelTo($at);
        $run = app(ProcessService::class)->startRun(($process ?? $this->process)->fresh(), $this->manager, null, []);

        foreach ($run->steps()->orderBy('position')->get() as $i => $step) {
            $d = $done[$i] ?? null;
            $aside = $d === 'aside';
            $doneAt = match (true) {
                $aside => $at->copy()->addDay(),
                $d === null => null,
                is_int($d) => $at->copy()->addDays($d)->setTime(12, 0),
                default => Carbon::parse((string) $d),
            };
            $step->forceFill([
                'due_on' => $due[$i] === null ? null : $at->copy()->addDays($due[$i])->toDateString(),
                'done_at' => $doneAt,
                'done_by' => $doneAt === null ? null : $this->manager->id,
                'outcome' => $aside ? ProcessRunStep::NOT_APPLICABLE : null,
                'hold' => null, 'hold_reason' => null, 'held_by' => null, 'held_at' => null,
            ])->save();
        }

        $run->forceFill(['status' => $status, 'completed_at' => $completed === null ? $at->copy()->addDays(3)->setTime(12, 0) : Carbon::parse($completed)])->save();
        $this->travelBack();

        return $run->fresh();
    }

    private function holdEvent(ProcessRun $run, ?int $step, string $reason = '', string $action = 'step_blocked'): void
    {
        $detail = ['reason' => $reason];
        if ($step !== null) {
            $detail['step'] = $step;
        }
        BusinessProcessEvent::record($this->process, $this->manager, $action, $detail, $run);
    }

    /** @return array<string, mixed> */
    private function insights(?BusinessProcess $process = null): array
    {
        return app(ProcessInsights::class)->process(($process ?? $this->process)->fresh());
    }

    /** @param  array<string, mixed>  $i */
    private function texts(array $i): array
    {
        return array_column($i['suggestions'], 'text');
    }

    /** @param  list<ProcessRun>  $runs */
    private function ids(array $runs): array
    {
        return array_map(fn (ProcessRun $r) => $r->id, $runs);
    }

    public function test_the_constants_are_pinned(): void
    {
        $this->assertSame(3, ProcessInsights::MIN_RUNS);
        $this->assertSame(20, ProcessInsights::WINDOW);
    }

    public function test_below_three_finished_runs_only_the_base_shape_comes_back_with_real_open_counts(): void
    {
        $this->finished('2026-11-02');
        $this->finished('2026-11-09');
        $service = app(ProcessService::class);
        $this->travelTo(Carbon::parse('2026-11-10 09:00'));
        $service->cancelRun($service->startRun($this->process->fresh(), $this->manager, null, []), $this->owner);
        $open = $service->startRun($this->process->fresh(), $this->manager, null, []);
        $open->steps()->where('position', 1)->update(['due_on' => '2026-11-09']);

        $i = $this->insights();

        $this->assertSame(['process', 'finished', 'enough', 'counted', 'median_days', 'planned_days', 'on_time', 'cancelled', 'open', 'late_now', 'steps', 'suggestions'], array_keys($i));
        $this->assertSame($this->process->id, $i['process']->id);
        $this->assertSame(2, $i['finished']);
        $this->assertFalse($i['enough']);
        $this->assertSame(0, $i['counted']);
        $this->assertNull($i['median_days']);
        $this->assertNull($i['planned_days']);
        $this->assertSame(0, $i['on_time']);
        $this->assertSame(0, $i['cancelled'], 'Below the minimum the cancelled run is not counted at all.');
        $this->assertSame(1, $i['open']);
        $this->assertSame(1, $i['late_now']);
        $this->assertSame([], $i['steps']);
        $this->assertSame([], $i['suggestions']);
    }

    public function test_a_process_with_no_runs_at_all(): void
    {
        $i = $this->insights();

        $this->assertSame(0, $i['finished']);
        $this->assertFalse($i['enough']);
        $this->assertSame(0, $i['open']);
        $this->assertSame(0, $i['late_now']);
        $this->assertSame([], $i['steps']);
        $this->assertSame([], $i['suggestions']);
    }

    public function test_a_done_run_without_a_completed_at_is_not_counted_as_finished(): void
    {
        $this->finished('2026-11-02');
        $this->finished('2026-11-09');
        $this->finished('2026-11-16')->forceFill(['completed_at' => null])->save();

        $i = $this->insights();

        $this->assertSame(2, $i['finished']);
        $this->assertFalse($i['enough']);
    }

    public function test_exactly_three_finished_runs_is_enough_and_fills_every_figure(): void
    {
        $this->finished('2026-11-02');
        $this->finished('2026-11-09');
        $this->finished('2026-11-16');

        $i = $this->insights();

        $this->assertSame(3, $i['finished']);
        $this->assertTrue($i['enough']);
        $this->assertSame(3, $i['counted']);
        $this->assertSame(3.5, $i['median_days']);
        $this->assertSame(4.0, $i['planned_days']);
        $this->assertSame(3, $i['on_time']);
        $this->assertSame(0, $i['cancelled']);
        $this->assertSame(0, $i['open']);
        $this->assertSame(0, $i['late_now']);
        $this->assertSame([], $i['suggestions']);
        $this->assertSame([
            ['position' => 1, 'title' => 'Send the welcome letter', 'late' => 0, 'held' => 0, 'set_aside' => 0, 'reasons' => []],
            ['position' => 2, 'title' => 'Check the deposit arrived', 'late' => 0, 'held' => 0, 'set_aside' => 0, 'reasons' => []],
            ['position' => 3, 'title' => 'Book the kick-off meeting', 'late' => 0, 'held' => 0, 'set_aside' => 0, 'reasons' => []],
        ], $i['steps']);
    }

    public function test_late_now_counts_open_steps_due_before_today_only(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 09:00'));
        $service = app(ProcessService::class);
        $a = $service->startRun($this->process->fresh(), $this->manager, null, []);
        $a->steps()->where('position', 1)->update(['due_on' => '2026-12-09']);
        $a->steps()->where('position', 2)->update(['due_on' => '2026-12-10']);
        $a->steps()->where('position', 3)->update(['due_on' => '2026-12-01', 'done_at' => '2026-12-05 10:00:00']);
        $b = $service->startRun($this->process->fresh(), $this->manager, null, []);
        $b->steps()->where('position', 1)->update(['due_on' => '2026-11-30']);
        $b->steps()->where('position', 2)->update(['due_on' => null]);

        $i = $this->insights();

        $this->assertSame(2, $i['open']);
        $this->assertSame(2, $i['late_now'], 'Due yesterday and due last month count; due today, done, and undated do not.');
    }

    public function test_only_the_twenty_most_recent_finished_runs_are_counted_with_ties_broken_by_id(): void
    {
        // All 21 finish at the same moment, so the run with the lowest id falls outside the window.
        $first = $this->finished('2026-01-05', done: [9, 2, 3], completed: '2026-12-01 12:00:00');
        $this->holdEvent($first, 2, 'Outside the window');
        $this->holdEvent($first, 2, 'Outside the window again');
        for ($n = 1; $n <= 20; $n++) {
            $this->finished(Carbon::parse('2026-01-05')->addDays($n * 7)->toDateString(), completed: '2026-12-01 12:00:00');
        }

        $i = $this->insights();

        $this->assertSame(21, $i['finished']);
        $this->assertSame(20, $i['counted']);
        $this->assertSame(20, $i['on_time']);
        $this->assertSame(0, $i['steps'][0]['late']);
        $this->assertSame(0, $i['steps'][1]['held']);
        $this->assertSame([], $i['steps'][1]['reasons']);
    }

    public function test_a_step_done_by_the_end_of_its_due_day_is_on_time_and_one_second_later_is_late(): void
    {
        $this->finished('2026-11-02', done: [1, '2026-11-04 23:59:59', 3]);
        $this->finished('2026-11-09', done: [1, '2026-11-12 00:00:00', 3]);
        $this->finished('2026-11-16', done: [1, '2026-11-19 00:00:00', 3]);

        $i = $this->insights();

        $this->assertSame(2, $i['steps'][1]['late']);
        $this->assertSame(1, $i['on_time']);
    }

    public function test_a_step_with_no_due_day_or_never_done_is_never_late(): void
    {
        $this->finished('2026-11-02', due: [null, 2, 3], done: [30, null, 3]);
        $this->finished('2026-11-09', due: [null, 2, 3], done: [30, null, 3]);
        $this->finished('2026-11-16', due: [null, 2, 3], done: [30, null, 3]);

        $i = $this->insights();

        $this->assertSame(0, $i['steps'][0]['late']);
        $this->assertSame(0, $i['steps'][1]['late']);
        $this->assertSame(3, $i['on_time']);
        $this->assertSame([], $this->texts($i));
    }

    public function test_a_set_aside_step_done_after_its_due_day_counts_as_set_aside_and_not_late(): void
    {
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            // Due on day 0, set aside on day 1: after the due day, yet set aside wins.
            $this->finished($d, due: [0, 2, 3], done: ['aside', 2, 3]);
        }

        $i = $this->insights();

        $this->assertSame(0, $i['steps'][0]['late']);
        $this->assertSame(3, $i['steps'][0]['set_aside']);
        $this->assertSame(3, $i['on_time']);
    }

    public function test_a_late_step_is_suggested_at_two_of_four_runs_with_its_exact_wording_and_newest_runs_first(): void
    {
        $a = $this->finished('2026-11-02', done: [1, 5, 3]);
        $b = $this->finished('2026-11-09', done: [1, 5, 3]);
        $this->finished('2026-11-16');
        $this->finished('2026-11-23');

        $i = $this->insights();

        $this->assertSame(['Step 2, check the deposit arrived, was late in 2 of the last 4 runs. Check who it is given to, or give it more days.'], $this->texts($i));
        $this->assertSame([$b->id, $a->id], $this->ids($i['suggestions'][0]['runs']));
        $this->assertSame(2, $i['on_time']);
    }

    public function test_a_late_step_at_two_of_five_runs_is_counted_but_not_suggested(): void
    {
        $this->finished('2026-11-02', done: [1, 5, 3]);
        $this->finished('2026-11-09', done: [1, 5, 3]);
        $this->finished('2026-11-16');
        $this->finished('2026-11-23');
        $this->finished('2026-11-30');

        $i = $this->insights();

        $this->assertSame(2, $i['steps'][1]['late']);
        $this->assertSame([], $this->texts($i));
    }

    public function test_a_late_step_at_exactly_half_of_six_runs_is_suggested(): void
    {
        foreach (['2026-10-05', '2026-10-12', '2026-10-19'] as $d) {
            $this->finished($d, done: [1, 5, 3]);
        }
        foreach (['2026-10-26', '2026-11-02', '2026-11-09'] as $d) {
            $this->finished($d);
        }

        $i = $this->insights();

        $this->assertSame(['Step 2, check the deposit arrived, was late in 3 of the last 6 runs. Check who it is given to, or give it more days.'], $this->texts($i));
    }

    public function test_one_late_step_in_three_runs_is_not_a_pattern(): void
    {
        $this->finished('2026-11-02', done: [1, 5, 3]);
        $this->finished('2026-11-09');
        $this->finished('2026-11-16');

        $i = $this->insights();

        $this->assertSame(1, $i['steps'][1]['late']);
        $this->assertSame([], $this->texts($i));
    }

    public function test_a_set_aside_step_is_suggested_at_two_of_four_and_not_at_two_of_five(): void
    {
        $this->finished('2026-11-02', done: [1, 2, 'aside']);
        $this->finished('2026-11-09', done: [1, 2, 'aside']);
        $this->finished('2026-11-16');
        $this->finished('2026-11-23');

        $i = $this->insights();

        $this->assertSame(['Step 3, book the kick-off meeting, was set aside as not needed in 2 of the last 4 runs. If it is rarely needed, a new version could leave it out or make it optional.'], $this->texts($i));

        $this->finished('2026-11-30');

        $again = $this->insights();
        $this->assertSame(2, $again['steps'][2]['set_aside']);
        $this->assertSame([], $this->texts($again));
    }

    public function test_a_held_step_is_suggested_at_two_runs_whatever_the_number_counted_with_reasons_newest_first(): void
    {
        $a = $this->finished('2026-11-02');
        $b = $this->finished('2026-11-09');
        foreach (['2026-11-16', '2026-11-23', '2026-11-30'] as $d) {
            $this->finished($d);
        }
        $this->holdEvent($a, 2, 'The client has not paid');
        $this->holdEvent($b, 2, 'Waiting for the bank', 'step_waiting');

        $i = $this->insights();

        $this->assertSame(2, $i['steps'][1]['held']);
        $this->assertSame(['Waiting for the bank', 'The client has not paid'], $i['steps'][1]['reasons']);
        $this->assertSame(['Step 2, check the deposit arrived, was held up as waiting or blocked in 2 of the last 5 runs. Reasons given: “Waiting for the bank”; “The client has not paid”. Check what it needs before it starts.'], $this->texts($i));
        $this->assertSame([$b->id, $a->id], $this->ids($i['suggestions'][0]['runs']));
    }

    public function test_one_held_run_is_not_suggested_and_two_holds_in_the_same_run_count_once(): void
    {
        $a = $this->finished('2026-11-02');
        $this->finished('2026-11-09');
        $this->finished('2026-11-16');
        $this->holdEvent($a, 1, 'First');
        $this->holdEvent($a, 1, 'Second', 'step_waiting');

        $i = $this->insights();

        $this->assertSame(1, $i['steps'][0]['held']);
        $this->assertSame(['Second', 'First'], $i['steps'][0]['reasons']);
        $this->assertSame([], $this->texts($i));
    }

    public function test_a_held_suggestion_without_reasons_leaves_the_reasons_sentence_out(): void
    {
        $a = $this->finished('2026-11-02');
        $b = $this->finished('2026-11-09');
        $this->finished('2026-11-16');
        $this->holdEvent($a, 3, '   ');
        $this->holdEvent($b, 3);

        $i = $this->insights();

        $this->assertSame([], $i['steps'][2]['reasons']);
        $this->assertSame(['Step 3, book the kick-off meeting, was held up as waiting or blocked in 2 of the last 3 runs. Check what it needs before it starts.'], $this->texts($i));
    }

    public function test_reasons_are_trimmed_deduplicated_and_capped_at_two(): void
    {
        $a = $this->finished('2026-11-02');
        $b = $this->finished('2026-11-09');
        $c = $this->finished('2026-11-16');
        // Read newest event first: "  Third  ", "Second", "Second", "First".
        $this->holdEvent($a, 1, 'First');
        $this->holdEvent($b, 1, 'Second');
        $this->holdEvent($c, 1, 'Second');
        $this->holdEvent($c, 1, '  Third  ');

        $i = $this->insights();

        $this->assertSame(3, $i['steps'][0]['held']);
        $this->assertSame(['Third', 'Second'], $i['steps'][0]['reasons']);
    }

    public function test_hold_events_for_an_unknown_step_or_another_action_are_ignored(): void
    {
        $a = $this->finished('2026-11-02');
        $b = $this->finished('2026-11-09');
        $this->finished('2026-11-16');
        foreach ([$a, $b] as $run) {
            $this->holdEvent($run, null, 'No step given');
            $this->holdEvent($run, 9, 'No such step');
            $this->holdEvent($run, 1, 'Not a hold', 'step_done');
        }

        $i = $this->insights();

        foreach ($i['steps'] as $s) {
            $this->assertSame(0, $s['held']);
            $this->assertSame([], $s['reasons']);
        }
        $this->assertSame([], $this->texts($i));
    }

    public function test_a_slow_run_is_pointed_out_at_one_and_a_half_times_planned_and_two_days_more(): void
    {
        // Planned to the end of day 3 (4 days), each run closes on day 6.
        $runs = [];
        foreach (['2026-10-05', '2026-10-12', '2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09'] as $d) {
            $runs[] = $this->finished($d, completed: Carbon::parse($d)->addDays(6)->toDateTimeString());
        }

        $i = $this->insights();

        $this->assertSame(6.0, $i['median_days']);
        $this->assertSame(4.0, $i['planned_days']);
        $this->assertSame(['A run usually takes 6 days against 4 days planned in its step dates. Either the dates are too tight or the work waits between steps.'], $this->texts($i));
        $this->assertSame($this->ids(array_slice(array_reverse($runs), 0, 5)), $this->ids($i['suggestions'][0]['runs']), 'The five newest runs.');
    }

    public function test_a_run_just_under_one_and_a_half_times_planned_is_not_pointed_out(): void
    {
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->finished($d, completed: Carbon::parse($d)->addDays(5)->addHours(21)->addMinutes(36)->toDateTimeString());
        }

        $i = $this->insights();

        $this->assertSame(5.9, $i['median_days']);
        $this->assertSame([], $this->texts($i));
    }

    public function test_a_slow_run_needs_two_days_more_than_planned(): void
    {
        // Planned to the end of day 1 (2 days); 3.5 days is 1.75 times but only 1.5 days more.
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->finished($d, due: [0, 1, 1], done: [0, 1, 1], completed: Carbon::parse($d)->addDays(3)->addHours(12)->toDateTimeString());
        }

        $i = $this->insights();
        $this->assertSame(3.5, $i['median_days']);
        $this->assertSame(2.0, $i['planned_days']);
        $this->assertSame([], $this->texts($i));
    }

    public function test_a_run_two_days_over_but_under_the_ratio_is_not_pointed_out(): void
    {
        // Planned to the end of day 9 (10 days); 12 days is two more but only 1.2 times.
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->finished($d, due: [1, 2, 9], done: [1, 2, 9], completed: Carbon::parse($d)->addDays(12)->toDateTimeString());
        }

        $i = $this->insights();

        $this->assertSame(12.0, $i['median_days']);
        $this->assertSame(10.0, $i['planned_days']);
        $this->assertSame([], $this->texts($i));
    }

    public function test_runs_with_no_due_dates_have_no_planned_days_and_no_slow_run_suggestion(): void
    {
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->finished($d, due: [null, null, null], completed: Carbon::parse($d)->addDays(30)->toDateTimeString());
        }

        $i = $this->insights();

        $this->assertSame(30.0, $i['median_days']);
        $this->assertNull($i['planned_days']);
        $this->assertSame([], $this->texts($i));
    }

    public function test_the_median_of_an_even_count_is_the_mean_of_the_middle_two_and_rounds_to_one_decimal(): void
    {
        foreach (['2026-10-26' => 2, '2026-11-02' => 4, '2026-11-09' => 7, '2026-11-16' => 8] as $d => $days) {
            $this->finished($d, completed: Carbon::parse($d)->addDays($days)->toDateTimeString());
        }

        $this->assertSame(5.5, $this->insights()['median_days']);
    }

    public function test_the_median_rounds_half_up_to_one_decimal(): void
    {
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->finished($d, completed: Carbon::parse($d)->addDay()->addHours(6)->toDateTimeString());
        }

        $this->assertSame(1.3, $this->insights()['median_days']);
    }

    public function test_a_run_completed_before_it_was_created_counts_as_zero_days(): void
    {
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->finished($d, completed: Carbon::parse($d)->subDays(2)->toDateTimeString());
        }

        $this->assertSame(0.0, $this->insights()['median_days']);
    }

    public function test_suggestions_run_by_step_then_late_held_set_aside_with_the_slow_run_last_and_runs_capped_at_five(): void
    {
        // Step 1 late in all six; step 2 held in two; step 3 set aside in all six; every run closes on day 20.
        $runs = [];
        foreach (['2026-10-05', '2026-10-12', '2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09'] as $d) {
            $runs[] = $this->finished($d, done: [5, 2, 'aside'], completed: Carbon::parse($d)->addDays(20)->toDateTimeString());
        }
        $this->holdEvent($runs[0], 2, 'Bank');
        $this->holdEvent($runs[1], 2, 'Bank');
        $this->holdEvent($runs[1], 1, 'Client');
        $this->holdEvent($runs[2], 1, 'Client');

        $i = $this->insights();

        $this->assertSame([
            'Step 1, send the welcome letter, was late in 6 of the last 6 runs. Check who it is given to, or give it more days.',
            'Step 1, send the welcome letter, was held up as waiting or blocked in 2 of the last 6 runs. Reasons given: “Client”. Check what it needs before it starts.',
            'Step 2, check the deposit arrived, was held up as waiting or blocked in 2 of the last 6 runs. Reasons given: “Bank”. Check what it needs before it starts.',
            'Step 3, book the kick-off meeting, was set aside as not needed in 6 of the last 6 runs. If it is rarely needed, a new version could leave it out or make it optional.',
            'A run usually takes 20 days against 4 days planned in its step dates. Either the dates are too tight or the work waits between steps.',
        ], $this->texts($i));
        $this->assertSame(['text', 'runs'], array_keys($i['suggestions'][0]));
        $this->assertCount(5, $i['suggestions'][0]['runs']);
        $this->assertSame($this->ids(array_slice(array_reverse($runs), 0, 5)), $this->ids($i['suggestions'][0]['runs']));
        $this->assertCount(5, $i['suggestions'][3]['runs']);
        $this->assertSame(0, $i['on_time'], 'Step 1 is late in every run.');
    }

    public function test_a_step_title_comes_from_the_newest_run_and_an_abbreviation_keeps_its_capitals(): void
    {
        $old = $this->finished('2026-11-02', done: [1, 5, 3]);
        $old->steps()->where('position', 2)->update(['title' => 'An older title']);
        $this->finished('2026-11-09', done: [1, 5, 3]);
        $newest = $this->finished('2026-11-16');
        $newest->steps()->where('position', 2)->update(['title' => 'VAT return filed']);

        $i = $this->insights();

        $this->assertSame('VAT return filed', $i['steps'][1]['title']);
        $this->assertSame(['Step 2, VAT return filed, was late in 2 of the last 3 runs. Check who it is given to, or give it more days.'], $this->texts($i));
    }

    public function test_steps_are_listed_by_position_even_when_a_run_has_extra_steps(): void
    {
        $this->finished('2026-11-02');
        $this->finished('2026-11-09');
        $newest = $this->finished('2026-11-16');
        ProcessRunStep::create(['run_id' => $newest->id, 'position' => 7, 'title' => 'Extra step', 'done_at' => '2026-11-17 10:00:00']);
        ProcessRunStep::where('run_id', $newest->id)->where('position', 1)->update(['position' => 5]);

        $i = $this->insights();

        $this->assertSame([1, 2, 3, 5, 7], array_column($i['steps'], 'position'));
        $this->assertSame(['position', 'title', 'late', 'held', 'set_aside', 'reasons'], array_keys($i['steps'][0]));
    }

    public function test_cancelled_runs_count_only_from_the_start_of_the_oldest_counted_run(): void
    {
        $service = app(ProcessService::class);
        $this->travelTo(Carbon::parse('2026-11-01 23:59:59'));
        $service->cancelRun($service->startRun($this->process->fresh(), $this->manager, null, []), $this->owner);
        $this->travelBack();
        $this->finished('2026-11-02');
        $this->travelTo(Carbon::parse('2026-11-02 00:00:00'));
        $service->cancelRun($service->startRun($this->process->fresh(), $this->manager, null, []), $this->owner);
        $this->travelTo(Carbon::parse('2026-12-01 09:00'));
        $service->cancelRun($service->startRun($this->process->fresh(), $this->manager, null, []), $this->owner);
        $this->travelBack();
        $this->finished('2026-11-09');
        $this->finished('2026-11-16');

        $i = $this->insights();

        $this->assertSame(2, $i['cancelled'], 'The run cancelled a second before the oldest counted run is left out.');
        $this->assertSame(3, $i['counted']);
    }

    public function test_day_words(): void
    {
        $words = app(ProcessInsights::class);

        $this->assertSame('no dates', $words->dayWords(null));
        $this->assertSame('less than a day', $words->dayWords(0.0));
        $this->assertSame('less than a day', $words->dayWords(0.99));
        $this->assertSame('1 day', $words->dayWords(1.0));
        $this->assertSame('1 day', $words->dayWords(1.4));
        $this->assertSame('2 days', $words->dayWords(1.5));
        $this->assertSame('2 days', $words->dayWords(2.0));
        $this->assertSame('12 days', $words->dayWords(12.4));
    }

    public function test_for_a_team_with_no_processes_is_empty(): void
    {
        $other = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => true]);

        $this->assertSame([], app(ProcessInsights::class)->for($other, $this->owner));
    }

    public function test_for_leaves_out_retired_unapproved_and_other_teams_processes_and_ranks_the_rest(): void
    {
        // Name order: Alpha, Bravo, Charlie, Delta, Echo, Taking on a new client.
        $alpha = $this->approvedProcess('Alpha');
        $bravo = $this->approvedProcess('Bravo');
        $charlie = $this->approvedProcess('Charlie');
        $delta = $this->approvedProcess('Delta');
        $delta->forceFill(['status' => BusinessProcess::RETIRED])->save();
        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), [
            'name' => 'Echo', 'steps' => [['title' => 'Only a draft', 'role' => 'member', 'approval' => '0']],
        ])->assertRedirect();
        $otherOwner = User::factory()->create();
        $otherTeam = Team::factory()->create(['user_id' => $otherOwner->id, 'personal_team' => false]);
        $otherOwner->forceFill(['current_team_id' => $otherTeam->id])->save();
        $otherTeam->users()->attach($this->manager, ['role' => 'manager']);
        $this->approvedProcess('Other team process', $otherTeam, $otherOwner, $this->manager);

        // Charlie: enough, one suggestion (step 2 late in 2 of 3). Bravo: enough, none, 4 finished. Taking on: enough, none, 3 finished.
        // Alpha: one finished, not enough.
        foreach (['2026-11-02', '2026-11-09'] as $d) {
            $this->finished($d, done: [1, 5, 3], process: $charlie);
        }
        $this->finished('2026-11-16', process: $charlie);
        foreach (['2026-11-02', '2026-11-09', '2026-11-16', '2026-11-23'] as $d) {
            $this->finished($d, process: $bravo);
        }
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->finished($d);
        }
        $this->finished('2026-11-02', process: $alpha);

        $all = app(ProcessInsights::class)->for($this->team->fresh(), $this->owner);

        $this->assertSame(['Charlie', 'Bravo', 'Taking on a new client', 'Alpha'], array_map(fn (array $i) => $i['process']->name, $all));
        $this->assertSame(array_keys($this->insights()), array_keys($all[0]));
    }

    public function test_for_keeps_name_order_between_processes_that_tie(): void
    {
        $this->approvedProcess('Zulu');
        $this->approvedProcess('Alpha');

        $all = app(ProcessInsights::class)->for($this->team->fresh(), $this->owner);

        $this->assertSame(['Alpha', 'Taking on a new client', 'Zulu'], array_map(fn (array $i) => $i['process']->name, $all));
    }

    public function test_nothing_is_cached_between_calls(): void
    {
        $this->finished('2026-11-02');
        $this->finished('2026-11-09');
        $service = app(ProcessInsights::class);

        $this->assertFalse($service->process($this->process->fresh())['enough']);

        $this->finished('2026-11-16');

        $this->assertTrue($service->process($this->process->fresh())['enough']);
    }
}
