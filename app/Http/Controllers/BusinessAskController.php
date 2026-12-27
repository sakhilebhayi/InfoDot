<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use App\Services\Brains\AskFeature;
use App\Services\Brains\Brains;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Ask about your business": a person in a company asks Dot.Brains a question about it. The page is InfoDot's; the question goes
 * from the browser straight to Brains with a five-minute token InfoDot gives for this person and company, because an answer can
 * take minutes and must not hold one of the host's few PHP processes. Shown only when the brains_ask switch is available and the
 * company is on the Brains pilot list; anyone else, and any other company, gets a 404.
 */
class BusinessAskController extends Controller
{
    public function __construct(private Brains $brains) {}

    public function show(Request $request, Team $team): View
    {
        $this->member($request, $team);

        // Where a person does an action Dot.Brains may only prepare (or may not do at all): the platform's own address.
        $platformUrls = collect((array) config('ecosystem.platforms'))->map(fn ($p) => is_array($p) ? ($p['url'] ?? null) : null)->filter()->all();

        return view('business.ask', ['team' => $team, 'brainsUrl' => Brains::url(), 'platformUrls' => $platformUrls]);
    }

    /** A fresh token for the next question or decision. */
    public function token(Request $request, Team $team): JsonResponse
    {
        $token = $this->brains->askToken($this->member($request, $team), $team);
        abort_if($token === null, 404);

        return response()->json(['token' => $token, 'expires_in' => (int) config('connect.token_ttl', 300)], 200, ['Cache-Control' => 'no-store']);
    }

    private function member(Request $request, Team $team): User
    {
        $user = $request->user();
        abort_unless(app(AskFeature::class)->available(), 404);
        abort_unless($user instanceof User && $user->belongsToTeam($team) && Brains::servesCompany($team), 404);

        return $user;
    }
}
