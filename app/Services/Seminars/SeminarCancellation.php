<?php

namespace App\Services\Seminars;

use App\Models\Seminar;
use App\Models\UserNotice;
use Illuminate\Support\Facades\DB;

/**
 * Refactoring Phase 2h, from SeminarService: cancelling a seminar, by its host or through a moderator's removal. Everyone registered is
 * told, Dot Points for hosting are taken back, and the money is settled.
 */
final class SeminarCancellation
{
    public function __construct(private readonly SeminarAudience $audience, private readonly SeminarTickets $tickets) {}

    /**
     * @param  string  $refunds  all | complainants | none: who is refunded among people who paid. Only a moderator's removal of a seminar that
     *                           has already started uses anything but "all"; people part-way through paying are always released.
     * @param  list<int>  $refundUserIds  with "complainants", the people whose tickets are refunded
     */
    public function cancel(Seminar $seminar, string $refunds = 'all', array $refundUserIds = []): void
    {
        // Flip the status under the seminar's row lock and only once: a host and a moderator cancelling at the same moment would otherwise both
        // pass an unlocked status check and both send every refund. The refunds themselves are requested outside the lock (they are network calls).
        $wasPublished = DB::transaction(function () use ($seminar) {
            $locked = Seminar::whereKey($seminar->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status === Seminar::CANCELLED) {
                return null;
            }

            $was = $locked->isPublished();
            $locked->forceFill(['status' => Seminar::CANCELLED, 'cancelled_at' => now()])->save();

            return $was;
        });

        if ($wasPublished === null) {
            return;
        }

        $seminar->refresh();

        if ($wasPublished) {
            $this->audience->tell(UserNotice::SEMINAR_CANCELLED, $seminar, 'cancelled');
        }

        // If Dot Points were already queued for hosting this seminar, take them back (nothing happens when none were).
        app(SeminarHostPoints::class)->reverseIfAwarded($seminar);

        $this->tickets->settleCancelled($seminar, $refunds, $refundUserIds);
    }
}
