<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use App\Models\WorkChoice;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\WorkChoices;
use App\Services\Journey\WorkList;
use App\Services\Journey\WorkListFeature;
use App\Services\Processes\ProcessAccess;
use App\Support\Processes\Rhythm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Business navigation N4: move a line of the list of work to a date, put it first, set it aside with a reason, say it is in place, or bring it back. */
class WorkChoiceController extends Controller
{
    private const IN_PLACE = 'in_place';

    public function __construct(private ProcessAccess $access, private WorkList $list, private WorkChoices $choices) {}

    public function store(Request $request, Team $team): RedirectResponse
    {
        $user = $this->member($request, $team);
        $data = $request->validate([
            'item' => ['required', 'string', 'max:191'],
            'choice' => ['required', Rule::in([WorkChoice::LATER, WorkChoice::FIRST, WorkChoice::NOT_FOR_US, self::IN_PLACE])],
            'until' => ['nullable', 'required_if:choice,'.WorkChoice::LATER, 'date_format:Y-m-d', 'after:'.Rhythm::today()->toDateString(), 'before_or_equal:'.Rhythm::today()->addYear()->toDateString()],
            'reason' => ['nullable', 'required_if:choice,'.WorkChoice::NOT_FOR_US, 'string', 'max:300'],
        ], [
            'until.*' => 'Choose a day after today and within a year.',
            'reason.required_if' => 'Say briefly why it is not needed.',
        ]);

        // Only a line this person has on their own list right now can be decided on.
        $line = $this->list->for($team, $user)['lines']->firstWhere('key', $data['item']);
        if ($line === null) {
            return back()->withFragment('work')->with('status', 'That line is no longer on your list.');
        }

        if ($data['choice'] === self::IN_PLACE) {
            abort_unless($this->list->mayBeInPlace($line, $team, $user), 403);

            return back()->withFragment('work')->with('status', $this->choices->inPlace($team, $user, $line));
        }

        abort_if($data['choice'] === WorkChoice::NOT_FOR_US && ! $this->list->mayRefuse($line), 403);

        return back()->withFragment('work')->with('status', $this->choices->choose($team, $user, $line, $data['choice'],
            $data['choice'] === WorkChoice::LATER ? Carbon::parse($data['until']) : null,
            $data['choice'] === WorkChoice::NOT_FOR_US ? trim($data['reason']) : null));
    }

    public function bringBack(Request $request, Team $team, int $choice): RedirectResponse
    {
        $user = $this->member($request, $team);
        $row = WorkChoice::query()->seenBy($team, $user)->findOrFail($choice);
        abort_if($row->isForTeam() && ! $this->access->approves($user, $team), 403);
        $row->delete();

        return back()->withFragment('work')->with('status', $row->choice === WorkChoice::FIRST ? 'No longer first.' : 'Back on the list.');
    }

    private function member(Request $request, Team $team): User
    {
        abort_unless(app(WorkListFeature::class)->available() && app(JourneyDeskFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->isMember($user, $team), 404);

        return $user;
    }
}
