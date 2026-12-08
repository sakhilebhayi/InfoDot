<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\ProcessRunStep;
use App\Services\Processes\StepWork;
use App\Support\Input;
use App\Support\PlatformSecret;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * POST /api/connect/v1/work-updates (work contract 0.4, knowledge to execution Phase 3): a platform says where a record
 * it made for a process step stands, the moment it changes. The platform proves itself with its secret, and may only
 * speak about steps that were sent to it. The sync command asks again every minute, so a lost update is caught.
 */
class WorkUpdateController extends Controller
{
    public function __invoke(Request $request, StepWork $work): JsonResponse
    {
        abort_unless((bool) config('connect.enabled'), 404);

        $caller = Input::text($request->header('X-Dot-Platform'));

        if ($caller === '' || strlen($caller) > 40 || ! PlatformSecret::proves($request, $caller)) {
            return $this->refuse($caller, 'service secret missing or wrong', 'invalid_client', 401);
        }

        if (! PlatformSecret::live($caller)) {
            return $this->refuse($caller, 'platform not registered or not live', 'forbidden', 403);
        }

        $source = $request->input('source');
        $status = $request->input('status');

        if (! is_string($source) || ! str_starts_with($source, StepWork::SOURCE_PREFIX) || ! is_string($status) || ! in_array($status, StepWork::REPORTED, true)) {
            return response()->json(['error' => 'invalid_request'], 422);
        }

        $uuid = substr($source, strlen(StepWork::SOURCE_PREFIX));
        $step = Str::isUuid($uuid) ? ProcessRunStep::where('uuid', $uuid)->first() : null;

        // A step that was never sent to this platform is answered as unknown, whoever it belongs to.
        if ($step === null || $step->platform !== $caller) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $changed = $work->apply($step, $caller, [
            'status' => $status,
            'ref' => Input::text($request->input('ref')),
            'url' => $request->input('url'),
            'done_by' => $request->input('done_by'),
        ]);

        return response()->json(['source' => $source, 'changed' => $changed], 200, ['Cache-Control' => 'no-store']);
    }

    private function refuse(string $caller, string $reason, string $error, int $status): JsonResponse
    {
        Log::warning('Connect work update refused.', ['platform' => mb_substr($caller, 0, 40), 'reason' => $reason]);

        return response()->json(['error' => $error], $status);
    }
}
