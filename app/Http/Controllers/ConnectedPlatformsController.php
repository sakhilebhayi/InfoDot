<?php

namespace App\Http\Controllers;

use App\Models\ConnectCompanyLink;
use App\Models\Team;
use App\Services\Platforms\CompanyCatalogue;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Connected platforms (R-81 Phase 3): for one company, which of its platforms work together, what each pair shares in
 * plain words, when it last happened, and the switch to stop it. This is the business's record of what flows where.
 *
 * Anyone in the company may read it. Stopping and starting again are for the owner and administrators, the same people
 * who switch platforms on. Stopping deletes nothing on either platform; InfoDot simply issues no further passes for
 * that pair and company (a pass already issued runs out within five minutes).
 */
class ConnectedPlatformsController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless((bool) config('connect.enabled'), 404);

        $user = $request->user();
        $team = CompanyCatalogue::teamOf($user);

        return view('platforms.connected', [
            'team' => $team,
            'isCompany' => $team->exists && ! $team->personal_team,
            'connections' => $team->exists ? $this->connections($request, $team) : collect(),
            'canManage' => $team->exists && $user->can('managePlatforms', $team),
        ]);
    }

    public function stop(Request $request): RedirectResponse
    {
        [$team, $caller, $receiver, $names] = $this->pair($request);

        ConnectCompanyLink::stop($team, $caller, $receiver, $request->user());

        return redirect()->route('connected-platforms.index')
            ->with('status', $names[0].' and '.$names[1].' no longer share anything for '.$team->name.'. Nothing was deleted on either platform.');
    }

    public function resume(Request $request): RedirectResponse
    {
        [$team, $caller, $receiver, $names] = $this->pair($request);

        ConnectCompanyLink::resume($team, $caller, $receiver);

        return redirect()->route('connected-platforms.index')->with('status', $names[0].' and '.$names[1].' share again for '.$team->name.'.');
    }

    /**
     * The pair a form names, once it is a pair this company really has and the person may manage it.
     *
     * @return array{0: Team, 1: string, 2: string, 3: array{0: string, 1: string}}
     */
    private function pair(Request $request): array
    {
        abort_unless((bool) config('connect.enabled'), 404);

        $user = $request->user();
        $team = CompanyCatalogue::teamOf($user);

        abort_unless($team->exists && $user->can('managePlatforms', $team), 403);
        abort_if(! hash_equals((string) $team->uuid, Input::text($request->input('company'))), 409, 'You have switched company since this page was opened. Go back and try again.');

        $caller = Input::text($request->input('caller'));
        $receiver = Input::text($request->input('receiver'));
        $row = $this->connections($request, $team)->first(fn (array $row) => $row['caller'] === $caller && $row['receiver'] === $receiver);

        abort_if($row === null, 404);

        return [$team, $caller, $receiver, [$row['caller_name'], $row['receiver_name']]];
    }

    /**
     * The pairs InfoDot connects, where this company holds both platforms.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function connections(Request $request, Team $team): Collection
    {
        $held = CompanyCatalogue::shared()->rows($request->user(), $team)->filter(fn (array $row) => $row['held'] === true);
        $links = ConnectCompanyLink::with('stopper:id,name')->where('team_id', $team->id)->get()->keyBy(fn (ConnectCompanyLink $link) => $link->caller.'>'.$link->receiver);
        $words = (array) config('connect.shares', []);
        $rows = collect();

        foreach ((array) config('connect.connections', []) as $caller => $receivers) {
            foreach ((array) $receivers as $receiver => $scopes) {
                if (! $held->has($caller) || ! $held->has($receiver)) {
                    continue;
                }

                $link = $links->get($caller.'>'.$receiver);

                $rows->push([
                    'caller' => (string) $caller,
                    'receiver' => (string) $receiver,
                    'caller_name' => (string) $held[$caller]['name'],
                    'receiver_name' => (string) $held[$receiver]['name'],
                    'shares' => array_values(array_map(fn ($scope) => (string) ($words[$scope] ?? $scope), (array) $scopes)),
                    'last_used_at' => $link?->last_used_at,
                    'stopped_at' => $link?->stopped_at,
                    'stopped_by' => $link?->stopper?->name,
                ]);
            }
        }

        return $rows->sortBy(fn (array $row) => $row['caller_name'].' '.$row['receiver_name'])->values();
    }
}
