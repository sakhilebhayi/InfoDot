<?php

namespace App\Http\Controllers;

use App\Models\BusinessKind;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyFit;
use App\Services\Processes\ProcessAccess;
use App\Support\BusinessKinds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Guided onboarding G1: what kind of business this is, behind the journey fit switch. The owner and administrators choose; up to three,
 * the first of them the main one. Someone whose kind is not in the list keeps their own words and the general journey.
 */
class BusinessKindController extends Controller
{
    public function __construct(private JourneyFit $fit, private ProcessAccess $access) {}

    public function show(Request $request, Team $team): View
    {
        $this->chooser($request, $team);
        $typed = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? ''));

        return view('business.journey.kind', [
            'team' => $team,
            'typed' => $typed,
            'found' => $typed === '' ? BusinessKinds::all() : BusinessKinds::search($typed),
            'chosen' => BusinessKinds::of($team),
            'words' => BusinessKind::where('team_id', $team->id)->whereNull('kind')->value('words'),
            'full' => count(BusinessKinds::of($team)) >= BusinessKind::MOST,
        ]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $user = $this->chooser($request, $team);
        $data = $request->validate([
            'kind' => ['nullable', 'required_without:words', 'string', Rule::in(array_keys(BusinessKinds::all()))],
            'words' => ['nullable', 'required_without:kind', 'string', 'max:120'],
        ], ['words.required_without' => 'Say what the business does.']);

        if (! isset($data['kind'])) {
            BusinessKind::keepWords($team, $user, (string) $data['words']);

            return redirect()->route('business.journey.setup', $team)->with('status', 'Saved in your words. You have the general journey for now.');
        }

        BusinessKind::choose($team, $user, $data['kind']);

        return redirect()->route('business.journey.setup', $team)->with('status', 'Your journey now fits: '.implode(', ', array_column(BusinessKinds::of($team), 'name')).'.');
    }

    public function destroy(Request $request, Team $team, string $kind): RedirectResponse
    {
        $this->chooser($request, $team);

        DB::transaction(function () use ($team, $kind): void {
            BusinessKind::where('team_id', $team->id)->where('kind', $kind)->delete();
            $first = BusinessKind::where('team_id', $team->id)->whereNotNull('kind')->orderByDesc('main')->orderBy('id')->first();
            $first?->forceFill(['main' => true])->save();
        });

        return redirect()->route('business.journey.kind', $team)->with('status', 'Removed.');
    }

    private function chooser(Request $request, Team $team): User
    {
        abort_unless($this->fit->on(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->isMember($user, $team), 404);
        abort_unless($this->access->approves($user, $team), 403);

        return $user;
    }
}
