<?php

namespace App\Http\Controllers\Guide;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use App\Services\Guide\GuideAnswers;
use App\Services\Guide\GuideFeature;
use App\Services\Guide\GuideQuestions;
use App\Services\Guide\GuideSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Business Guide G2: the suggestions the panel opens with and the answers to a question, for the signed-in person. Each question is
 * kept with the page it was asked on (GuideQuestions, as the Privacy Policy says; owner 2026-12-26). The page the person is on is
 * sent as `here`, and only an address on InfoDot itself is used. On a business's own pages the panel names that business (`team`); it is
 * used only when the person belongs to it, otherwise the person's current business is.
 */
class GuideController extends Controller
{
    public function suggestions(Request $request, GuideFeature $feature, GuideSuggestions $suggestions): JsonResponse
    {
        abort_unless($feature->available(), 404);
        $data = $request->validate([
            'page' => ['nullable', 'string', 'max:120'],
            'team' => ['nullable', 'integer'],
        ]);
        $user = $request->user();

        return response()->json(['suggestions' => $suggestions->for($user, $this->team($user, $data['team'] ?? null), $data['page'] ?? null)]);
    }

    public function answer(Request $request, GuideFeature $feature, GuideAnswers $answers, GuideQuestions $questions): JsonResponse
    {
        abort_unless($feature->available(), 404);
        $data = $request->validate([
            'q' => ['required', 'string', 'max:200'],
            'here' => ['nullable', 'string', 'max:500'],
            'team' => ['nullable', 'integer'],
        ]);

        $here = isset($data['here']) && str_starts_with($data['here'], rtrim((string) config('app.url'), '/').'/') ? $data['here'] : null;
        $user = $request->user();

        $answer = $answers->answer($user, $this->team($user, $data['team'] ?? null), $data['q'], $here);
        $questions->record($user, $data['q'], $here, (bool) $answer['found']);

        return response()->json($answer);
    }

    /** The business asked about when the person belongs to it, otherwise their current business. */
    private function team(User $user, ?int $id): ?Team
    {
        $asked = $id !== null ? Team::query()->find($id) : null;
        $team = $asked instanceof Team && $user->belongsToTeam($asked) ? $asked : $user->currentTeam;

        return $team instanceof Team ? $team : null;
    }
}
