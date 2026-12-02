<?php

namespace App\Services\Gigs;

use App\Models\Gig;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tells the two sides of a gig what happened (R-76 P1): a bell notice, and an email when the person chose email for gigs (SendNoticeEmail).
 * Each fact is one notice per person, so a repeat never tells twice, and nobody is told about their own act. Never able to fail what happened.
 */
class GigNotifier
{
    public function __construct(private readonly InAppNotices $notices) {}

    public function applied(Gig $gig, User $earner): void
    {
        foreach ($this->business($gig) as $person) {
            $this->tell($person, $gig, UserNotice::GIG_APPLICATION, 'applied:'.$earner->getKey(), $earner);
        }
    }

    public function chosen(Gig $gig, User $actor): void
    {
        $this->tell($gig->earner, $gig, UserNotice::GIG_CHOSEN, 'chosen:'.$gig->earner_user_id, $actor);
    }

    public function paid(Gig $gig): void
    {
        $this->tell($gig->earner, $gig, UserNotice::GIG_PAID, 'paid', null);
    }

    public function delivered(Gig $gig, User $actor): void
    {
        foreach ($this->business($gig) as $person) {
            $this->tell($person, $gig, UserNotice::GIG_DELIVERED, 'delivered:'.$gig->delivered_at?->getTimestamp(), $actor);
        }
    }

    public function changesRequested(Gig $gig, User $actor): void
    {
        $this->tell($gig->earner, $gig, UserNotice::GIG_CHANGES, 'changes:'.$gig->change_requests, $actor);
    }

    public function completed(Gig $gig, ?User $actor): void
    {
        $this->tell($gig->earner, $gig, UserNotice::GIG_COMPLETED, 'completed', $actor);

        foreach ($this->business($gig) as $person) {
            $this->tell($person, $gig, UserNotice::GIG_COMPLETED, 'completed', $actor);
        }
    }

    public function paidOut(Gig $gig): void
    {
        $this->tell($gig->earner, $gig, UserNotice::GIG_PAID_OUT, 'paid-out:'.$gig->release_key, null);
    }

    public function payoutFailed(Gig $gig): void
    {
        $this->tell($gig->earner, $gig, UserNotice::GIG_PAYOUT_FAILED, 'payout-failed:'.$gig->release_key, null);
    }

    public function disputed(Gig $gig, User $actor): void
    {
        $this->tell($gig->earner, $gig, UserNotice::GIG_DISPUTED, 'disputed', $actor);

        foreach ($this->business($gig) as $person) {
            $this->tell($person, $gig, UserNotice::GIG_DISPUTED, 'disputed', $actor);
        }

        $this->moderators($gig, 'dispute');
    }

    public function disputeDecided(Gig $gig, User $moderator): void
    {
        $this->tell($gig->earner, $gig, UserNotice::GIG_DISPUTE_DECIDED, 'decided', $moderator);

        foreach ($this->business($gig) as $person) {
            $this->tell($person, $gig, UserNotice::GIG_DISPUTE_DECIDED, 'decided', $moderator);
        }
    }

    public function cancelled(Gig $gig, ?User $actor): void
    {
        $this->tell($gig->earner, $gig, UserNotice::GIG_CANCELLED, 'cancelled', $actor);

        if ($actor === null || ! $this->isBusiness($gig, $actor)) {
            foreach ($this->business($gig) as $person) {
                $this->tell($person, $gig, UserNotice::GIG_CANCELLED, 'cancelled', $actor);
            }
        }
    }

    public function reported(Gig $gig, User $reporter): void
    {
        $this->moderators($gig, 'report:'.$reporter->getKey());
    }

    private function moderators(Gig $gig, string $ref): void
    {
        User::query()->where('is_moderator', true)->limit(50)->get()->each(function (User $m) use ($gig, $ref) {
            if (! $m->belongsToTeam($gig->team) && (int) $m->getKey() !== (int) $gig->earner_user_id) {
                $this->tell($m, $gig, UserNotice::GIG_QUEUE, $ref, null);
            }
        });
    }

    private function tell(?User $recipient, Gig $gig, string $kind, string $ref, ?User $actor): void
    {
        try {
            $this->notices->record($kind, $recipient, 'gig', (int) $gig->getKey(), 'gig:'.$gig->getKey().':'.$ref, $actor);
        } catch (Throwable $e) {
            Log::error('gigs.notice_failed', ['gig' => $gig->getKey(), 'kind' => $kind, 'exception' => $e::class]);
        }
    }

    /** @return list<User> the owner, administrators and managers of the business that posted the gig */
    private function business(Gig $gig): array
    {
        $team = $gig->team;

        if ($team === null) {
            return [];
        }

        return $team->allUsers()->filter(fn (User $u) => $this->isBusiness($gig, $u))->values()->all();
    }

    private function isBusiness(Gig $gig, User $user): bool
    {
        $team = $gig->team;

        return $team !== null && ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin') || $user->hasTeamRole($team, 'manager'));
    }
}
