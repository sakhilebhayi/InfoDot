<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Jetstream\Http\Controllers\TeamInvitationController as JetstreamTeamInvitationController;
use Laravel\Jetstream\Jetstream;

/**
 * Accepting a company invitation. Jetstream's controller accepts any invitation that still exists; here one that has run
 * out is refused with a message that says so and what to do, and the invitation stays so the person who sent it can send
 * it again.
 */
class TeamInvitationController extends JetstreamTeamInvitationController
{
    public function accept(Request $request, $invitationId)
    {
        $model = Jetstream::teamInvitationModel();
        $invitation = $model::whereKey($invitationId)->firstOrFail();

        if ($invitation->isExpired()) {
            return redirect(config('fortify.home'))->dangerBanner(
                __('This invitation to join :company ran out on :date. Ask the person who invited you to send it again.', [
                    'company' => $invitation->team->name,
                    'date' => $invitation->expires_at->timezone(config('app.timezone'))->format('j F Y'),
                ]),
            );
        }

        // The seat goes to the account that owns the invited address, so that account must be the person clicking, and must have
        // confirmed the address. Otherwise someone who registered with an address before its owner did could receive the seat.
        $invited = User::where('email', $invitation->email)->first();
        $user = $request->user();

        if ($invited !== null && ($invited->email_verified_at === null || ($user !== null && ! $user->is($invited)))) {
            return redirect(config('fortify.home'))->dangerBanner(
                __('This invitation to join :company was sent to a different account, or to one whose email address is not confirmed yet. Sign in with the account it was sent to, confirm its email address, then open the invitation again.', [
                    'company' => $invitation->team->name,
                ]),
            );
        }

        return parent::accept($request, $invitationId);
    }
}
