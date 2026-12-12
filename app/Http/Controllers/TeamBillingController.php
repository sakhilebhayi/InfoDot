<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\Commercial\BillingOverview;
use App\Services\Commercial\BillingPageFeature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Commercial readiness C4: the business billing page, read-only, for the owner and administrators (the same people who see licences),
 * behind the billing page switch. A personal workspace has no billing; anyone else, or with the switch off, gets a 404.
 */
class TeamBillingController extends Controller
{
    public function show(Request $request, Team $team, BillingOverview $overview): View
    {
        abort_unless(app(BillingPageFeature::class)->available() && ! $team->personal_team, 404);
        abort_unless($request->user() !== null && $request->user()->belongsToTeam($team), 404);
        abort_unless(Gate::check('viewLicence', $team), 403);

        return view('teams.billing', ['team' => $team] + $overview->for($team));
    }
}
