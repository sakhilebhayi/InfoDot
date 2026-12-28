<?php

namespace App\Http\Controllers;

use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyFitFeature;
use App\Services\Processes\ProcessAccess;
use App\Services\Week\Repeats;
use App\Services\Week\UsualWeek;
use App\Services\Week\UsualWeekFeature;
use App\Services\Workspace\HomeStage;
use App\Support\Processes\Rhythm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Guided onboarding G7: the lists that usually come round in this kind of business. The owner and administrators take them up; whoever is on duty ticks them off. */
class UsualWeekController extends Controller
{
    public function __construct(private UsualWeek $usual, private ProcessAccess $access) {}

    public function show(Request $request, Team $team, Repeats $repeats): View
    {
        $user = $this->member($request, $team);
        // Today's lists are there for whoever opens this page first, as on the homepage.
        $repeats->startDue($team);

        return view('business.usual', $this->usual->for($team, $user) + [
            'team' => $team,
            'manages' => $this->access->approves($user, $team),
            'kindsOn' => app(JourneyFitFeature::class)->available(),
        ]);
    }

    public function take(Request $request, Team $team, Repeats $repeats): RedirectResponse
    {
        $user = $this->manager($request, $team);
        $key = $request->validate(['list' => ['required', 'string', Rule::in(array_keys(UsualWeek::all()['lists']))]])['list'];
        $daily = UsualWeek::all()['lists'][$key]['rhythm'] === 'daily';
        $days = $request->validate(['days' => ['required', Rule::in(array_map(strval(...), array_keys($daily ? UsualWeek::DAILY : UsualWeek::WEEKDAYS)))]], ['days.*' => 'Choose the days from the list.'])['days'];

        $process = $this->usual->take($team, $user, $key, (string) $days);

        if ($process === null) {
            return redirect()->route('business.usual', $team)->with('status', 'Your business already uses this list.');
        }

        $today = $process->isDueAgain();
        $repeats->startDue($team);

        return redirect()->to(route('business.usual', $team).($today ? '#list-'.$process->uuid : ''))
            ->with('status', '“'.$process->name.'” is yours. It comes round '.Rhythm::LABELS[$process->repeats].($today ? ', starting today.' : ', first on '.$process->repeats_next_on->format('l j F').'.'));
    }

    public function works(Request $request, Team $team, HomeStage $stage): RedirectResponse
    {
        $user = $this->manager($request, $team);
        $stage->setWay($team, $user, $request->validate(['works' => ['required', Rule::in(array_keys(HomeStage::WAYS))]])['works']);

        return redirect()->route('business.usual', $team)->with('status', 'Saved. These lists fit how the business works.');
    }

    public function tick(Request $request, Team $team, ProcessRun $run): RedirectResponse
    {
        $user = $this->member($request, $team);
        abort_unless((int) $run->team_id === (int) $team->id && $run->process->usual !== null && $this->access->canViewRun($user, $run), 404);
        $sent = $request->validate(['done' => ['nullable', 'array', 'max:50'], 'done.*' => ['integer'], 'was' => ['nullable', 'array', 'max:50'], 'was.*' => ['integer']]);
        $positions = fn (string $field): array => array_values(array_map(intval(...), $sent[$field] ?? []));

        $saved = $this->usual->save($run, $user, $positions('done'), $positions('was'));

        return redirect()->to(route('business.usual', $team).'#list-'.$run->process->uuid)->with('status', match (true) {
            ! $saved => 'This list was already finished, or a new one has taken its place. Nothing was changed.',
            $run->fresh()->status === ProcessRun::DONE => '“'.$run->process->name.'” is done.',
            default => 'Saved.',
        });
    }

    private function member(Request $request, Team $team): User
    {
        abort_unless(app(UsualWeekFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && ! $team->personal_team && $this->access->isMember($user, $team), 404);

        return $user;
    }

    private function manager(Request $request, Team $team): User
    {
        $user = $this->member($request, $team);
        abort_unless($this->access->approves($user, $team), 403);

        return $user;
    }
}
