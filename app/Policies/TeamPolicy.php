<?php

namespace App\Policies;

use App\Models\BookingProvider;
use App\Models\Team;
use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * What each person may do with a company, by their role in it. A personal workspace allows less than a business.
 */
class TeamPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     *
     * @return mixed
     */
    public function viewAny(User $user)
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     *
     * @return mixed
     */
    public function view(User $user, Team $team)
    {
        return $user->belongsToTeam($team);
    }

    /**
     * Determine whether the user can create models.
     *
     * @return mixed
     */
    public function create(User $user)
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     *
     * @return mixed
     */
    public function update(User $user, Team $team)
    {
        return $user->ownsTeam($team);
    }

    /**
     * The business profile (R-29): the owner and administrators shape the company's public
     * identity. A personal workspace has no business profile at all.
     */
    public function updateProfile(User $user, Team $team)
    {
        return ! $team->personal_team
            && ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin'));
    }

    /**
     * Appointment booking settings and bookings (R-63): the owner, administrators and managers run a business's bookings. A personal
     * workspace takes none. (A member who is a service provider reaches their own availability and appointments through the bookings area, not here.)
     */
    public function manageBookings(User $user, Team $team): bool
    {
        return ! $team->personal_team
            && ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin') || $user->hasTeamRole($team, 'manager'));
    }

    /**
     * One provider's own availability (R-63): their working hours and the time they block off. The people who manage bookings may edit anyone's; a
     * member who is that provider may edit only their own, and nothing else about bookings.
     */
    public function manageProviderSchedule(User $user, Team $team, BookingProvider $provider): bool
    {
        if ($team->personal_team || $provider->team_id !== $team->getKey()) {
            return false;
        }

        return $this->manageBookings($user, $team)
            || ($provider->active && $provider->user_id === $user->getKey() && $user->belongsToTeam($team));
    }

    /**
     * Determine whether the user can add team members.
     *
     * @return mixed
     */
    public function addTeamMember(User $user, Team $team)
    {
        // A personal workspace is one person's. Inviting people into it would make an unlicensed, unlimited company (seat limits skip it).
        return ! $team->personal_team && TeamRoles::assignableBy($user, $team) !== [];
    }

    /**
     * Determine whether the user can update team member permissions.
     *
     * @return mixed
     */
    public function updateTeamMember(User $user, Team $team)
    {
        return TeamRoles::manages($user, $team);
    }

    /**
     * Determine whether the user can remove team members.
     *
     * @return mixed
     */
    public function removeTeamMember(User $user, Team $team)
    {
        return TeamRoles::manages($user, $team);
    }

    /**
     * Determine whether the user can delete the model.
     *
     * @return mixed
     */
    public function delete(User $user, Team $team)
    {
        return $user->ownsTeam($team);
    }

    /** Who may hand a company to one of its members (R-49): its owner. A personal workspace is one person's and cannot be handed on. */
    public function transferOwnership(User $user, Team $team)
    {
        return ! $team->personal_team && $user->ownsTeam($team);
    }

    /**
     * Who sees a company's seats, licence and payment state: the owner and administrators. An ordinary member does not, and nothing about a person's
     * InfoDot tier or reputation changes this: organisation permissions and reputation are separate systems.
     */
    public function viewLicence(User $user, Team $team)
    {
        return TeamRoles::manages($user, $team);
    }

    /** Who may change seats and subscription settings: the owner only. */
    public function changeLicence(User $user, Team $team)
    {
        return $user->ownsTeam($team);
    }

    /**
     * Who may switch a free or unpriced platform on for the company and choose who uses it (R-50): the owner and
     * administrators. A personal workspace has the free core only, so there is nothing to manage.
     */
    public function managePlatforms(User $user, Team $team)
    {
        return ! $team->personal_team && TeamRoles::manages($user, $team);
    }

    /**
     * Who may switch a platform off again, and later subscribe, change plan or cancel (R-50 section 6): the owner
     * only, like every other decision about what the company pays for.
     */
    public function cancelPlatforms(User $user, Team $team)
    {
        return ! $team->personal_team && $user->ownsTeam($team);
    }
}
