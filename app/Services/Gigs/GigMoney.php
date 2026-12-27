<?php

namespace App\Services\Gigs;

use App\Models\Gig;
use App\Models\GigApplication;
use App\Models\GigEvent;
use App\Models\GigPaymentEvent;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Refactoring Phase 2e, from GigBoard: the money side of a gig. Completing a gig and asking Finance to pay the earner, refunding the business,
 * ending a gig without work, paying out a delivery nobody answered, and settling Dot.Finance's signed events. The money rules are GigBoard's.
 */
final class GigMoney
{
    public function __construct(private readonly GigPayments $payments, private readonly GigNotifier $notifier, private readonly GigRules $rules) {}

    /** Pays out a delivered gig whose window has passed without an answer. Safe to call on every page view. */
    public function releaseIfDue(Gig $gig): bool
    {
        if ($gig->status === Gig::COMPLETED && $gig->release_key !== null && $gig->release_sent_at === null && $gig->release_failed_at === null) {
            $this->sendRelease($gig);   // an earlier attempt could not reach Finance: try again
        }

        if ($gig->status !== Gig::DELIVERED || $gig->auto_release_at === null || $gig->auto_release_at->isFuture()) {
            return false;
        }

        $done = DB::transaction(function () use ($gig) {
            $fresh = Gig::whereKey($gig->getKey())->lockForUpdate()->first();

            if ($fresh === null || $fresh->status !== Gig::DELIVERED || $fresh->auto_release_at === null || $fresh->auto_release_at->isFuture()) {
                return false;
            }

            $fresh->forceFill(['status' => Gig::COMPLETED, 'completed_at' => now(), 'completed_how' => 'automatic', 'release_key' => (string) Str::uuid(), 'release_cents' => $fresh->price_cents])->save();
            $gig->setRawAttributes($fresh->getAttributes(), true);

            return true;
        });

        if ($done) {
            $this->log($gig, null, 'completed', ['how' => 'automatic']);
            $this->sendRelease($gig);
            $this->notifier->completed($gig, null);
        }

        return $done;
    }

    /** @param iterable<Gig> $gigs */
    public function releaseDue(iterable $gigs): int
    {
        $count = 0;

        foreach ($gigs as $gig) {
            $count += $this->releaseIfDue($gig) ? 1 : 0;
        }

        return $count;
    }

    /**
     * One signed event from Dot.Finance. Stored once by event id; a repeat returns 'duplicate' and changes nothing.
     *
     * @param  array{event_id: string, type: string, gig_ref: string, amount_cents?: int, key?: ?string}  $event
     */
    public function paymentEvent(array $event): string
    {
        $gig = Gig::where('uuid', $event['gig_ref'])->first();

        try {
            $row = GigPaymentEvent::create(['event_id' => $event['event_id'], 'type' => $event['type'], 'gig_ref' => $event['gig_ref'],
                'amount_cents' => (int) ($event['amount_cents'] ?? 0), 'key' => $event['key'] ?? null, 'created_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        $outcome = $gig === null ? 'unknown_gig' : $this->settleGigPaymentEvent($gig, $event['type'], (int) ($event['amount_cents'] ?? 0), $event['key'] ?? null);
        $row->forceFill(['outcome' => $outcome])->save();

        return $outcome;
    }

    private function settleGigPaymentEvent(Gig $gig, string $type, int $amount, ?string $key): string
    {
        return match ($type) {
            'charge.paid' => $this->chargePaid($gig, $amount),
            'charge.failed' => $this->chargeFailed($gig),
            'release.succeeded' => $this->releaseSucceeded($gig, $amount, $key),
            'release.failed' => $this->releaseFailed($gig, $key),
            'refund.succeeded' => $this->refundSucceeded($gig, $amount),
            'refund.failed' => $this->refundFailed($gig),
            default => 'unknown_type',
        };
    }

    /** The business paid: the money is held and the work starts. Paid after the gig ended, everything goes straight back. */
    private function chargePaid(Gig $gig, int $amount): string
    {
        if ($amount !== $gig->totalCents()) {
            Log::warning('gigs.paid_amount_mismatch', ['gig' => $gig->getKey()]);

            return 'amount_mismatch';
        }

        if ($gig->status === Gig::CANCELLED) {
            // Paid after the gig ended: everything goes straight back.
            $gig->forceFill(['refund_key' => (string) Str::uuid(), 'refund_cents' => $gig->totalCents(), 'paid_at' => now()])->save();
            $this->sendRefund($gig);

            return 'refunded_late_payment';
        }

        if ($gig->status !== Gig::AWAITING_PAYMENT) {
            return 'ignored';
        }

        DB::transaction(function () use ($gig) {
            $gig->forceFill(['status' => Gig::IN_PROGRESS, 'paid_at' => now()])->save();
            GigApplication::where('gig_id', $gig->getKey())->where('status', GigApplication::PENDING)->update(['status' => GigApplication::DECLINED, 'updated_at' => now()]);
        });
        $this->log($gig, null, 'paid');
        $this->notifier->paid($gig);

        return 'held';
    }

    private function chargeFailed(Gig $gig): string
    {
        $this->log($gig, null, 'payment_failed');

        return 'noted';
    }

    /** The earner was paid. An event for an earlier payout attempt (another key) changes nothing. */
    private function releaseSucceeded(Gig $gig, int $amount, ?string $key): string
    {
        if ($key !== null && $key !== $gig->release_key) {
            return 'stale_key';
        }

        $gig->forceFill(['released_at' => now()])->save();
        $this->log($gig, null, 'paid_out', ['cents' => $amount]);
        $this->notifier->paidOut($gig);

        return 'released';
    }

    private function releaseFailed(Gig $gig, ?string $key): string
    {
        if ($key !== null && $key !== $gig->release_key) {
            return 'stale_key';
        }

        $gig->forceFill(['release_failed_at' => now()])->save();
        $this->log($gig, null, 'payout_failed');
        $this->notifier->payoutFailed($gig);

        return 'release_failed';
    }

    private function refundSucceeded(Gig $gig, int $amount): string
    {
        $gig->forceFill(['refunded_at' => now()])->save();
        $this->log($gig, null, 'refunded', ['cents' => $amount]);

        return 'refunded';
    }

    private function refundFailed(Gig $gig): string
    {
        $this->log($gig, null, 'refund_failed');
        Log::error('gigs.refund_failed', ['gig' => $gig->getKey()]);

        return 'refund_failed';
    }

    public function complete(Gig $gig, ?User $actor, string $how, int $earnerCents): void
    {
        $gig->forceFill(['status' => Gig::COMPLETED, 'completed_at' => now(), 'completed_how' => $how, 'auto_release_at' => null,
            'release_key' => (string) Str::uuid(), 'release_cents' => $earnerCents])->save();
        $this->log($gig, $actor, 'completed', ['how' => $how]);
        $this->sendRelease($gig);

        if ($how !== 'dispute') {
            $this->notifier->completed($gig, $actor);
        }
    }

    /** Asks Finance to pay the earner. A failure to reach Finance leaves release_sent_at empty, and the next view of the gig tries again. */
    public function sendRelease(Gig $gig): void
    {
        $recipient = $gig->earner ? $this->rules->earnerProfile($gig->earner)?->payout_recipient_id : null;

        if ($recipient === null || $gig->release_key === null || $gig->release_cents <= 0) {
            return;
        }

        try {
            $this->payments->release($gig->uuid, (int) $recipient, $gig->release_cents, $gig->release_key);
            $gig->forceFill(['release_sent_at' => now()])->save();
        } catch (GigRefused) {
            Log::warning('gigs.release_not_sent', ['gig' => $gig->getKey()]);
        }
    }

    public function sendRefund(Gig $gig): void
    {
        if ($gig->refund_key === null || $gig->refund_cents <= 0) {
            return;
        }

        try {
            $this->payments->refund($gig->uuid, $gig->refund_cents, $gig->refund_key);
            $gig->forceFill(['refund_sent_at' => now()])->save();
        } catch (GigRefused) {
            Log::warning('gigs.refund_not_sent', ['gig' => $gig->getKey()]);
        }
    }

    public function refundAll(Gig $gig, User $actor, string $why): void
    {
        $gig->forceFill(['status' => Gig::CANCELLED, 'cancelled_at' => now(), 'auto_release_at' => null, 'refund_key' => (string) Str::uuid(), 'refund_cents' => $gig->totalCents()])->save();
        $this->log($gig, $actor, $why);
        $this->sendRefund($gig);
        $this->notifier->cancelled($gig, $actor);
    }

    public function endWithoutWork(Gig $gig, ?User $actor, string $why): void
    {
        DB::transaction(function () use ($gig) {
            $gig->forceFill(['status' => Gig::CANCELLED, 'cancelled_at' => now()])->save();
            GigApplication::where('gig_id', $gig->getKey())->where('status', GigApplication::PENDING)->update(['status' => GigApplication::DECLINED, 'updated_at' => now()]);
        });
        $this->log($gig, $actor, $why);
        $this->notifier->cancelled($gig, $actor);
    }

    /** @param array<string, mixed> $detail */
    public function log(Gig $gig, ?User $actor, string $type, array $detail = []): void
    {
        GigEvent::create(['gig_id' => $gig->getKey(), 'actor_user_id' => $actor?->getKey(), 'type' => $type, 'detail' => $detail ?: null, 'created_at' => now()]);
    }
}
