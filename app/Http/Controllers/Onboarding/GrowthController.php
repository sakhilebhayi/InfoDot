<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Services\Journey\AcquisitionGuide;
use App\Services\Journey\BusinessFacts;
use App\Support\GettingStarted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * R-78 phase 4: the growth dashboard (only what InfoDot can count, with next steps read from those counts) and the customer acquisition guide. Both
 * are for the people who run the business (owner or administrator); a member without that role is sent to the company set-up page like everywhere else.
 */
class GrowthController extends Controller
{
    public function dashboard(Request $request): View|RedirectResponse
    {
        $team = GettingStarted::managedBusiness($request->user());

        if ($team === null) {
            return redirect()->route('onboarding.business');
        }

        $facts = BusinessFacts::for($team);

        return view('journey.growth', ['team' => $team, 'f' => $facts, 'recommendations' => BusinessFacts::recommendations($team, $facts)]);
    }

    public function customers(Request $request): View|RedirectResponse
    {
        $team = GettingStarted::managedBusiness($request->user());

        if ($team === null) {
            return redirect()->route('onboarding.business');
        }

        return view('journey.customers', ['team' => $team, 'parts' => AcquisitionGuide::for($team, BusinessFacts::for($team))]);
    }
}
