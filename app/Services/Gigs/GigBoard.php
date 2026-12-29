<?php

namespace App\Services\Gigs;

use App\Models\EarnerProfile;
use App\Models\Gig;
use App\Models\GigApplication;
use App\Models\GigBlock;
use App\Models\GigDispute;
use App\Models\GigRating;
use App\Models\GigReport;
use App\Models\Team;
use App\Models\User;
use App\Support\Processes\Rhythm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything that happens to a gig (R-76 P1), in one place so every screen and Finance's events go through the same checks.
 *
 * Money rules (binding, from the R-76 brief): the business pays the posted price plus InfoDot's fee into a payment Dot.Finance holds; the earner
 * never pays anything; the earner is paid the whole posted price when the business accepts the work, when the business has not answered within the
 * auto-payout window after delivery, or as a moderator decides a dispute. InfoDot never asks anyone to pay another person directly.
 *
 * No scheduled job is needed (the owner's essential-only cron): a payout that is due is made the next time anyone opens the gig or a gig list, when
 * Finance sends an event, or by `gigs:release-due` when full cron runs again.
 *
 * Refactoring Phase 2e: who may do what is GigRules, the money side is GigMoney and reviews are GigDisputes. This class keeps the rest and stays
 * the one door every screen, Finance's events and the release command use.
 */
class GigBoard
{
    public function __construct(private readonly GigPayments $payments, private readonly GigNotifier $notifier, private readonly GigRules $rules, private readonly GigMoney $money, private readonly GigDisputes $disputes) {}

    public function becomeEarner(User $user): EarnerProfile
    {
        $profile = EarnerProfile::firstOrNew(['user_id' => $user->getKey()]);
        $profile->forceFill([
            'adult_confirmed_at' => $profile->adult_confirmed_at ?? now(),
            'terms_version' => (string) config('gigs.terms_version'),
            'terms_accepted_at' => now(),
        ])->save();

        return $profile;
    }

    public function savePayoutAccount(User $user, string $name, string $bankCode, string $accountNumber): EarnerProfile
    {
        $profile = $this->rules->earnerProfile($user) ?? throw new GigRefused('Confirm you are 18 or over and accept the gig terms first.');
        $saved = $this->payments->createRecipient((string) $user->uuid, $name, $bankCode, $accountNumber);

        $profile->forceFill(['payout_recipient_id' => $saved['recipient_id'], 'payout_last4' => $saved['last4'], 'payout_bank_code' => $saved['bank_code'], 'payout_saved_at' => now()])->save();

        // A transfer that failed because of the old account is tried again with the new one, under a new key.
        Gig::where('earner_user_id', $user->getKey())->whereNotNull('release_failed_at')->whereNull('released_at')->get()
            ->each(function (Gig $gig) {
                $gig->forceFill(['release_key' => (string) Str::uuid(), 'release_failed_at' => null, 'release_sent_at' => null])->save();
                $this->money->sendRelease($gig);
            });

        return $profile;
    }

    /** Completed gigs and the average rating businesses gave, for a business choosing between applicants. */
    public function earnerRecord(User $user): array
    {
        $completed = Gig::where('earner_user_id', $user->getKey())->where('status', Gig::COMPLETED)->count();
        $ratings = GigRating::query()->join('gigs', 'gigs.id', '=', 'gig_ratings.gig_id')->where('gigs.earner_user_id', $user->getKey())
            ->where('gig_ratings.direction', GigRating::BUSINESS_RATES_EARNER);

        return ['completed' => $completed, 'ratings' => (clone $ratings)->count(), 'average' => $ratings->count() > 0 ? round((float) $ratings->avg('gig_ratings.score'), 1) : null];
    }

    /** @param array{title: string, brief: string, category: string, price_cents: int, due_on: string} $data */
    public function post(User $user, Team $team, array $data): Gig
    {
        if ($why = $this->rules->whyNotPost($user, $team)) {
            throw new GigRefused($why);
        }

        $price = (int) $data['price_cents'];

        $gig = Gig::create([
            'team_id' => $team->getKey(), 'posted_by_user_id' => $user->getKey(), 'title' => $data['title'], 'brief' => $data['brief'],
            'category' => $data['category'], 'price_cents' => $price, 'fee_cents' => self::fee($price), 'currency' => (string) config('gigs.currency'),
            'due_on' => $data['due_on'], 'status' => Gig::OPEN,
        ]);
        $this->money->log($gig, $user, 'posted');

        return $gig;
    }

    public static function fee(int $priceCents): int
    {
        return (int) round($priceCents * (int) config('gigs.fee_percent') / 100);
    }

    public function apply(User $user, Gig $gig, string $pitch): GigApplication
    {
        if ($why = $this->rules->whyNotEarner($user)) {
            throw new GigRefused($why);
        }

        if ($gig->status !== Gig::OPEN || $gig->due_on->lt(Rhythm::today())) {
            throw new GigRefused('This gig is no longer taking applications.');
        }

        if ($this->rules->managesGig($user, $gig) || $user->belongsToTeam($gig->team)) {
            throw new GigRefused('You cannot apply for a gig your own business posted.');
        }

        if ($this->rules->blocked($gig->team, $user)) {
            throw new GigRefused('This gig is not available to you.');
        }

        if (GigApplication::where('user_id', $user->getKey())->where('created_at', '>=', now()->subDay())->count() >= (int) config('gigs.max_applications_per_day')) {
            throw new GigRefused('You have sent the most applications allowed in a day. Try again tomorrow.');
        }

        $application = GigApplication::firstOrNew(['gig_id' => $gig->getKey(), 'user_id' => $user->getKey()]);

        if ($application->exists && $application->status !== GigApplication::WITHDRAWN) {
            throw new GigRefused('You have already applied for this gig.');
        }

        $application->forceFill(['pitch' => $pitch, 'status' => GigApplication::PENDING])->save();
        $this->notifier->applied($gig, $user);

        return $application;
    }

    public function withdrawApplication(User $user, Gig $gig): void
    {
        $application = GigApplication::where('gig_id', $gig->getKey())->where('user_id', $user->getKey())->where('status', GigApplication::PENDING)->first();

        if ($application === null) {
            throw new GigRefused('There is no open application of yours to withdraw.');
        }

        $application->forceFill(['status' => GigApplication::WITHDRAWN])->save();
    }

    /**
     * The business chooses an applicant. That starts the held payment: the business is sent to pay, and the work starts only when Finance confirms
     * the money is held. Returns the checkout address.
     */
    public function choose(User $actor, Gig $gig, GigApplication $application): string
    {
        $this->rules->mustManage($actor, $gig);
        $this->rules->mustBeOwner($actor, $gig);

        if ($gig->status !== Gig::OPEN || (int) $application->gig_id !== (int) $gig->getKey() || $application->status !== GigApplication::PENDING) {
            throw new GigRefused('That application cannot be chosen now.');
        }

        $earner = $application->user;

        if ($earner === null || $this->rules->whyNotEarner($earner) !== null || $this->rules->blocked($gig->team, $earner)) {
            throw new GigRefused('That person cannot take gigs just now. Choose someone else.');
        }

        // Finance first: if it refuses, nothing here has changed.
        $checkout = $this->payments->charge($gig->uuid, (string) $gig->team->uuid, (string) $actor->email, $gig->price_cents, $gig->fee_cents, $gig->title, route('gigs.show', $gig));

        DB::transaction(function () use ($gig, $application, $checkout) {
            $application->forceFill(['status' => GigApplication::CHOSEN])->save();
            $gig->forceFill(['status' => Gig::AWAITING_PAYMENT, 'earner_user_id' => $application->user_id, 'chosen_at' => now(), 'payment_reference' => $checkout['reference']])->save();
        });

        $this->money->log($gig, $actor, 'chosen', ['earner' => $application->user_id]);
        $this->notifier->chosen($gig, $actor);

        return $checkout['authorization_url'];
    }

    /** The checkout address again, for a business that left the payment page before paying. Finance returns the same pending payment. */
    public function resumePayment(User $actor, Gig $gig): string
    {
        $this->rules->mustManage($actor, $gig);
        $this->rules->mustBeOwner($actor, $gig);

        if ($gig->status !== Gig::AWAITING_PAYMENT) {
            throw new GigRefused('This gig is not waiting for a payment.');
        }

        return $this->payments->charge($gig->uuid, (string) $gig->team->uuid, (string) $actor->email, $gig->price_cents, $gig->fee_cents, $gig->title, route('gigs.show', $gig))['authorization_url'];
    }

    /** The business cancels a gig nobody has been paid into: while open, or while it waits for the payment. */
    public function cancel(User $actor, Gig $gig): void
    {
        $this->rules->mustManage($actor, $gig);

        if (! in_array($gig->status, [Gig::OPEN, Gig::AWAITING_PAYMENT], true)) {
            throw new GigRefused($gig->isHolding()
                ? 'The payment for this gig is already held. Ask the earner to step away, or open a review if the work is not right.'
                : 'This gig cannot be cancelled now.');
        }

        if ($gig->status === Gig::AWAITING_PAYMENT) {
            $this->payments->cancel($gig->uuid);
        }

        $this->money->endWithoutWork($gig, $actor, 'cancelled_by_business');
    }

    /**
     * The earner steps away. While the gig waits for payment: only after the payment window, so a business that is paying is not left alone.
     * While in progress: at any time, and the whole held payment goes back to the business.
     */
    public function stepAway(User $actor, Gig $gig): void
    {
        if (! $this->rules->isEarner($actor, $gig)) {
            throw new GigRefused('Only the person doing this gig can step away from it.');
        }

        if ($gig->status === Gig::AWAITING_PAYMENT) {
            if ($gig->chosen_at !== null && $gig->chosen_at->gt(now()->subHours((int) config('gigs.payment_window_hours')))) {
                throw new GigRefused('The business has '.config('gigs.payment_window_hours').' hours to pay after choosing you. You can step away after that.');
            }

            $this->payments->cancel($gig->uuid);
            $this->money->endWithoutWork($gig, $actor, 'earner_stepped_away');

            return;
        }

        if ($gig->status !== Gig::IN_PROGRESS) {
            throw new GigRefused('You cannot step away from this gig now.');
        }

        $this->money->refundAll($gig, $actor, 'earner_stepped_away');
    }

    public function deliver(User $actor, Gig $gig, string $note, ?string $link): void
    {
        if (! $this->rules->isEarner($actor, $gig) || $gig->status !== Gig::IN_PROGRESS) {
            throw new GigRefused('You can hand in work only on a gig you are doing, once the payment is held.');
        }

        if (! ($this->rules->earnerProfile($actor)?->canBePaid())) {
            throw new GigRefused('Add the bank account you are paid into before you hand in the work.');
        }

        $gig->forceFill(['status' => Gig::DELIVERED, 'delivery_note' => $note, 'delivery_link' => $link, 'delivered_at' => now(),
            'auto_release_at' => now()->addDays((int) config('gigs.auto_release_days'))])->save();
        $this->money->log($gig, $actor, 'delivered');
        $this->notifier->delivered($gig, $actor);
    }

    public function accept(User $actor, Gig $gig): void
    {
        $this->rules->mustManage($actor, $gig);

        if ($gig->status !== Gig::DELIVERED) {
            throw new GigRefused('There is no delivered work to accept on this gig.');
        }

        $this->money->complete($gig, $actor, 'accepted', $gig->price_cents);
    }

    public function requestChanges(User $actor, Gig $gig, string $note): void
    {
        $this->rules->mustManage($actor, $gig);

        if ($gig->status !== Gig::DELIVERED) {
            throw new GigRefused('You can ask for changes only on delivered work.');
        }

        if ($gig->change_requests >= (int) config('gigs.max_change_requests')) {
            throw new GigRefused('You have asked for changes '.config('gigs.max_change_requests').' times already. Accept the work, or open a review.');
        }

        $gig->forceFill(['status' => Gig::IN_PROGRESS, 'change_request' => $note, 'change_requests' => $gig->change_requests + 1, 'auto_release_at' => null])->save();
        $this->money->log($gig, $actor, 'changes_requested');
        $this->notifier->changesRequested($gig, $actor);
    }

    public function rate(User $actor, Gig $gig, int $score, ?string $comment): GigRating
    {
        if ($gig->status !== Gig::COMPLETED) {
            throw new GigRefused('You can rate once the gig is completed.');
        }

        $direction = match (true) {
            $this->rules->managesGig($actor, $gig) => GigRating::BUSINESS_RATES_EARNER,
            $this->rules->isEarner($actor, $gig) => GigRating::EARNER_RATES_BUSINESS,
            default => throw new GigRefused('Only the two sides of a gig can rate it.'),
        };

        if (GigRating::where('gig_id', $gig->getKey())->where('direction', $direction)->exists()) {
            throw new GigRefused('This gig has already been rated from your side.');
        }

        return GigRating::create(['gig_id' => $gig->getKey(), 'rater_user_id' => $actor->getKey(), 'direction' => $direction, 'score' => max(1, min(5, $score)), 'comment' => $comment]);
    }

    public function report(User $actor, Gig $gig, string $about, string $reason): GigReport
    {
        if (GigReport::where('gig_id', $gig->getKey())->where('reporter_user_id', $actor->getKey())->where('status', 'open')->exists()) {
            throw new GigRefused('You have already reported this gig. A moderator will look at it.');
        }

        $report = GigReport::create(['gig_id' => $gig->getKey(), 'reporter_user_id' => $actor->getKey(), 'about' => $about, 'reason' => $reason]);
        $this->notifier->reported($gig, $actor);

        return $report;
    }

    public function resolveReport(User $moderator, GigReport $report, bool $actioned, string $note): void
    {
        if (! $moderator->isModerator() || (int) $report->reporter_user_id === (int) $moderator->getKey()) {
            throw new GigRefused('A report is resolved by a moderator who did not make it.');
        }

        $report->forceFill(['status' => $actioned ? 'actioned' : 'dismissed', 'resolved_by_user_id' => $moderator->getKey(), 'resolution_note' => $note, 'resolved_at' => now()])->save();

        // Taking down an open gig is the action available here; a business's standing goes through the trust desk (R-33).
        if ($actioned && $report->gig && $report->gig->status === Gig::OPEN) {
            $this->money->endWithoutWork($report->gig, $moderator, 'removed_by_moderator');
        }
    }

    /** The business will not work with this earner again: their applications are declined and they no longer see its gigs. */
    public function blockEarner(User $actor, Gig $gig, User $earner): void
    {
        $this->rules->mustManage($actor, $gig);
        GigBlock::firstOrCreate(['team_id' => $gig->team_id, 'user_id' => $earner->getKey(), 'blocked_by' => 'business']);
        GigApplication::query()->whereIn('gig_id', Gig::where('team_id', $gig->team_id)->where('status', Gig::OPEN)->select('id'))
            ->where('user_id', $earner->getKey())->where('status', GigApplication::PENDING)->update(['status' => GigApplication::DECLINED, 'updated_at' => now()]);
    }

    /** The earner will not see this business's gigs again. */
    public function blockBusiness(User $actor, Gig $gig): void
    {
        GigBlock::firstOrCreate(['team_id' => $gig->team_id, 'user_id' => $actor->getKey(), 'blocked_by' => 'earner']);
    }

    // ------------------------------------------------------------------------------- who may do what, money and reviews (GigRules, GigMoney, GigDisputes)

    public function earnerProfile(User $user): ?EarnerProfile
    {
        return $this->rules->earnerProfile($user);
    }

    /** Why this person cannot take gigs yet, or null when they can. */
    public function whyNotEarner(User $user): ?string
    {
        return $this->rules->whyNotEarner($user);
    }

    /** Why this person cannot post gigs for this business, or null when they can. */
    public function whyNotPost(User $user, Team $team): ?string
    {
        return $this->rules->whyNotPost($user, $team);
    }

    /** Choosing someone and paying commit the company's money, so only its owner may. (Owner decision, 2026-12-04.) */
    public function commitsMoneyFor(User $user, Gig $gig): bool
    {
        return $this->rules->commitsMoneyFor($user, $gig);
    }

    public function managesGig(User $user, Gig $gig): bool
    {
        return $this->rules->managesGig($user, $gig);
    }

    public function isEarner(User $user, Gig $gig): bool
    {
        return $this->rules->isEarner($user, $gig);
    }

    public function blocked(Team $team, User $user): bool
    {
        return $this->rules->blocked($team, $user);
    }

    /** Whether this person may see this gig at all. An open gig is public; anything later only to its two sides and moderators. */
    public function visibleTo(Gig $gig, ?User $user): bool
    {
        return $this->rules->visibleTo($gig, $user);
    }

    /** Pays out a delivered gig whose window has passed without an answer. Safe to call on every page view. */
    public function releaseIfDue(Gig $gig): bool
    {
        return $this->money->releaseIfDue($gig);
    }

    /** @param iterable<Gig> $gigs */
    public function releaseDue(iterable $gigs): int
    {
        return $this->money->releaseDue($gigs);
    }

    /**
     * One signed event from Dot.Finance. Stored once by event id; a repeat returns 'duplicate' and changes nothing.
     *
     * @param  array{event_id: string, type: string, gig_ref: string, amount_cents?: int, key?: ?string}  $event
     */
    public function paymentEvent(array $event): string
    {
        return $this->money->paymentEvent($event);
    }

    public function openDispute(User $actor, Gig $gig, string $reason): GigDispute
    {
        return $this->disputes->openDispute($actor, $gig, $reason);
    }

    /** The other side's answer to a review, once. */
    public function replyToDispute(User $actor, Gig $gig, string $reply): void
    {
        $this->disputes->replyToDispute($actor, $gig, $reply);
    }

    /**
     * A moderator who is on neither side decides how the held money is shared: `earnerCents` of the price goes to the earner, the rest of the price
     * goes back to the business, and the fee goes back too when the earner receives nothing.
     */
    public function decideDispute(User $moderator, Gig $gig, int $earnerCents, string $note): void
    {
        $this->disputes->decideDispute($moderator, $gig, $earnerCents, $note);
    }
}
