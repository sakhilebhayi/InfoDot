<?php

namespace App\Services\Gigs;

use App\Models\Gig;
use App\Models\GigDispute;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refactoring Phase 2e, from GigBoard: a review of a gig. One side opens it, the other answers once, and a moderator on neither side decides
 * how the held money is shared.
 */
final class GigDisputes
{
    public function __construct(private readonly GigNotifier $notifier, private readonly GigRules $rules, private readonly GigMoney $money) {}

    public function openDispute(User $actor, Gig $gig, string $reason): GigDispute
    {
        $side = match (true) {
            $this->rules->managesGig($actor, $gig) && $gig->status === Gig::DELIVERED => 'business',
            $this->rules->isEarner($actor, $gig) && $gig->status === Gig::IN_PROGRESS && $gig->change_requests > 0 => 'earner',
            default => throw new GigRefused('A review can be opened by the business on delivered work, or by the earner after changes were asked for.'),
        };

        $dispute = DB::transaction(function () use ($actor, $gig, $reason, $side) {
            $gig->forceFill(['status' => Gig::DISPUTED, 'auto_release_at' => null])->save();

            return GigDispute::updateOrCreate(['gig_id' => $gig->getKey()], [
                'opened_by_user_id' => $actor->getKey(), 'opened_by_side' => $side, 'reason' => $reason, 'reply' => null, 'status' => GigDispute::OPEN,
                'decided_by_user_id' => null, 'earner_cents' => null, 'refund_cents' => null, 'decision_note' => null, 'decided_at' => null,
            ]);
        });

        $this->money->log($gig, $actor, 'dispute_opened', ['side' => $side]);
        $this->notifier->disputed($gig, $actor);

        return $dispute;
    }

    /** The other side's answer to a review, once. */
    public function replyToDispute(User $actor, Gig $gig, string $reply): void
    {
        $dispute = $gig->dispute;

        if ($gig->status !== Gig::DISPUTED || $dispute === null || $dispute->status !== GigDispute::OPEN || $dispute->reply !== null) {
            throw new GigRefused('There is no open review waiting for your answer.');
        }

        $isOtherSide = $dispute->opened_by_side === 'business' ? $this->rules->isEarner($actor, $gig) : $this->rules->managesGig($actor, $gig);

        if (! $isOtherSide) {
            throw new GigRefused('Only the other side of this gig can answer the review.');
        }

        $dispute->forceFill(['reply' => $reply])->save();
        $this->money->log($gig, $actor, 'dispute_answered');
    }

    /**
     * A moderator who is on neither side decides how the held money is shared: `earnerCents` of the price goes to the earner, the rest of the price
     * goes back to the business, and the fee goes back too when the earner receives nothing.
     */
    public function decideDispute(User $moderator, Gig $gig, int $earnerCents, string $note): void
    {
        if (! $moderator->isModerator() || $this->rules->managesGig($moderator, $gig) || $this->rules->isEarner($moderator, $gig) || $moderator->belongsToTeam($gig->team)) {
            throw new GigRefused('A review is decided by a moderator who is on neither side of the gig.');
        }

        $dispute = $gig->dispute;

        if ($gig->status !== Gig::DISPUTED || $dispute === null || $dispute->status !== GigDispute::OPEN) {
            throw new GigRefused('This review is not open.');
        }

        if ($earnerCents < 0 || $earnerCents > $gig->price_cents) {
            throw new GigRefused('The earner\'s share must be between R0 and the gig price.');
        }

        $refund = ($gig->price_cents - $earnerCents) + ($earnerCents === 0 ? $gig->fee_cents : 0);

        $dispute->forceFill(['status' => GigDispute::DECIDED, 'decided_by_user_id' => $moderator->getKey(), 'earner_cents' => $earnerCents,
            'refund_cents' => $refund, 'decision_note' => $note, 'decided_at' => now()])->save();
        $this->money->log($gig, $moderator, 'dispute_decided', ['earner_cents' => $earnerCents, 'refund_cents' => $refund]);

        if ($refund > 0) {
            $gig->forceFill(['refund_key' => (string) Str::uuid(), 'refund_cents' => $refund])->save();
            $this->money->sendRefund($gig);
        }

        if ($earnerCents > 0) {
            $this->money->complete($gig, $moderator, 'dispute', $earnerCents);
        } else {
            $gig->forceFill(['status' => Gig::CANCELLED, 'cancelled_at' => now()])->save();
        }

        $this->notifier->disputeDecided($gig, $moderator);
    }
}
