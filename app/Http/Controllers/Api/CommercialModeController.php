<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Commercial\CommercialMode;
use App\Support\Knowledge\Signature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/commercial/mode: the commercial mode in force, for Dot.Finance, which reads it before it starts any payment with a live
 * Paystack key and refuses unless the answer is live. Signed with the licence secret Finance already holds, over the method and path
 * (Signature::readHeaders); refused entirely while that secret is unset. It carries no person, company or amount.
 */
class CommercialModeController extends Controller
{
    public function __invoke(Request $request, CommercialMode $mode): JsonResponse
    {
        $secret = (string) config('licensing.finance.secret');

        if (! Signature::validRead($secret, $request->header(Signature::TIMESTAMP_HEADER), $request->header(Signature::SIGNATURE_HEADER), $request->method(), $request->getPathInfo(), $request->getContent(), (int) config('commercial.signature_window', 300))) {
            return response()->json(['error' => 'invalid_request'], 401);
        }

        $current = $mode->current();

        return response()->json(['mode' => $current, 'live' => $current === CommercialMode::LIVE, 'forced_off' => $mode->forcedOff()])
            ->header('Cache-Control', 'no-store');
    }
}
