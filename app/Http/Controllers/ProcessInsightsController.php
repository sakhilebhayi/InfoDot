<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use App\Services\Journey\InsightsFeature;
use App\Services\Journey\ProcessInsights;
use App\Services\Processes\ProcessAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Business journey, Phase F: how the business's processes run, for owners, administrators and managers, behind the process insights
 * switch. Members get a 403; anyone outside the company, or with the switch off, a 404, the way the rest of the journey answers.
 */
class ProcessInsightsController extends Controller
{
    public function show(Request $request, Team $team, ProcessAccess $access, ProcessInsights $insights): View
    {
        abort_unless(app(InsightsFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $access->isMember($user, $team), 404);
        abort_unless($access->drafts($user, $team), 403);

        return view('business.processes.insights', [
            'team' => $team,
            'items' => $insights->for($team, $user),
            'insights' => $insights,
            'minimum' => ProcessInsights::MIN_RUNS,
            'window' => ProcessInsights::WINDOW,
        ]);
    }
}
