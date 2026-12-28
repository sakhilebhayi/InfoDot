<?php

namespace App\Http\Controllers;

use App\Models\CustomerTry;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Services\Journey\CustomerStops;
use App\Services\Journey\CustomerTries;
use App\Services\Processes\ProcessAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Customer acquisition C3: the plan for a way of finding customers, and what came of it. Behind the find_customers switch. */
class CustomerTryController extends Controller
{
    public function __construct(private CustomerTries $tries, private ProcessAccess $access) {}

    public function plan(Request $request, Team $team, ProcessRun $run): RedirectResponse
    {
        $this->mustSee($request, $team, $run);
        abort_unless($this->access->canManageRun($request->user(), $run), 403);
        $this->tries->savePlan($run, CustomerTries::plan($request));

        return $this->back($team, $run, 'Plan saved.');
    }

    public function figures(Request $request, Team $team, ProcessRun $run): RedirectResponse
    {
        $this->mustSee($request, $team, $run);
        $user = $request->user();
        abort_unless($this->tries->mayCount($user, $run), 403);

        $whole = ['nullable', 'integer', 'min:0', 'max:1000000'];
        $rand = ['nullable', 'integer', 'min:0', 'max:999999999'];
        $data = $request->validate([
            'reached' => $whole, 'answered' => $whole, 'interested' => $whole, 'customers' => $whole,
            'hours' => ['nullable', 'numeric', 'min:0', 'max:99999'], 'spent' => $rand, 'revenue' => $rand,
        ], [], array_map(mb_strtolower(...), [...CustomerTry::FIGURES, 'revenue' => 'what those customers paid']));

        $figures = [];
        foreach (array_keys(CustomerTry::FIGURES) as $key) {
            $figures[$key] = ! isset($data[$key]) ? null : ($key === 'hours' ? round((float) $data[$key], 1) : (int) $data[$key]);
        }
        // Somebody who may not see the revenue leaves it as it is.
        if ($this->access->approves($user, $team)) {
            $figures['revenue'] = isset($data['revenue']) ? (int) $data['revenue'] : null;
        }
        $this->tries->saveFigures($run, $user, $figures);

        return $this->back($team, $run, 'Saved.');
    }

    /** C4: what the business says held it back, or nothing again. */
    public function stopped(Request $request, Team $team, ProcessRun $run): RedirectResponse
    {
        $this->mustSee($request, $team, $run);
        abort_unless($this->tries->mayCount($request->user(), $run), 403);
        $data = $request->validate(['stopped_at' => ['nullable', Rule::in(array_keys(CustomerStops::all()))]], ['stopped_at.in' => 'Choose one from the list.']);
        $this->tries->saveStop($run, $data['stopped_at'] ?? null);

        return redirect()->to(route('business.processes.run', [$team, $run]).'#where-it-stopped')->with('status', 'Saved.');
    }

    private function mustSee(Request $request, Team $team, ProcessRun $run): void
    {
        abort_unless((int) $run->team_id === (int) $team->id && $this->access->canViewRun($request->user(), $run) && app(CustomerTries::class)->isWay($run->process), 404);
    }

    private function back(Team $team, ProcessRun $run, string $status): RedirectResponse
    {
        return redirect()->to(route('business.processes.run', [$team, $run]).'#customer-try')->with('status', $status);
    }
}
