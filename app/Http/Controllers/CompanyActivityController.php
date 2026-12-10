<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Processes\ProcessAccess;
use App\Services\Workspace\CompanyActivity;
use App\Services\Workspace\PlatformActivityFeed;
use App\Services\Workspace\WorkspaceFeature;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Business workspace, W3: a company's activity over the last 30 days, behind the workspace switch, for its members only (a 404 for anyone
 * else). Each line is cut to what the reader may see; it can be narrowed to one priority.
 */
class CompanyActivityController extends Controller
{
    public function show(Request $request, Team $team, CompanyActivity $activity, ProcessAccess $access, PlatformActivityFeed $feed): View
    {
        abort_unless(app(WorkspaceFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $access->isMember($user, $team), 404);

        $priority = $request->query('priority');
        $priority = is_string($priority) && isset(UserNotice::PRIORITIES[$priority]) ? $priority : null;

        return view('business.activity', [
            'team' => $team,
            'entries' => $activity->for($team, $user, 100, $priority),
            'priority' => $priority,
            'feeds' => $feed->freshness($team),
        ]);
    }
}
