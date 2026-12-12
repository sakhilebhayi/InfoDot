<?php

namespace App\Services\Earn;

use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;

/**
 * Sell what you do as a service (owner, 2026-12-11): the path from a skill to customers who can find and book you, built only from what
 * InfoDot does today: a business (it can be just you), its services and page in the Business Network, and online bookings.
 */
final class SellAService
{
    public function __construct(private readonly SellWhatYouKnow $answers) {}

    /** The business the person sells through: the current one when it is a real company, else the first company they belong to. */
    public function business(User $user): ?Team
    {
        $current = $user->currentTeam;
        if ($current instanceof Team && ! $current->personal_team) {
            return $current;
        }

        /** @var Team|null $first */
        $first = $user->allTeams()->first(fn (Team $team): bool => ! $team->personal_team);

        return $first;
    }

    /**
     * What is done so far.
     *
     * @return array{business: ?Team, services: int, bookable: int, listed: bool, accepted: int}
     */
    public function progress(User $user): array
    {
        $team = $this->business($user);

        return [
            'business' => $team,
            'services' => $team?->services()->count() ?? 0,
            'bookable' => $team?->appointmentTypes()->where('active', true)->count() ?? 0,
            'listed' => $team?->profile?->visibility === TeamProfile::PUBLIC,
            'accepted' => (int) $this->answers->progress($user)['accepted'],
        ];
    }
}
