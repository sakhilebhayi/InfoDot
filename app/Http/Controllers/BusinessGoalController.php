<?php

namespace App\Http\Controllers;

use App\Models\BusinessGoal;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Journey\BusinessGoals;
use App\Services\Journey\GoalsFeature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Business journey, Phase E: the business's goals, behind the journey goals switch. Everyone in the company reads them; owners and
 * administrators set, link and close them; managers enter progress too. Anyone else gets a 404, the way the rest of the journey answers.
 */
class BusinessGoalController extends Controller
{
    /** The largest figure a goal takes, either way. */
    private const MAX = 999999999999;

    public function __construct(private BusinessGoals $goals, private DepartmentAccess $departments) {}

    public function index(Request $request, Team $team): View
    {
        $user = $this->reader($request, $team);
        $goals = $this->departments->goals(BusinessGoal::where('team_id', $team->id), $user, $team)->with(['owner:id,name', 'entries'])->orderByRaw("case when status = 'open' then 0 else 1 end")->orderBy('due_on')->get();

        return view('business.goals.index', [
            'team' => $team,
            'open' => $goals->where('status', BusinessGoal::OPEN)->values(),
            'closed' => $goals->where('status', '!=', BusinessGoal::OPEN)->values(),
            'canSet' => $this->goals->canSet($user, $team),
        ]);
    }

    public function create(Request $request, Team $team): View
    {
        $user = $this->reader($request, $team);
        abort_unless($this->goals->canSet($user, $team), 403);
        $starters = $this->goals->starters();
        $starter = $request->query('starter');

        return view('business.goals.create', [
            'team' => $team,
            'starters' => $starters,
            'starter' => is_string($starter) && isset($starters[$starter]) ? $starter : null,
            'members' => $this->goals->members($team),
            'me' => $user,
        ]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $user = $this->reader($request, $team);
        abort_unless($this->goals->canSet($user, $team), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'starter' => ['nullable', Rule::in(array_keys((array) config('goals.starters')))],
            'unit' => ['required', 'string', 'min:1', 'max:40'],
            'start_value' => ['required', 'numeric', 'between:-'.self::MAX.','.self::MAX],
            'target_value' => ['required', 'numeric', 'between:-'.self::MAX.','.self::MAX],
            'due_on' => ['required', 'date_format:Y-m-d', 'after:today', 'before:+11 years'],
            'owner_id' => ['nullable', 'integer'],
            'templates' => ['nullable', 'array', 'max:20'],
            'templates.*' => ['nullable', 'integer'],
        ], [
            'title.required' => 'Say what the goal is.',
            'unit.required' => 'Say what the figure is measured in, such as rand a month or customers.',
            'start_value.required' => 'Enter the figure today, so progress can be measured from it.',
            'target_value.required' => 'Enter the figure you are aiming for.',
            'due_on.after' => 'Choose a date after today.',
        ]);

        $goal = $this->goals->create($team, $user, $data);

        return redirect()->route('business.goals.show', [$team, $goal])->with('status', 'Goal set. Enter a figure whenever you have a new one; every figure is kept.');
    }

    public function show(Request $request, Team $team, BusinessGoal $goal): View
    {
        $user = $this->reader($request, $team);
        $this->mustSee($team, $goal, $user);
        $goal->load(['owner:id,name', 'closer:id,name', 'entries.enterer:id,name', 'templates']);
        $starter = $goal->starter !== null ? ($this->goals->starters()[$goal->starter] ?? null) : null;

        return view('business.goals.show', [
            'team' => $team,
            'goal' => $goal,
            'facts' => $this->goals->facts($goal, $user),
            'suggested' => $starter === null ? collect() : $starter['templates']->reject(fn ($t) => $goal->templates->contains('id', $t->id))->values(),
            'platforms' => $starter['platforms'] ?? [],
            'library' => ProcessTemplate::published()->orderBy('title')->get(['id', 'title']),
            'members' => $this->goals->members($team),
            'canSet' => $this->goals->canSet($user, $team),
            'canRecord' => $this->goals->canRecord($user, $team),
        ]);
    }

    public function update(Request $request, Team $team, BusinessGoal $goal): RedirectResponse
    {
        $this->setter($request, $team, $goal);
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'due_on' => ['required', 'date_format:Y-m-d', 'before:+11 years'],
            'owner_id' => ['nullable', 'integer'],
        ]);
        $this->goals->update($goal, $data);

        return back()->with('status', 'Saved.');
    }

    public function link(Request $request, Team $team, BusinessGoal $goal): RedirectResponse
    {
        $user = $this->setter($request, $team, $goal);
        $data = $request->validate(['templates' => ['nullable', 'array', 'max:20'], 'templates.*' => ['nullable', 'integer']]);
        $this->goals->link($goal, $user, $data['templates'] ?? []);

        return back()->with('status', 'Linked processes saved.');
    }

    public function record(Request $request, Team $team, BusinessGoal $goal): RedirectResponse
    {
        $user = $this->reader($request, $team);
        $this->mustSee($team, $goal, $user);
        abort_unless($this->goals->canRecord($user, $team), 403);
        $data = $request->validate([
            'value' => ['required', 'numeric', 'between:-'.self::MAX.','.self::MAX],
            'recorded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$goal->created_at->copy()->subYear()->toDateString()],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'value.required' => 'Enter the figure.',
            'recorded_on.before_or_equal' => 'A figure is for today or a day before.',
        ]);
        $this->goals->record($goal, $user, $data['value'], $data['recorded_on'], $data['note'] ?? null);

        return back()->with('status', 'Figure saved.');
    }

    public function close(Request $request, Team $team, BusinessGoal $goal): RedirectResponse
    {
        $user = $this->setter($request, $team, $goal);
        $data = $request->validate(['outcome' => ['required', Rule::in(['achieved', 'not_achieved'])], 'note' => ['nullable', 'string', 'max:500']],
            ['outcome.required' => 'Say whether the goal was reached.']);
        $this->goals->close($goal, $user, $data['outcome'] === 'achieved', $data['note'] ?? null);

        return back()->with('status', 'Goal closed. Its figures are kept.');
    }

    public function reopen(Request $request, Team $team, BusinessGoal $goal): RedirectResponse
    {
        $this->setter($request, $team, $goal);
        $this->goals->reopen($goal);

        return back()->with('status', 'Goal reopened.');
    }

    private function reader(Request $request, Team $team): User
    {
        abort_unless(app(GoalsFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $this->goals->canRead($user, $team), 404);

        return $user;
    }

    private function setter(Request $request, Team $team, BusinessGoal $goal): User
    {
        $user = $this->reader($request, $team);
        $this->mustSee($team, $goal, $user);
        abort_unless($this->goals->canSet($user, $team), 403);

        return $user;
    }

    private function mustSee(Team $team, BusinessGoal $goal, User $user): void
    {
        abort_unless($goal->team_id === $team->id && $this->departments->seesGoal($user, $goal), 404);
    }
}
