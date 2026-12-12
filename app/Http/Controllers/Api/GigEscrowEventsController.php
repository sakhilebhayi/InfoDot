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

    private const UUID = '/\A[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\z/';

    public function __invoke(Request $request, GigBoard $board): JsonResponse
    {
        if (! $this->signed($request)) {
            return response()->json(['error' => 'invalid_request'], 401);
        }

        $event = json_decode($request->getContent(), true);

        if (is_array($event) && in_array($event['type'] ?? null, self::PAYOUT_TYPES, true)) {
            return $this->payout($event);
        }

        if (! $this->isGigEvent($event)) {
            return $this->invalid();
        }

        $outcome = $board->paymentEvent(['event_id' => strtolower($event['event_id']), 'type' => $event['type'], 'gig_ref' => strtolower($event['gig_ref']),
            'amount_cents' => (int) ($event['amount_cents'] ?? 0), 'key' => $event['key'] ?? null]);

        return response()->json(['ok' => true, 'outcome' => $outcome]);
    }

    private function signed(Request $request): bool
    {
        return Signature::valid((string) config('gigs.payments.secret'), $request->header(Signature::TIMESTAMP_HEADER), $request->header(Signature::SIGNATURE_HEADER),
            $request->getContent(), (int) config('gigs.payments.signature_window', 300));
    }

    /**
     * A partner payout: stored once by event id (Finance may resend), then handed to the partner programme.
     *
     * @param  array<mixed>  $event
     */
    private function payout(array $event): JsonResponse
    {
        if (! self::isUuid($event['event_id'] ?? null) || ! self::isUuid($event['payout_ref'] ?? null)) {
            return $this->invalid();
        }

        if (! Cache::add('gig-escrow-event:'.strtolower($event['event_id']), 1, now()->addDays(30))) {
            return response()->json(['ok' => true, 'outcome' => 'duplicate']);
        }

        return response()->json(['ok' => true, 'outcome' => app(PartnerProgramme::class)->payoutEvent($event['type'], strtolower($event['payout_ref']))]);
    }

    /** @phpstan-assert-if-true array{event_id: string, type: string, gig_ref: string, amount_cents?: int, key?: string|null} $event */
    private function isGigEvent(mixed $event): bool
    {
        return is_array($event) && self::isUuid($event['event_id'] ?? null) && in_array($event['type'] ?? null, self::TYPES, true)
            && self::isUuid($event['gig_ref'] ?? null) && is_int($event['amount_cents'] ?? 0) && (! isset($event['key']) || is_string($event['key']));
    }

    /** @phpstan-assert-if-true string $value */
    private static function isUuid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::UUID, $value) === 1;
    }

    private function invalid(): JsonResponse
    {
        return response()->json(['error' => 'invalid_event'], 422);
    }
}
