<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Processes\ProcessFormStarts;
use App\Support\Input;
use App\Support\PlatformSecret;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * POST /api/connect/v1/process-starts (knowledge to execution Phase 3): Dot.Forms says a copy of a form came in, and each
 * process of that business linked to the form starts a run. Only Dot.Forms may call it, with its secret. The body is a
 * reference to the copy and a link to it, never the answers. A copy reported twice starts one run.
 */
class ProcessStartController extends Controller
{
    public function __invoke(Request $request, ProcessFormStarts $starts): JsonResponse
    {
        abort_unless($starts->isOn(), 404);

        $caller = Input::text($request->header('X-Dot-Platform'));

        if ($caller !== ProcessFormStarts::PLATFORM || ! PlatformSecret::proves($request, $caller)) {
            Log::warning('Connect process start refused.', ['platform' => mb_substr($caller, 0, 40)]);

            return response()->json(['error' => 'invalid_client'], 401);
        }

        if (! PlatformSecret::live($caller)) {
            return response()->json(['error' => 'forbidden'], 403);
        }

        $company = $request->input('company');
        $form = $request->input('form');
        $submission = $request->input('submission');

        if (! is_string($company) || ! Str::isUuid($company) || ! is_string($form) || ! ctype_digit($form) || strlen($form) > 20
            || ! is_string($submission) || ! ctype_digit($submission) || strlen($submission) > 20) {
            return response()->json(['error' => 'invalid_request'], 422);
        }

        $team = Team::where('uuid', $company)->first();

        if ($team === null) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $link = $request->input('link');
        $result = $starts->start($team, [
            'form' => $form,
            'submission' => $submission,
            'form_title' => Str::limit(Input::text($request->input('form_title')) ?: 'a form', 200, ''),
            'link' => is_string($link) ? $link : null,
        ]);

        return response()->json($result, 200, ['Cache-Control' => 'no-store']);
    }
}
