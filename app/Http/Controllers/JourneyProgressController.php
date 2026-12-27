<?php

namespace App\Http\Controllers;

use App\Models\BusinessGoal;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Journey\ContinueFeature;
use App\Services\Journey\GoalsFeature;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\ProcessRecommendations;
use App\Services\Journey\RecommendationsFeature;
use App\Services\Journey\WorkList;
use App\Services\Processes\ProcessAccess;
use App\Services\Results\BusinessHistory;
use App\Services\Results\DidItWorkFeature;
use App\Services\Results\Milestones;
use App\Services\Workspace\Progress;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Business workspace, W2: "Where the business stands", for every member of the company, behind the journey desk switch (it reads the same
 * journey), with the processes recommended to the business (Phase D) when that switch is on too. Anyone else gets a 404, the way the rest
 * of the journey answers.
 */
class JourneyProgressController extends Controller
{
    public function show(Request $request, Team $team, Progress $progress, ProcessAccess $access, ProcessRecommendations $recommendations): View
    {
        abort_unless(app(JourneyDeskFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $access->isMember($user, $team), 404);

        $standing = $progress->for($team, $user);

        // Guided onboarding G3: with the one list of work on, the next process here is the one the list puts first, without what was moved
        // to a later date or set aside.
        if (app(ContinueFeature::class)->available()) {
            $line = app(WorkList::class)->for($team, $user)['lines']->first(fn (array $line): bool => isset($standing['levels'][$line['template']->journey_level ?? 0]));
            $standing['focus'] = $line === null || ! $access->drafts($user, $team) ? $standing['focus']
                : ['title' => $line['template']->title, 'url' => $line['url'], 'level' => $standing['levels'][$line['template']->journey_level]['name']];
        }

        return view('business.journey.progress', [
            'team' => $team,
            'progress' => $standing,
            'canManage' => $access->approves($user, $team),
            // Phase E, behind its own switch: the business's open goals, with the latest figure entered for each.
            'goals' => app(GoalsFeature::class)->available()
                ? app(DepartmentAccess::class)->goals(BusinessGoal::where('team_id', $team->id)->where('status', BusinessGoal::OPEN), $user, $team)->with('entries')->orderBy('due_on')->get()
                : null,
            // Phase D, behind its own switch: library processes recommended from what the business said about itself.
            // Guided onboarding G5, behind its own switch: what each level still asks before it is finished.
            'milestones' => app(DidItWorkFeature::class)->available() ? app(BusinessHistory::class)->milestones($team, $user) : null,
            'standing' => app(DidItWorkFeature::class)->available() ? app(Milestones::class)->standing($team) : [],
            'recommended' => app(RecommendationsFeature::class)->available() ? $recommendations->for($team) : null,
        ]);
    }
}
