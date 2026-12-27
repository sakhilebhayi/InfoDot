<?php

namespace App\Http\Controllers;

use App\Models\BusinessProcess;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessAccess;
use App\Services\Week\Repeats;
use App\Services\Week\WeekFeature;
use App\Services\Week\WeeklyReview;
use App\Support\Processes\Rhythm;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Guided onboarding G4: say how often a process comes round, start or skip the one that is due, and close the week's review. */
class WeekController extends Controller
{
    public function __construct(private ProcessAccess $access, private Repeats $repeats) {}

    public function repeat(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $user = $this->member($request, $team, $process);
        abort_unless($this->access->approves($user, $team), 403);

        $today = Rhythm::today();
        $data = $request->validate([
            'repeats' => ['nullable', Rule::in(array_keys(Rhythm::LABELS))],
            'next_on' => ['nullable', 'required_with:repeats', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addMonthsNoOverflow(13)->toDateString()],
            'starts' => ['nullable', 'boolean'],
        ], ['next_on.*' => 'Choose the next date: today or later, within thirteen months.', 'repeats.in' => 'Choose how often from the list.']);

        if (($data['repeats'] ?? null) !== null && ! $process->isApproved()) {
            throw ValidationException::withMessages(['repeats' => 'Only a process in use can come round again.']);
        }

        $this->repeats->set($process, $user, $data['repeats'] ?? null, isset($data['next_on']) ? CarbonImmutable::parse($data['next_on']) : null, (bool) ($data['starts'] ?? false));
        $process->refresh();

        return redirect()->to(route('business.processes.show', [$team, $process]).'#repeat')->with('status', $process->repeats === null
            ? 'It no longer comes round.'
            : 'It comes round '.Rhythm::LABELS[$process->repeats].', next on '.$process->repeats_next_on->format('j F Y').'.');
    }

    public function start(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $user = $this->member($request, $team, $process);
        abort_unless($this->access->canStartRun($user, $process), 403);

        try {
            $run = $this->repeats->start($process, $user);
        } catch (ValidationException) {
            return redirect()->to(route('business.processes.show', [$team, $process]).'#start')->with('status', 'Choose who does each step, then start it.');
        }

        return $run === null
            ? redirect()->route('dashboard')->with('status', 'That one has already been started or skipped.')
            : redirect()->route('business.processes.run', [$team, $run])->with('status', 'Started. Each step is with the person who had it last time.');
    }

    public function skip(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $user = $this->member($request, $team, $process);
        abort_unless($this->access->canStartRun($user, $process), 403);
        $next = $this->repeats->skip($process, $user);

        return redirect()->to(route('dashboard').'#work')->with('status', $next === null ? 'That one has already been started or skipped.' : 'Skipped. It comes round again on '.$next.'.');
    }

    public function closeReview(Request $request, Team $team, WeeklyReview $review): RedirectResponse
    {
        $review->close($team, $this->member($request, $team));

        return redirect()->route('dashboard')->with('status', 'Review closed. What is unfinished stays on your list.');
    }

    private function member(Request $request, Team $team, ?BusinessProcess $process = null): User
    {
        abort_unless(app(WeekFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->isMember($user, $team), 404);
        abort_if($process !== null && ((int) $process->team_id !== (int) $team->id || ! $this->access->canView($user, $process)), 404);

        return $user;
    }
}
