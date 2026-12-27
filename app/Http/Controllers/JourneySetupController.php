<?php

namespace App\Http\Controllers;

use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\JourneySetup;
use App\Services\Processes\ProcessAccess;
use App\Support\Processes\ProcessShape;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Business journey, Phase C1: the setup check page, behind the journey desk switch. Every member of the company sees the answers; the owner
 * and administrators give and change them.
 */
class JourneySetupController extends Controller
{
    public function __construct(private JourneySetup $setup, private ProcessAccess $access) {}

    public function show(Request $request, Team $team): View
    {
        $user = $this->member($request, $team);
        $levels = $this->setup->levels($team);
        $current = $this->setup->currentLevel($team);
        $level = (int) $request->query('level', (string) $current);
        $level = isset($levels[$level]) ? $level : $current;
        $answers = $this->setup->answers($team);

        $counts = [];
        foreach (array_keys($levels) as $n) {
            $ids = $this->setup->templates($team, $n)->pluck('id');
            $counts[$n] = ['total' => $ids->count(), 'answered' => $ids->filter(fn ($id) => $answers->has($id))->count()];
        }

        return view('business.journey.setup', [
            'team' => $team,
            'settings' => $this->setup->settings($team),
            'levels' => $levels,
            'level' => $level,
            'current' => $current,
            'suggested' => $this->setup->suggestedLevel($team),
            'templates' => $this->setup->templates($team, $level),
            'answers' => $answers,
            'counts' => $counts,
            'canAnswer' => $this->access->approves($user, $team),
        ]);
    }

    public function employs(Request $request, Team $team): RedirectResponse
    {
        $user = $this->answerer($request, $team);
        $data = $request->validate(['employs' => ['required', Rule::in(array_keys(JourneySetting::EMPLOYS))]], ['employs.required' => 'Choose one of the answers.']);
        $this->setup->setEmploys($team, $user, $data['employs']);

        return redirect()->route('business.journey.setup', $team)->with('status', 'Saved.');
    }

    public function answer(Request $request, Team $team, int $level): RedirectResponse
    {
        $user = $this->answerer($request, $team);
        abort_unless(isset($this->setup->levels($team)[$level]), 404);
        $data = $request->validate([
            'answers' => ['nullable', 'array', 'max:100'],
            'answers.*' => ['nullable', Rule::in(array_keys(JourneyAnswer::ANSWERS))],
            'reasons' => ['nullable', 'array', 'max:100'],
            'reasons.*' => ['nullable', 'string', 'max:300'],
        ]);
        $changed = $this->setup->answerLevel($team, $user, $level, $data['answers'] ?? [], $data['reasons'] ?? []);

        return redirect()->route('business.journey.setup', [$team, 'level' => $level])
            ->with('status', $changed === 0 ? 'No changes.' : ($changed === 1 ? '1 answer saved.' : "$changed answers saved."));
    }

    public function chooseLevel(Request $request, Team $team): RedirectResponse
    {
        $user = $this->answerer($request, $team);
        $data = $request->validate(['level' => ['nullable', 'integer', Rule::in(array_keys(ProcessShape::JOURNEY_LEVELS))]]);
        $level = isset($data['level']) ? (int) $data['level'] : null;
        $this->setup->chooseLevel($team, $user, $level);

        return redirect()->route('business.journey.setup', $team)->with('status', $level === null
            ? 'Your level now follows your answers.'
            : 'Your level is now '.$level.'. '.ProcessShape::JOURNEY_LEVELS[$level]['name'].'.');
    }

    private function member(Request $request, Team $team): User
    {
        abort_unless(app(JourneyDeskFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->isMember($user, $team), 404);

        return $user;
    }

    private function answerer(Request $request, Team $team): User
    {
        $user = $this->member($request, $team);
        abort_unless($this->access->approves($user, $team), 403);

        return $user;
    }
}
