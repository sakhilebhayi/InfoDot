<?php

namespace App\Livewire\Teams;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Actions\ValidateTeamDeletion;
use Laravel\Jetstream\Contracts\DeletesTeams;
use Laravel\Jetstream\Http\Livewire\DeleteTeamForm as JetstreamDeleteTeamForm;

/**
 * Deleting a company removes everything it owns for every member and cannot be undone, so it asks for the owner's password, as handing
 * the company to someone else already does. A session left open on a shared screen cannot delete a company with one click.
 */
class DeleteTeamForm extends JetstreamDeleteTeamForm
{
    public string $password = '';

    public function deleteTeam(ValidateTeamDeletion $validator, DeletesTeams $deleter)
    {
        $this->resetErrorBag();

        if (! Hash::check($this->password, (string) Auth::user()?->password)) {
            $this->password = '';

            throw ValidationException::withMessages(['password' => __('That password is not right. Enter the password you sign in with to delete this company.')]);
        }

        $this->password = '';

        return parent::deleteTeam($validator, $deleter);
    }
}
