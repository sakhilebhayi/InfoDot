<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\Decisions\DecisionList;
use App\Services\Decisions\DecisionsFeature;
use App\Services\Processes\ProcessAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Business Operating System R5: one page of what waits for this person's decision in a business, behind the decisions switch. It decides
 * nothing: every row opens the page, here or on a Dot platform, where the decision is made.
 */
class DecisionsController extends Controller
{
    public function __construct(private DecisionsFeature $feature, private ProcessAccess $access, private DecisionList $decisions) {}

    public function show(Request $request, Team $team): View
    {
        $user = $request->user();
        abort_unless($this->feature->available() && $this->access->isMember($user, $team), 404);

        return view('business.decisions.show', ['team' => $team, 'me' => $user] + $this->decisions->for($team, $user));
    }
}
