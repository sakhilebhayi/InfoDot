<?php

namespace App\Actions\Jetstream;

use App\Support\TeamRoles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Contracts\RemovesTeamMembers;
use Laravel\Jetstream\Events\TeamMemberRemoved;

/**
 * Takes a person out of a company, or lets them leave it. The owner cannot leave, and only someone who may change
 * that person's role can remove them.
 */
class RemoveTeamMember implements RemovesTeamMembers
{
    /**
     * Remove the team member from the given team.
     *
     * @param  mixed  $user
     * @param  mixed  $team
     * @param  mixed  $teamMember
     * @return void
     */
    public function remove($user, $team, $teamMember)
    {
        $this->authorize($user, $team, $teamMember);

        $this->ensureUserDoesNotOwnTeam($teamMember, $team);

        $team->removeUser($teamMember);

        TeamMemberRemoved::dispatch($team, $teamMember);
    }

    /**
     * Authorize that the user can remove the team member.
     *
     * @param  mixed  $user
     * @param  mixed  $team
     * @param  mixed  $teamMember
     * @return void
     */
    protected function authorize($user, $team, $teamMember)
    {
        if ($user->id === $teamMember->id) {
            return; // leaving is always allowed (the owner cannot: see ensureUserDoesNotOwnTeam)
        }

        if (! Gate::forUser($user)->check('removeTeamMember', $team) || ! TeamRoles::canChange($user, $team, $teamMember)) {
            throw new AuthorizationException;
        }
    }

    /**
     * Ensure that the currently authenticated user does not own the team.
     *
     * @param  mixed  $teamMember
     * @param  mixed  $team
     * @return void
     */
    protected function ensureUserDoesNotOwnTeam($teamMember, $team)
    {
        if ((int) $teamMember->id === (int) $team->user_id) {
            throw ValidationException::withMessages([
                'team' => [__('You cannot leave a company you own. Transfer its ownership first.')],
            ])->errorBag('removeTeamMember');
        }
    }
}
