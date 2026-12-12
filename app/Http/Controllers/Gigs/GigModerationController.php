<?php

namespace App\Http\Controllers\Gigs;

use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\GigDispute;
use App\Models\GigReport;
use App\Models\User;
use App\Services\Gigs\GigBoard;
use App\Services\Gigs\GigRefused;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The moderators' gig queue (R-76 P1): open reviews of delivered work, where the held money is shared out, and reports about gigs. Moderators only,
 * signed in with two-factor (User::isModerator). Open whether or not the board is: money held for a gig must always be decidable.
 */
class GigModerationController extends Controller
{
    public function __construct(private readonly GigBoard $board) {}

    public function index(Request $request): View
    {
        $this->moderator($request);

        return view('gigs.moderation', [
            'disputes' => GigDispute::with('gig.team:id,name')->where('status', GigDispute::OPEN)->orderBy('id')->get(),
            'reports' => GigReport::with('gig.team:id,name')->where('status', 'open')->orderBy('id')->get(),
        ]);
    }

    public function decide(Request $request, Gig $gig): RedirectResponse
    {
        $moderator = $this->moderator($request);
        // The share is checked against the gig's price here, so the moderator hears it on the form rather than later from the board.
        $data = $request->validate([
            'earner_share' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.number_format($gig->price_cents / 100, 2, '.', '')],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
        ], ['earner_share.max' => 'The earner can be paid at most the gig price, R'.number_format($gig->price_cents / 100, 2, '.', ' ').'.']);

        try {
            $this->board->decideDispute($moderator, $gig, (int) round(((float) $data['earner_share']) * 100), $data['note']);
        } catch (GigRefused $refused) {
            return redirect()->route('moderation.gigs')->withErrors(['gig' => $refused->getMessage()]);
        }

        return redirect()->route('moderation.gigs')->with('status', 'Decided. The held payment is being shared out.');
    }

    public function resolve(Request $request, GigReport $report): RedirectResponse
    {
        $moderator = $this->moderator($request);
        $data = $request->validate(['outcome' => ['required', 'in:actioned,dismissed'], 'note' => ['required', 'string', 'min:5', 'max:500']]);

        try {
            $this->board->resolveReport($moderator, $report, $data['outcome'] === 'actioned', $data['note']);
        } catch (GigRefused $refused) {
            return redirect()->route('moderation.gigs')->withErrors(['gig' => $refused->getMessage()]);
        }

        return redirect()->route('moderation.gigs')->with('status', 'Report resolved.');
    }

    private function moderator(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isModerator(), 404);

        return $user;
    }
}
