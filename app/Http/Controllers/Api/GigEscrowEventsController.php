<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Earn\PartnerProgramme;
use App\Services\Gigs\GigBoard;
use App\Support\Knowledge\Signature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * POST /api/finance/gig-escrow-events: Dot.Finance's signed payment events about held gig payments (R-76 P1; contract in
 * docs/programme/R76_GIG_ESCROW_CONTRACT.md). Refused entirely while the secret is unset. Stored once by event id, so Finance may resend freely.
 * Processed whether or not the board is open: money that is already held must always settle.
 */
class GigEscrowEventsController extends Controller
{
    private const TYPES = ['charge.paid', 'charge.failed', 'release.succeeded', 'release.failed', 'refund.succeeded', 'refund.failed'];

    /** Payouts not tied to a gig (R-76 P4, partner commission): they carry a payout_ref and no gig_ref. */
    private const PAYOUT_TYPES = ['payout.succeeded', 'payout.failed'];

    public function __invoke(Request $request, GigBoard $board): JsonResponse
    {
        $secret = (string) config('gigs.payments.secret');

        if (! Signature::valid($secret, $request->header(Signature::TIMESTAMP_HEADER), $request->header(Signature::SIGNATURE_HEADER), $request->getContent(), (int) config('gigs.payments.signature_window', 300))) {
            return response()->json(['error' => 'invalid_request'], 401);
        }

        $event = json_decode($request->getContent(), true);
        $uuid = '/\A[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\z/';

        if (is_array($event) && in_array($event['type'] ?? null, self::PAYOUT_TYPES, true)) {
            if (! is_string($event['event_id'] ?? null) || ! preg_match($uuid, $event['event_id']) || ! is_string($event['payout_ref'] ?? null) || ! preg_match($uuid, $event['payout_ref'])) {
                return response()->json(['error' => 'invalid_event'], 422);
            }

            if (! Cache::add('gig-escrow-event:'.strtolower($event['event_id']), 1, now()->addDays(30))) {
                return response()->json(['ok' => true, 'outcome' => 'duplicate']);
            }

            return response()->json(['ok' => true, 'outcome' => app(PartnerProgramme::class)->payoutEvent($event['type'], strtolower($event['payout_ref']))]);
        }

        if (! is_array($event) || ! is_string($event['event_id'] ?? null) || ! preg_match($uuid, $event['event_id'])
            || ! in_array($event['type'] ?? null, self::TYPES, true) || ! is_string($event['gig_ref'] ?? null) || ! preg_match($uuid, $event['gig_ref'])
            || ! is_int($event['amount_cents'] ?? 0) || (isset($event['key']) && ! is_string($event['key']))) {
            return response()->json(['error' => 'invalid_event'], 422);
        }

        $outcome = $board->paymentEvent(['event_id' => strtolower($event['event_id']), 'type' => $event['type'], 'gig_ref' => strtolower($event['gig_ref']),
            'amount_cents' => (int) ($event['amount_cents'] ?? 0), 'key' => $event['key'] ?? null]);

        return response()->json(['ok' => true, 'outcome' => $outcome]);
    }
}
