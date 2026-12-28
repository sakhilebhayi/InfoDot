<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\Journey\FindCustomersFeature;
use App\Support\Processes\CustomerMethods;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * "Find your customers" (owner brief 2026-12-27, customer acquisition C1): the ways of finding customers in one place. Each opens the process
 * of the library that says how to do it. Open to everyone once the page is switched on; a way whose process is not published is left out.
 */
class FindCustomersController extends Controller
{
    public function __invoke(Request $request, FindCustomersFeature $feature): View
    {
        abort_unless($feature->available(), 404);

        $published = CustomerMethods::published();
        /** @var Team|null $team */
        $team = $request->user()?->currentTeam;

        return view('find-your-customers', [
            'starts' => CustomerMethods::starts($published),
            'groups' => CustomerMethods::groups($published),
            'total' => $published->count(),
            'team' => $team !== null && ! $team->personal_team ? $team : null,
        ]);
    }
}
