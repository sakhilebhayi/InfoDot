<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Workspace\PlatformActivityFeed;
use App\Support\Input;
use App\Support\PlatformSecret;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * POST /api/connect/v1/activity (business workspace, W4): a Dot platform reports the current state of a company's work there, so the
 * company's workspace can show it. The platform proves itself with its secret and may only report for a company that holds it. Body:
 * {company: uuid, items: [{id, title, what, url, at, priority?, audience?, person?, kind?, due?}], removed: [id], complete?: bool,
 * summary?: [{label, count, amount?, tone?, url?, audience?}], away?: [{person: uuid, until: Y-m-d}]}. An empty report still counts: it tells
 * InfoDot the platform is alive. A report without summary keeps the figures last sent (digital office, O1); without away, the people last
 * reported away (B28 data, Dot.HR only).
 */
class ActivityController extends Controller
{
    public function __invoke(Request $request, PlatformActivityFeed $feed): JsonResponse
    {
        abort_unless((bool) config('connect.enabled'), 404);

        $caller = Input::text($request->header('X-Dot-Platform'));

        if ($caller === '' || strlen($caller) > 40 || ! PlatformSecret::proves($request, $caller)) {
            Log::warning('Connect activity refused.', ['platform' => mb_substr($caller, 0, 40), 'reason' => 'service secret missing or wrong']);

            return response()->json(['error' => 'invalid_client'], 401);
        }

        if (! PlatformSecret::live($caller) || $caller === 'infodot') {
            return response()->json(['error' => 'forbidden'], 403);
        }

        $company = $request->input('company');
        $items = $request->input('items', []);
        $removed = $request->input('removed', []);
        $summary = $request->input('summary');
        $away = $request->input('away');

        if (! is_string($company) || ! Str::isUuid($company) || ! is_array($items) || ! is_array($removed) || count($items) > PlatformActivityFeed::MAX_ITEMS || count($removed) > 500
            || ($summary !== null && (! is_array($summary) || count($summary) > PlatformActivityFeed::MAX_FIGURES_SENT))
            || ($away !== null && (! is_array($away) || count($away) > PlatformActivityFeed::MAX_AWAY))) {
            return response()->json(['error' => 'invalid_request'], 422);
        }

        $team = Team::where('uuid', $company)->where('personal_team', false)->first();
        $result = $team !== null ? $feed->receive($caller, $team, array_values($items), array_values($removed), $request->boolean('complete'), is_array($summary) ? array_values($summary) : null, is_array($away) ? array_values($away) : null) : null;

        // A company that does not exist and one that does not hold this platform are answered alike.
        if ($result === null) {
            return response()->json(['error' => 'not_found'], 404);
        }

        return response()->json($result, 200, ['Cache-Control' => 'no-store']);
    }
}
