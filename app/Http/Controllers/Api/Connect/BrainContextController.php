<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use App\Services\Brains\BrainContext;
use App\Services\Brains\Brains;
use App\Services\Connect\TokenVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * GET /api/connect/v1/companies/{uuid}/brain-context: the business context Dot.Brains answers from. Only with a Connect
 * token for InfoDot that Brains got for this person in this company (scope context.read), only for a company in the
 * Brains pilot, and only what this person may see. Anything else is a plain 404, so the endpoint says nothing about
 * which companies exist. Cached per company and person for 60 seconds: the host is shared.
 */
class BrainContextController extends Controller
{
    public function __invoke(Request $request, string $uuid, TokenVerifier $verifier, BrainContext $context): JsonResponse
    {
        abort_unless((bool) config('connect.enabled') && Brains::enabled(), 404);

        $claims = $verifier->onBehalf((string) $request->bearerToken(), 'infodot', Brains::KEY, 'context.read');

        if ($claims === null || ! Str::isUuid($uuid) || strtolower($claims['company']) !== strtolower($uuid)) {
            return $this->notFound('token missing, not for this company, or not context.read');
        }

        $person = User::where('uuid', $claims['sub'])->first();
        $company = Team::where('uuid', $uuid)->first();

        if ($person === null || $company === null || $person->isSuspended() || ! $person->belongsToTeam($company) || ! Brains::servesCompany($company)) {
            return $this->notFound('person or company not served');
        }

        $body = Cache::remember('brain-context:'.$company->id.':'.$person->id, 60, fn () => $context->for($company, $person));

        return response()->json($body, 200, ['Cache-Control' => 'no-store']);
    }

    private function notFound(string $reason): JsonResponse
    {
        Log::warning('Brains context read refused.', ['reason' => $reason]);

        return response()->json(['error' => 'not_found'], 404, ['Cache-Control' => 'no-store']);
    }
}
