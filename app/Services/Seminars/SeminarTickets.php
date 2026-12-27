<?php

namespace App\Services\Seminars;

use App\Models\Seminar;
use App\Models\SeminarPayoutAccount;
use App\Models\SeminarRegistration;
use App\Models\SeminarTicketEvent;
use App\Models\SeminarTicketSale;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Commercial\CommercialMode;
use App\Services\Demo\DemoRegistry;
use App\Services\Knowledge\InAppNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Refactoring Phase 2h, from SeminarService: tickets and money. A place is held while the attendee pays and becomes a registration only when
 * Finance reports the payment verified; each of Finance's callbacks is applied once; refunds are marked as requested before they are sent,
 * so a request cut off part-way is asked again by `seminars:sweep-payments`.
 */
final class SeminarTickets
{
    public function __construct(private readonly InAppNotices $notices, private readonly FinanceMarketplace $finance) {}

    /**
     * Holds a place and starts the payment for a paid seminar. Returns the Paystack page to send the attendee to. The place is held for
     * a short time; it becomes a registration only when Finance reports the payment verified, never because the browser came back.
     */
    public function startCheckout(Seminar $seminar, User $user): string
    {
        $this->assertSelling($seminar, $user);

        $account = SeminarPayoutAccount::where('user_id', $seminar->host_id)->where('status', 'active')->first();

        [$reg, $reuse, $replaced] = DB::transaction(fn () => $this->holdPlace($seminar, $user));

        if ($reuse) {
            return $reg->checkout_url;
        }

        if ($replaced !== null) {
            try {
                $this->finance->cancel((string) $replaced);
            } catch (MarketplaceUnavailable) {
                // A payment still made on the old page is sent back when Finance reports it (applyTicketEvent).
            }
        }

        try {
            $ticket = $this->finance->createTicket($reg->ticket_ref, (int) $account?->finance_account_id, $user->email, (int) $reg->amount_cents, (string) $reg->currency, $seminar->title, url(config('seminars.paid.return_path', '/seminars').'/'.$seminar->id));
        } catch (MarketplaceUnavailable $e) {
            $reg->forceFill(['status' => SeminarRegistration::CANCELLED, 'payment_status' => 'free', 'hold_expires_at' => null])->save();

            throw ValidationException::withMessages(['seminar' => $e->getMessage()]);
        }

        $reg->forceFill(['checkout_url' => $ticket['authorization_url']])->save();

        return $ticket['authorization_url'];
    }

    /** Ticket sales are open, and this person may buy: not the host, and not a demonstration account. */
    private function assertSelling(Seminar $seminar, User $user): void
    {
        // The narrow switch: stops NEW ticket sales while refunds, Finance's callbacks and tickets already paid carry on. (SEMINARS_PAID_ENABLED=false
        // stops all of those too, which strands payments already in flight.)
        // Commercial readiness C2: no ticket is sold until an administrator puts InfoDot in live mode.
        if (! app(CommercialMode::class)->isLive()) {
            throw ValidationException::withMessages(['seminar' => 'Paid tickets are not on sale yet. Nothing has been charged.']);
        }

        if (! config('seminars.paid.checkout_enabled', true)) {
            throw ValidationException::withMessages(['seminar' => 'Ticket sales are paused for a short while. Please try again later. Tickets already bought are not affected.']);
        }

        if ($seminar->host_id === $user->id) {
            throw ValidationException::withMessages(['seminar' => 'You are hosting this seminar.']);
        }

        // A demonstration account (R-49) is a fictional person: no payment is ever started for it.
        if (app(DemoRegistry::class)->isDemoUser($user)) {
            throw ValidationException::withMessages(['seminar' => 'Demonstration accounts cannot buy tickets.']);
        }
    }

    /**
     * Under the seminar's row lock: hold a place for this person, or hand back the payment page already being used. Returns the
     * registration, whether its page is reused, and an earlier unpaid reference this one replaces.
     *
     * @return array{0: SeminarRegistration, 1: bool, 2: ?string}
     */
    private function holdPlace(Seminar $seminar, User $user): array
    {
        $locked = Seminar::whereKey($seminar->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isPublished() || $locked->hasEnded() || ! $locked->isPaid()) {
            throw ValidationException::withMessages(['seminar' => 'This seminar is not open for tickets.']);
        }

        $existing = SeminarRegistration::where('seminar_id', $locked->id)->where('user_id', $user->id)->first();

        if ($existing && $existing->status === SeminarRegistration::REGISTERED) {
            throw ValidationException::withMessages(['seminar' => 'You already have a ticket.']);
        }

        // One row holds a person's ticket for a seminar. While money from an earlier ticket is still held or on its way back, a new
        // checkout would overwrite the reference Finance confirms against and the record of what was paid.
        if ($existing && in_array($existing->payment_status, ['paid', 'partially_refunded'], true)) {
            throw ValidationException::withMessages(['seminar' => $existing->refund_requested_at !== null || $existing->refund_pending_cents !== null
                ? 'The refund for your earlier ticket is still on its way. You can buy a new ticket once it has arrived.'
                : 'You already paid for a ticket to this seminar and gave up your place after the refund deadline, so a new ticket cannot be bought.']);
        }

        if ($existing && $existing->status === SeminarRegistration::PENDING_PAYMENT && $existing->hold_expires_at?->isFuture()) {
            if ($existing->checkout_url) {
                return [$existing, true, null];
            }

            // The first request is still asking Finance for the payment page. A second one now would make a second ticket reference and
            // overwrite the first, and a payment made on the first would match no registration. Wait for it (a minute at most).
            if ($existing->updated_at?->gt(now()->subMinute())) {
                throw ValidationException::withMessages(['seminar' => 'Your ticket is being prepared. Wait a moment and try again.']);
            }
        }

        $taken = SeminarRegistration::where('seminar_id', $locked->id)->where(fn ($q) => $q->where('status', SeminarRegistration::REGISTERED)
            ->orWhere(fn ($q) => $q->where('status', SeminarRegistration::PENDING_PAYMENT)->where('hold_expires_at', '>', now())))
            ->where('user_id', '!=', $user->id)->count();

        if ($locked->capacity !== null && $taken >= $locked->capacity) {
            throw ValidationException::withMessages(['seminar' => 'This seminar is full.']);
        }

        // An earlier, unpaid checkout whose reference is about to be replaced: its payment page may still be open.
        $replaced = $existing && in_array($existing->payment_status, ['pending', 'free'], true) ? $existing->ticket_ref : null;

        $reg = SeminarRegistration::updateOrCreate(['seminar_id' => $locked->id, 'user_id' => $user->id], [
            'status' => SeminarRegistration::PENDING_PAYMENT, 'payment_status' => 'pending', 'attended_at' => null,
            'ticket_ref' => 'sem'.$locked->id.'-u'.$user->id.'-'.Str::lower(Str::random(10)),
            'amount_cents' => $locked->price_cents, 'currency' => $locked->currency, 'checkout_url' => null,
            'hold_expires_at' => now()->addMinutes((int) config('seminars.paid.hold_minutes', 30)),
            'paid_at' => null, 'refund_requested_at' => null, 'refunded_at' => null,
            // A new ticket starts clean: what was refunded or disputed belonged to the earlier, fully refunded one.
            'refunded_cents' => 0, 'refund_pending_cents' => null, 'dispute_status' => null, 'disputed_at' => null,
        ]);

        return [$reg, false, $replaced];
    }

    /**
     * Applies one signed callback from Finance. Each (event, ticket) is applied once. The amount and currency must equal what was asked
     * for; anything else is recorded and left for a person to look at. @return string applied|duplicate|unknown|mismatch|ignored
     */
    public function applyTicketEvent(string $event, string $ticketRef, int $amountCents, string $currency, array $extra = []): string
    {
        if (! in_array($event, ['ticket.paid', 'ticket.refunded', 'ticket.disputed', 'ticket.dispute_resolved'], true)) {
            return 'ignored';
        }

        $refKey = match ($event) {
            'ticket.refunded' => mb_substr((string) ($extra['refund_key'] ?? 'full-'.(int) ($extra['refunded_total_cents'] ?? $amountCents)), 0, 64),
            'ticket.dispute_resolved' => mb_substr((string) ($extra['outcome'] ?? ''), 0, 64),
            default => '',
        };

        return DB::transaction(function () use ($event, $ticketRef, $amountCents, $currency, $extra, $refKey) {
            if (SeminarTicketEvent::where('event', $event)->where('ticket_ref', $ticketRef)->where('ref_key', $refKey)->exists()) {
                return 'duplicate';
            }

            // Lock order everywhere is seminar first, then registration (register, unregister, checkout and cancel do the same). Locking the
            // registration first here could deadlock with a person's own checkout or cancel at the same moment.
            $seminarId = SeminarRegistration::where('ticket_ref', $ticketRef)->value('seminar_id');
            $seminar = $seminarId ? Seminar::whereKey($seminarId)->lockForUpdate()->first() : null;
            $reg = $seminar ? SeminarRegistration::where('ticket_ref', $ticketRef)->lockForUpdate()->first() : null;
            $outcome = 'unknown';

            // Money arrived for a reference InfoDot issued but no longer holds (the checkout was started again and replaced it).
            // There is no ticket to give, so it goes back. The event is recorded below, so a repeat does not ask twice.
            // A reference the registration no longer carries, but which was a sale: the person bought again after it was refunded. What
            // Finance says about it now belongs to that sale alone and never touches the person's current place.
            $earlier = $reg ? null : SeminarTicketSale::where('ticket_ref', $ticketRef)->lockForUpdate()->first();

            if ($earlier) {
                $outcome = $amountCents !== (int) $earlier->amount_cents || strtoupper($currency) !== strtoupper((string) $earlier->currency)
                    ? 'mismatch'
                    : $this->applyToEarlierSale($earlier, $event, $extra);
            }

            if (! $reg && ! $earlier && $event === 'ticket.paid' && preg_match('/^sem\d+-u\d+-[a-z0-9]{10}$/', $ticketRef) === 1) {
                Log::warning('Seminar payment arrived for a ticket reference that was replaced; asking for it to be refunded.', ['ticket_ref' => $ticketRef]);

                DB::afterCommit(function () use ($ticketRef) {
                    try {
                        $this->finance->refund($ticketRef);
                    } catch (MarketplaceUnavailable $e) {
                        Log::error('Seminar payment for a replaced ticket reference could not be sent back; refund it by hand.', ['ticket_ref' => $ticketRef, 'reason' => mb_substr($e->getMessage(), 0, 200)]);
                    }
                });
            }

            if ($reg) {
                if ($amountCents !== (int) $reg->amount_cents || strtoupper($currency) !== strtoupper((string) $reg->currency)) {
                    Log::warning('Seminar ticket callback did not match what was asked for.', ['ticket_ref' => $ticketRef, 'event' => $event]);
                    $outcome = 'mismatch';
                } else {
                    $outcome = match ($event) {
                        'ticket.paid' => $this->markPaid($reg, $seminar),
                        'ticket.refunded' => $this->applyRefund($reg, $seminar, $extra, $refKey),
                        'ticket.disputed' => $this->applyDispute($reg, $seminar),
                        default => $this->applyDisputeResolution($reg, $seminar, (string) ($extra['outcome'] ?? 'other')),
                    };
                }
            }

            SeminarTicketEvent::create(['event' => $event, 'ticket_ref' => $ticketRef, 'ref_key' => $refKey, 'outcome' => $outcome]);

            return $outcome;
        });
    }

    /** Finance confirmed money went back. A repeat key is a repeat; a total that does not add up is refused. */
    private function applyRefund(SeminarRegistration $reg, Seminar $seminar, array $extra, string $refKey): string
    {
        $total = (int) ($extra['refunded_total_cents'] ?? $reg->amount_cents);
        $now = $total - (int) $reg->refunded_cents; // the amount this confirmation adds
        $given = (int) ($extra['refund_amount_cents'] ?? $now);

        if ($given < 1 || $total > (int) $reg->amount_cents || $total <= (int) $reg->refunded_cents) {
            Log::warning('Seminar refund callback did not add up.', ['ticket_ref' => $reg->ticket_ref]);

            return 'mismatch';
        }

        $sale = $this->saleOf($reg);
        DB::table('seminar_refund_lines')->insert(['registration_id' => $reg->id, 'sale_id' => $sale?->id, 'seminar_id' => $seminar->id, 'host_id' => $seminar->host_id, 'amount_cents' => $now, 'reason' => 'refund', 'created_at' => now()]);
        $full = $total >= (int) $reg->amount_cents;
        $sale?->forceFill(['refunded_cents' => $total, 'refunded_at' => now(), 'state' => $full ? SeminarTicketSale::REFUNDED : SeminarTicketSale::PARTIALLY_REFUNDED])->save();
        $reg->forceFill(array_filter([
            'refunded_cents' => $total, 'refunded_at' => now(), 'refund_pending_cents' => null, 'hold_expires_at' => null,
            'payment_status' => $full ? 'refunded' : 'partially_refunded', 'status' => $full ? SeminarRegistration::CANCELLED : null,
        ], fn ($v) => $v !== null))->save();

        $this->notices->record(UserNotice::SEMINAR_REFUNDED, User::find($reg->user_id), 'seminar', $seminar->id, 'seminar:'.$seminar->id.':refund:'.$refKey);

        return 'applied';
    }

    private function applyDispute(SeminarRegistration $reg, Seminar $seminar): string
    {
        $reg->forceFill(['dispute_status' => 'open', 'disputed_at' => now()])->save();
        $this->notices->record(UserNotice::SEMINAR_DISPUTE, User::find($seminar->host_id), 'seminar', $seminar->id, 'seminar:'.$seminar->id.':dispute:'.$reg->id);

        return 'applied';
    }

    /** A lost dispute takes the ticket back (the place goes) and reverses the commission on what is left; a won one changes nothing else. */
    private function applyDisputeResolution(SeminarRegistration $reg, Seminar $seminar, string $outcome): string
    {
        $outcome = in_array($outcome, ['won', 'lost'], true) ? $outcome : 'other';
        $reg->dispute_status = $outcome;

        if ($outcome === 'lost') {
            $sale = $this->saleOf($reg);

            if ($reg->refundableCents() > 0) {
                DB::table('seminar_refund_lines')->insert(['registration_id' => $reg->id, 'sale_id' => $sale?->id, 'seminar_id' => $seminar->id, 'host_id' => $seminar->host_id, 'amount_cents' => $reg->refundableCents(), 'reason' => 'chargeback', 'created_at' => now()]);
            }

            $sale?->forceFill(['state' => SeminarTicketSale::CHARGEBACK])->save();

            $reg->payment_status = 'chargeback';
            $reg->status = SeminarRegistration::CANCELLED;
        }

        $reg->save();

        return 'applied';
    }

    private function markPaid(SeminarRegistration $reg, Seminar $seminar): string
    {
        if ($reg->payment_status === 'paid' || $reg->payment_status === 'refunded') {
            return 'applied';
        }

        $reg->forceFill(['payment_status' => 'paid', 'paid_at' => now()])->save();

        // The sale itself: one row per checkout that was paid, which the registration row (reused when a person buys again) cannot be.
        $sale = SeminarTicketSale::firstOrCreate(['ticket_ref' => (string) $reg->ticket_ref], [
            'registration_id' => $reg->id, 'seminar_id' => $seminar->id, 'user_id' => $reg->user_id, 'amount_cents' => (int) $reg->amount_cents,
            'currency' => (string) ($reg->currency ?: config('seminars.paid.currency', 'ZAR')), 'state' => SeminarTicketSale::PAID, 'paid_at' => $reg->paid_at,
        ]);

        $taken = SeminarRegistration::where('seminar_id', $seminar->id)->where('status', SeminarRegistration::REGISTERED)->where('id', '!=', $reg->id)->count();
        $roomLeft = $seminar->capacity === null || $taken < $seminar->capacity;

        if ($seminar->isPublished() && ! $seminar->hasEnded() && $roomLeft) {
            $reg->forceFill(['status' => SeminarRegistration::REGISTERED, 'hold_expires_at' => null])->save();

            return 'applied';
        }

        // Paid after the seminar was cancelled or ended, or after the place went to someone else: the money goes back.
        $reg->forceFill(['status' => SeminarRegistration::CANCELLED, 'refund_requested_at' => now()])->save();
        $sale->forceFill(['refund_requested_at' => now()])->save();
        DB::afterCommit(fn () => $this->requestRefund($reg));

        return 'applied';
    }

    /**
     * The host refunds part of one ticket. Sent to Finance with a key so a retry is the same refund; the ticket changes only when
     * Finance confirms. Not possible while the ticket is disputed or once it is fully refunded.
     */
    public function hostRefund(Seminar $seminar, SeminarRegistration $reg, int $cents): void
    {
        $key = null;

        DB::transaction(function () use ($seminar, $reg, $cents, &$key) {
            $locked = SeminarRegistration::whereKey($reg->id)->lockForUpdate()->firstOrFail();

            if ($locked->seminar_id !== $seminar->id || ! in_array($locked->payment_status, ['paid', 'partially_refunded'], true) || $locked->dispute_status === 'open') {
                throw ValidationException::withMessages(['refund' => 'This ticket cannot be refunded now.']);
            }

            // One refund at a time: a second submit (a double click) would otherwise be a second, differently keyed request to Finance.
            if ($locked->refund_pending_cents !== null) {
                throw ValidationException::withMessages(['refund' => 'A refund for this ticket is already on its way. Wait until it is confirmed.']);
            }

            if ($cents < 1 || $cents > $locked->refundableCents()) {
                throw ValidationException::withMessages(['refund' => 'Enter an amount between R0.01 and '.Seminar::money($locked->refundableCents()).'.']);
            }

            $locked->forceFill(['refund_seq' => $locked->refund_seq + 1, 'refund_pending_cents' => $cents])->save();
            $key = 'rf-'.$locked->id.'-'.$locked->refund_seq;
        });

        try {
            $this->finance->refund((string) $reg->ticket_ref, $cents, $key);
        } catch (MarketplaceUnavailable $e) {
            SeminarRegistration::whereKey($reg->id)->update(['refund_pending_cents' => null]);

            throw ValidationException::withMessages(['refund' => $e->getMessage()]);
        }
    }

    /**
     * The money side of a cancellation: everyone who paid is refunded (or only those `$refunds` names), and anyone part-way through paying
     * is released.
     *
     * @param  string  $refunds  all | complainants | none
     * @param  list<int>  $refundUserIds  with "complainants", the people whose tickets are refunded
     */
    public function settleCancelled(Seminar $seminar, string $refunds, array $refundUserIds): void
    {
        // Everyone who paid is refunded in full; anyone part-way through paying is released.
        // A ticket the host already refunded in part still holds the rest of the buyer's money.
        $regs = SeminarRegistration::where('seminar_id', $seminar->id)->whereIn('payment_status', ['paid', 'partially_refunded', 'pending'])->get();
        $refundable = $regs->filter(fn ($r) => $r->payment_status !== 'pending'
            && ! ($refunds === 'none' || ($refunds === 'complainants' && ! in_array($r->user_id, $refundUserIds, true))));

        // Mark every refund as requested BEFORE the first call to Finance. Each call can take seconds; if this request is cut off part-way
        // (a PHP time limit), the rest are already marked and `seminars:sweep-payments` asks Finance for them. Marked afterwards, they would be
        // forgotten: paid, with no refund requested.
        SeminarRegistration::whereIn('id', $refundable->pluck('id'))->whereNull('refund_requested_at')->update(['refund_requested_at' => now()]);
        SeminarTicketSale::whereIn('ticket_ref', $refundable->pluck('ticket_ref')->filter()->all())->whereNull('refund_requested_at')->update(['refund_requested_at' => now()]);

        foreach ($regs as $reg) {
            if ($reg->payment_status !== 'pending') {
                if ($refundable->contains('id', $reg->id)) {
                    $this->requestRefund($reg->fresh());
                }
            } else {
                $reg->forceFill(['status' => SeminarRegistration::CANCELLED, 'payment_status' => 'free', 'hold_expires_at' => null, 'checkout_url' => null])->save();

                try {
                    $this->finance->cancel((string) $reg->ticket_ref);
                } catch (MarketplaceUnavailable) {
                }
            }
        }
    }

    /** Asks Finance for whatever of this ticket is still held: all of it, or the rest after a part refund. */
    public function requestRefund(SeminarRegistration $reg): void
    {
        $this->askFinanceToRefund((string) $reg->ticket_ref, (int) $reg->refunded_cents, $reg->refundableCents(), (int) $reg->id);
    }

    /** A full refund when nothing has gone back yet; otherwise the rest, keyed so a repeat is the same request. */
    private function askFinanceToRefund(string $ticketRef, int $refundedCents, int $refundableCents, int $registrationId): void
    {
        try {
            $refundedCents > 0
                ? $this->finance->refund($ticketRef, $refundableCents, 'rest-'.$registrationId)
                : $this->finance->refund($ticketRef);
        } catch (MarketplaceUnavailable) {
            // Left marked as requested; seminars:sweep-payments asks again.
        }
    }

    /** The sale behind the ticket a registration holds now, or null (a free place, or a payment not confirmed yet). */
    public function saleOf(SeminarRegistration $reg): ?SeminarTicketSale
    {
        return $reg->ticket_ref === null ? null : SeminarTicketSale::where('ticket_ref', $reg->ticket_ref)->first();
    }

    /**
     * A callback about a sale the person has since replaced by buying again. Only the sale's own money record changes: a refund that adds
     * up, or a lost dispute. @param  array<string, mixed>  $extra
     */
    private function applyToEarlierSale(SeminarTicketSale $sale, string $event, array $extra): string
    {
        $hostId = Seminar::whereKey($sale->seminar_id)->value('host_id');

        if ($event === 'ticket.refunded') {
            $total = (int) ($extra['refunded_total_cents'] ?? $sale->amount_cents);
            $adds = $total - (int) $sale->refunded_cents;

            if ($adds < 1 || $total > (int) $sale->amount_cents || $hostId === null) {
                Log::warning('Seminar refund callback for an earlier sale did not add up.', ['ticket_ref' => $sale->ticket_ref]);

                return 'mismatch';
            }

            DB::table('seminar_refund_lines')->insert(['registration_id' => $sale->registration_id, 'sale_id' => $sale->id, 'seminar_id' => $sale->seminar_id, 'host_id' => $hostId, 'amount_cents' => $adds, 'reason' => 'refund', 'created_at' => now()]);
            $sale->forceFill(['refunded_cents' => $total, 'refunded_at' => now(), 'state' => $total >= (int) $sale->amount_cents ? SeminarTicketSale::REFUNDED : SeminarTicketSale::PARTIALLY_REFUNDED])->save();

            return 'applied';
        }

        if ($event === 'ticket.dispute_resolved' && ($extra['outcome'] ?? null) === 'lost' && $hostId !== null) {
            if ($sale->refundableCents() > 0) {
                DB::table('seminar_refund_lines')->insert(['registration_id' => $sale->registration_id, 'sale_id' => $sale->id, 'seminar_id' => $sale->seminar_id, 'host_id' => $hostId, 'amount_cents' => $sale->refundableCents(), 'reason' => 'chargeback', 'created_at' => now()]);
            }

            $sale->forceFill(['state' => SeminarTicketSale::CHARGEBACK])->save();

            return 'applied';
        }

        return 'ignored';
    }

    /** Places held for payment that ran out of time are given back, and Finance is told not to take a late payment. */
    public function expireHolds(): int
    {
        $n = 0;

        foreach (SeminarRegistration::where('status', SeminarRegistration::PENDING_PAYMENT)->where('hold_expires_at', '<', now())->get() as $reg) {
            // Release only if the row is still an unpaid, expired hold at the moment of the update. A payment confirmed since the list was read
            // (the callback runs in another request) must not be overwritten.
            $released = SeminarRegistration::whereKey($reg->id)->where('status', SeminarRegistration::PENDING_PAYMENT)->where('payment_status', 'pending')
                ->where('hold_expires_at', '<', now())
                ->update(['status' => SeminarRegistration::CANCELLED, 'payment_status' => 'free', 'hold_expires_at' => null, 'checkout_url' => null]);

            if ($released === 0) {
                continue;
            }

            $n++;

            try {
                $this->finance->cancel((string) $reg->ticket_ref);
            } catch (MarketplaceUnavailable) {
                // A late payment would be refunded by markPaid().
            }
        }

        return $n;
    }

    /** Asks again for refunds that were requested but not yet confirmed, sale by sale. Finance treats a repeat as the same request. */
    public function retryRefunds(): int
    {
        $n = 0;

        foreach (SeminarTicketSale::whereIn('state', SeminarTicketSale::HOLDING)->whereNotNull('refund_requested_at')->where('refund_requested_at', '<', now()->subMinutes(10))->get() as $sale) {
            $this->askFinanceToRefund($sale->ticket_ref, (int) $sale->refunded_cents, $sale->refundableCents(), (int) $sale->registration_id);
            $n++;
        }

        return $n;
    }

    /** @return array{tickets: int, gross_cents: int, platform_cents: int, host_cents: int} what the host has taken, before Paystack's fee */
    public function hostRevenue(Seminar $seminar): array
    {
        $kept = SeminarTicketSale::where('seminar_id', $seminar->id)->whereIn('state', SeminarTicketSale::HOLDING)->whereNull('refund_requested_at')
            ->get(['amount_cents', 'refunded_cents'])->map(fn ($r) => (int) $r->amount_cents - (int) $r->refunded_cents);
        $pct = (int) config('seminars.paid.platform_percent', 10);
        $platform = (int) $kept->sum(fn ($c) => (int) floor($c * $pct / 100 + 0.5));

        return ['tickets' => $kept->count(), 'gross_cents' => (int) $kept->sum(), 'platform_cents' => $platform, 'host_cents' => (int) $kept->sum() - $platform];
    }
}
