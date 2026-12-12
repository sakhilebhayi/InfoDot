<?php

namespace App\Actions\Jetstream;

use App\Services\Licensing\LicenceAssignments;
use App\Services\Licensing\SeatLedger;
use App\Support\TeamRoles;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Contracts\AddsTeamMembers;
use Laravel\Jetstream\Events\AddingTeamMember;
use Laravel\Jetstream\Events\TeamMemberAdded;
use Laravel\Jetstream\Jetstream;
use Laravel\Jetstream\Rules\Role;

/**
 * Adds an existing account to a company directly, with a role the adder may give, within the seats the company has.
 */
class AddTeamMember implements AddsTeamMembers
{
    /**
     * Add a new team member to the given team.
     *
     * @param  mixed  $user
     * @param  mixed  $team
     * @return void
     */
    public function add($user, $team, string $email, ?string $role = null)
    {
        Gate::forUser($user)->authorize('addTeamMember', $team);

        $this->validate($team, $email, $role);

        if ($role !== null && ! in_array(TeamRoles::normalise($role), TeamRoles::assignableBy($user, $team), true)) {
            throw ValidationException::withMessages(['role' => __('You can add people as :roles only.', ['roles' => implode(', ', TeamRoles::assignableBy($user, $team))])])->errorBag('addTeamMember');
        }

        $newTeamMember = Jetstream::findUserByEmailOrFail($email);

        AddingTeamMember::dispatch($team, $newTeamMember);

        // A pending invitation for this address already holds this seat, so it is not counted twice (SeatLedger::guard).
        app(SeatLedger::class)->guard($team, function () use ($team, $newTeamMember, $role) {
            $team->users()->attach($newTeamMember, ['role' => $role]);
            app(LicenceAssignments::class)->recordJoin($team, $newTeamMember);
        }, $email, $user, 'joined');

        TeamMemberAdded::dispatch($team, $newTeamMember);
    }

    /**
     * Validate the add member operation.
     *
     * @param  mixed  $team
     * @return void
     */
    protected function validate($team, string $email, ?string $role)
    {
        Validator::make([
            'email' => $email,
            'role' => $role,
        ], $this->rules(), [
            'email.exists' => __('We were unable to find a registered user with this email address.'),
        ])->after(
            $this->ensureUserIsNotAlreadyOnTeam($team, $email)
        )->validateWithBag('addTeamMember');
    }

    /**
     * Get the validation rules for adding a team member.
     *
     * @return array
     */
    protected function rules()
    {
        return array_filter([
            'email' => ['required', 'email', 'exists:users'],
            'role' => Jetstream::hasRoles()
                            ? ['required', 'string', new Role]
                            : null,
        ]);
    }

    /**
     * Ensure that the user is not already on the team.
     *
     * @param  mixed  $team
     * @return \Closure
     */
    protected function ensureUserIsNotAlreadyOnTeam($team, string $email)
    {
        return function ($validator) use ($team, $email) {
            $validator->errors()->addIf(
                $team->hasUserWithEmail($email),
                'email',
                __('This person is already in the company.')
            );
        };
    }
}
