<?php

namespace App\Services\Gigs;

use App\Models\EarnerProfile;
use App\Models\Gig;
use App\Models\GigBlock;
use App\Models\Team;
use App\Models\User;

/**
 * Refactoring Phase 2e, from GigBoard: who may do what on the gig board. Reads only; it moves no money and tells nobody.
 */
final class GigRules
{
    public function earnerProfile(User $user): ?EarnerProfile
    {
        return EarnerProfile::where('user_id', $user->getKey())->first();
    }

    /** Why this person cannot take gigs yet, or null when they can. */
    public function whyNotEarner(User $user): ?string
    {
        if ($user->email_verified_at === null) {
            return 'Confirm your email address first.';
        }

        $profile = $this->earnerProfile($user);

        if ($profile === null || ! $profile->acceptedCurrentTerms()) {
            return 'Confirm you are 18 or over and accept the gig terms first.';
        }

        return null;
    }

    /** Why this person cannot post gigs for this business, or null when they can. */
    public function whyNotPost(User $user, Team $team): ?string
    {
        if ($team->personal_team || ! ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin') || $user->hasTeamRole($team, 'manager'))) {
            return 'Only the owner, administrators and managers of a business can post gigs for it.';
        }

        if (! $team->isVerified()) {
            return 'Only verified businesses can post gigs. Verify the business first.';
        }

        if ($team->isRestricted()) {
            return 'This business is restricted while a review is open, so it cannot post gigs.';
        }

        if (Gig::where('team_id', $team->getKey())->whereIn('status', Gig::ACTIVE)->count() >= (int) config('gigs.max_open_per_business')) {
            return 'This business already has the most active gigs allowed. Finish or cancel one first.';
        }

        return null;
    }

    /** Choosing someone and paying commit the company's money, so only its owner may. (Owner decision, 2026-12-04.) */
    public function commitsMoneyFor(User $user, Gig $gig): bool
    {
        return $gig->team !== null && $user->ownsTeam($gig->team);
    }

    public function managesGig(User $user, Gig $gig): bool
    {
        $team = $gig->team;

        return $team !== null && ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin') || $user->hasTeamRole($team, 'manager'));
    }

    public function isEarner(User $user, Gig $gig): bool
    {
        return $gig->earner_user_id !== null && (int) $gig->earner_user_id === (int) $user->getKey();
    }

    public function blocked(Team $team, User $user): bool
    {
        return GigBlock::where('team_id', $team->getKey())->where('user_id', $user->getKey())->exists();
    }

    /** Whether this person may see this gig at all. An open gig is public; anything later only to its two sides and moderators. */
    public function visibleTo(Gig $gig, ?User $user): bool
    {
        if ($user !== null && ($this->managesGig($user, $gig) || $this->isEarner($user, $gig) || $user->isModerator())) {
            return true;
        }

        if ($gig->status !== Gig::OPEN || $gig->team === null || $gig->team->isRestricted()) {
            return false;
        }

        return $user === null || ! $this->blocked($gig->team, $user);
    }

    public function mustBeOwner(User $actor, Gig $gig): void
    {
        if (! $this->commitsMoneyFor($actor, $gig)) {
            throw new GigRefused('Only the owner of the company can choose someone for a gig and pay for it. Ask the owner to do this.');
        }
    }

    public function mustManage(User $actor, Gig $gig): void
    {
        if (! $this->managesGig($actor, $gig)) {
            throw new GigRefused('Only the business that posted this gig can do that.');
        }
    }
}
