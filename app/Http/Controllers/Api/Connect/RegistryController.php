<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Services\Connect\Registry;
use App\Support\Input;
use App\Support\PlatformSecret;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * GET /api/connect/v1/registry (R-81): the one list of Dot platforms, for the platforms themselves. Server to server,
 * proved by the calling platform's own secret exactly as the code redemption and the platforms read are; the caller
 * names itself in the X-Dot-Platform header. The answer is the same for every caller and holds nothing about a
 * person or a company. It carries an ETag: a platform that sends it back as If-None-Match gets 304 and keeps its copy.
 */
class RegistryController extends Controller
{
    public function __invoke(Request $request, Registry $registry): JsonResponse|Response
    {
        abort_unless((bool) config('connect.enabled'), 404);

        $caller = Input::text($request->header('X-Dot-Platform'));

        if ($caller === '' || strlen($caller) > 40 || ! PlatformSecret::proves($request, $caller)) {
            return $this->refuse($caller, 'service secret missing or wrong', 401);
        }

        if (! PlatformSecret::live($caller)) {
            return $this->refuse($caller, 'platform not registered or not live', 403);
        }

        $answer = $registry->all();
        $etag = $registry->etag($answer);
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, max-age='.(int) config('connect.registry_max_age', 300)];

        if (in_array($etag, array_map('trim', explode(',', (string) $request->header('If-None-Match'))), true)) {
            return response('', 304, $headers);
        }

        return response()->json($answer, 200, $headers);
    }

    private function refuse(string $platform, string $reason, int $status): JsonResponse
    {
        Log::warning('Connect registry read refused.', ['platform' => mb_substr($platform, 0, 40), 'reason' => $reason]);

        return response()->json(['error' => 'invalid_request'], $status);
    }
}
