<?php

namespace App\Actions\Jetstream;

use App\Support\TeamRoles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Actions\UpdateTeamMemberRole as JetstreamUpdateTeamMemberRole;
use Laravel\Jetstream\Jetstream;

/**
 * Changing someone's role: the owner may change anyone, an administrator may change managers and members but never another
 * administrator, and nobody gives a role they could not give when inviting.
 */
class UpdateTeamMemberRole extends JetstreamUpdateTeamMemberRole
{
    public function update($user, $team, $teamMemberId, string $role)
    {
        $member = Jetstream::findUserByIdOrFail($teamMemberId);

        if (! TeamRoles::canChange($user, $team, $member)) {
            throw new AuthorizationException;
        }

        if (! in_array(TeamRoles::normalise($role), TeamRoles::assignableBy($user, $team), true)) {
            throw ValidationException::withMessages(['role' => __('You can give these roles only: :roles.', ['roles' => implode(', ', TeamRoles::assignableBy($user, $team))])]);
        }

        parent::update($user, $team, $teamMemberId, $role);
    }
}
