<?php

namespace App\Http\Controllers;

use App\Models\CustomerMethodSetAside;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\CustomerFit;
use App\Services\Journey\CustomerResults;
use App\Services\Journey\CustomerResultsFeature;
use App\Services\Journey\CustomerTries;
use App\Services\Journey\FindCustomersFeature;
use App\Services\Processes\ProcessAccess;
use App\Support\BusinessKinds;
use App\Support\Processes\CustomerMethods;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Find your customers" (owner brief 2026-12-27, customer acquisition C1 and C2): the ways of finding customers in one place, and which of
 * them suit a business. Each opens the process of the library that says how to do it. Open to everyone once the page is switched on; a way
 * whose process is not published is left out. A visitor's answers are in the address and are not kept.
 */
class FindCustomersController extends Controller
{
    public function __construct(private CustomerFit $fit, private ProcessAccess $access) {}

    public function __invoke(Request $request): View
    {
        abort_unless(app(FindCustomersFeature::class)->available(), 404);

        $published = CustomerMethods::published();
        $user = $request->user();
        /** @var Team|null $team */
        $team = $user?->currentTeam;
        $team = $team !== null && ! $team->personal_team && $this->access->isMember($user, $team) ? $team : null;

        $asked = $request->hasAny(['kind', 'have', 'spend']);
        $answers = $asked || $team === null ? $this->answers($request) : $this->fit->answersOf($team);
        $answered = $answers['kind'] !== null || $answers['have'] !== null;
        // "All the ways" shows the full list also to a business whose answers are known.
        $order = $answered && ! $request->boolean('all') && $published->isNotEmpty() ? $this->fit->order($answers, $published, $team, $user) : null;

        return view('find-your-customers', [
            'starts' => $order === null ? CustomerMethods::starts($published) : collect(),
            'groups' => $order === null ? CustomerMethods::groups($published) : collect(),
            'order' => $order,
            'answers' => $answers,
            'asked' => $asked,
            'kinds' => BusinessKinds::all(),
            'total' => $published->count(),
            'team' => $team,
            'running' => $team !== null && $user instanceof User ? app(CustomerTries::class)->running($team, $user) : collect(),
            'results' => $team !== null && $user instanceof User && app(CustomerResultsFeature::class)->available() && app(CustomerResults::class)->ways($team, $user)->isNotEmpty(),
            'canSetAside' => $team !== null && $user instanceof User && $this->access->approves($user, $team),
        ]);
    }

    /** The business does not want a way suggested. */
    public function setAside(Request $request, Team $team, string $slug): RedirectResponse
    {
        $user = $this->chooser($request, $team, $slug);
        CustomerMethodSetAside::firstOrCreate(['team_id' => $team->id, 'slug' => $slug], ['set_aside_by' => $user->id]);

        return redirect()->route('find-customers')->with('status', 'Set aside. You can bring it back at the bottom of the list.');
    }

    public function bringBack(Request $request, Team $team, string $slug): RedirectResponse
    {
        $this->chooser($request, $team, $slug);
        CustomerMethodSetAside::where('team_id', $team->id)->where('slug', $slug)->delete();

        return redirect()->route('find-customers')->with('status', 'It is back on your list.');
    }

    /** @return array{kind: ?string, have: ?string, spend: bool} only answers the page offers; anything else is as if it was not given */
    private function answers(Request $request): array
    {
        $given = fn (string $name): string => is_string($value = $request->query($name)) ? $value : '';

        return [
            'kind' => BusinessKinds::find($given('kind')) === null ? null : $given('kind'),
            'have' => isset(CustomerFit::HAVE[$given('have')]) ? $given('have') : null,
            'spend' => $given('spend') !== 'no',
        ];
    }

    private function chooser(Request $request, Team $team, string $slug): User
    {
        abort_unless(app(FindCustomersFeature::class)->available() && in_array($slug, CustomerMethods::slugs(), true), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->isMember($user, $team), 404);
        abort_unless($this->access->approves($user, $team), 403);

        return $user;
    }
}
