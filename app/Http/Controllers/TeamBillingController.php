<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\Billing\BillingOverview;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A company's billing page (commercial readiness C4): plan, people and licences, the next renewal, platforms on a plan and the
 * payments Dot.Finance confirmed. The owner and administrators see it; it only reads and never starts a payment.
 */
class TeamBillingController extends Controller
{
    public function show(Request $request, Team $team, BillingOverview $billing): View
    {
        abort_if($team->personal_team, 404);
        $this->authorize('viewLicence', $team);

        return view('billing.show', ['team' => $team, 'billing' => $billing->for($team)]);
    }
}
