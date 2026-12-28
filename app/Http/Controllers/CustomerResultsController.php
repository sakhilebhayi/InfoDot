<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\Journey\CustomerResults;
use App\Services\Journey\CustomerResultsFeature;
use App\Services\Processes\ProcessAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Customer acquisition C7: what each way of finding customers brought a business, one question at a time. Behind the customer_results switch. */
class CustomerResultsController extends Controller
{
    public function __invoke(Request $request, Team $team, CustomerResultsFeature $feature, ProcessAccess $access, CustomerResults $results): View
    {
        $user = $request->user();
        abort_unless($feature->available() && $access->isMember($user, $team), 404);

        $asked = $request->query('question');
        $question = is_string($asked) && isset(CustomerResults::QUESTIONS[$asked]) ? $asked : 'customers';
        $ways = $results->ways($team, $user);

        return view('business.customer-results', [
            'team' => $team,
            'ways' => $ways,
            'question' => $question,
            'answer' => $results->answer($ways, $question),
            'rows' => $question === 'stopped' ? collect() : $results->rows($ways, $question),
            'totals' => $results->totals($ways, $access->approves($user, $team)),
        ]);
    }
}
