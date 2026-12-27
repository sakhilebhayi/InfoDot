<?php

namespace App\Http\Controllers;

use App\Models\GuidanceResult;
use App\Models\ProcessRun;
use App\Models\Solutions;
use App\Models\Team;
use App\Services\Results\DidItWorkFeature;
use App\Services\Results\Results;
use App\Services\Results\ResultTotals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Guided onboarding G5: say whether a finished process or a saved solution worked; and, for moderators, the totals. Behind its own switch. */
class DidItWorkController extends Controller
{
    public function __construct(private Results $results) {}

    public function run(Request $request, Team $team, ProcessRun $run): RedirectResponse
    {
        $this->mustBeOn();
        abort_unless((int) $run->team_id === (int) $team->id && $request->user()->belongsToTeam($team), 404);
        abort_unless($this->results->maySay($request->user(), $run), 403);
        $data = $this->answer($request, ['step' => ['nullable', 'integer', Rule::exists('process_run_steps', 'id')->where('run_id', $run->id)]]);
        $said = $this->results->sayRun($run, $request->user(), $data['result'], $data['problem'] ?? null, isset($data['step']) ? $run->steps()->find($data['step']) : null);

        return redirect()->to(route('business.processes.run', [$team, $run]).'#did-it-work')->with('status', $this->thanks($said));
    }

    public function solution(Request $request, int $id): RedirectResponse
    {
        $this->mustBeOn();
        $solution = Solutions::where('id', $id)->firstOrFail();   // the usual visibility rules decide whether this person may see it
        $data = $this->answer($request);
        $said = $this->results->saySolution($solution, $request->user(), $data['result'], $data['problem'] ?? null);

        return redirect()->to(route('solutions.view', ['id' => $solution->id]).'#did-it-work')->with('did-it-work', $this->thanks($said));
    }

    public function totals(ResultTotals $totals): View
    {
        $this->mustBeOn();

        return view('moderation.results', ['lines' => $totals->all(), 'least' => ResultTotals::LEAST]);
    }

    private function mustBeOn(): void
    {
        abort_unless(app(DidItWorkFeature::class)->available(), 404);
    }

    /**
     * @param  array<string, list<mixed>>  $more
     * @return array{result: string, problem?: string|null, step?: int|string|null}
     */
    private function answer(Request $request, array $more = []): array
    {
        return $request->validate(['result' => ['required', Rule::in(array_keys(GuidanceResult::RESULTS))], 'problem' => ['nullable', 'string', 'max:500'], ...$more],
            ['result.*' => 'Choose one of the answers.', 'problem.max' => 'Keep it under 500 characters.']);
    }

    private function thanks(GuidanceResult $said): string
    {
        return $said->needsHelp() ? 'Saved. Here is what could help.' : 'Saved.';
    }
}
