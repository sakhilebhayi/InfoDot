<?php

namespace App\Http\Controllers\Guide;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Guide\GuideAnswers;
use App\Services\Guide\GuideFeature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Business Guide G2: answers a question for the signed-in person in their current business. Nothing is stored: question logging waits
 * for the owner's approval of the Privacy Policy wording. The page the person is on is sent as `here`, and only an address on InfoDot
 * itself is used.
 */
class GuideController extends Controller
{
    public function answer(Request $request, GuideFeature $feature, GuideAnswers $answers): JsonResponse
    {
        abort_unless($feature->available(), 404);
        $data = $request->validate([
            'q' => ['required', 'string', 'max:200'],
            'here' => ['nullable', 'string', 'max:500'],
        ]);

        $here = isset($data['here']) && str_starts_with($data['here'], rtrim((string) config('app.url'), '/').'/') ? $data['here'] : null;
        $user = $request->user();

        $team = $user->currentTeam;

        return response()->json($answers->answer($user, $team instanceof Team ? $team : null, $data['q'], $here));
    }
}
