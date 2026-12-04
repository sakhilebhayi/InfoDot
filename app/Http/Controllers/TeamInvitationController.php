<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Laravel\Jetstream\Http\Controllers\TeamInvitationController as JetstreamTeamInvitationController;
use Laravel\Jetstream\Jetstream;

/**
 * Accepting a company invitation is two steps: the link in the email shows who is inviting and what the person would be joining
 * (nothing changes), and only the button on that page, a POST, joins. Following a link, however it got to the browser, cannot
 * change anything on its own.
 *
 * Accepting a company invitation. Jetstream's controller accepts any invitation that still exists; here one that has run
 * out is refused with a message that says so and what to do, and the invitation stays so the person who sent it can send
 * it again.
 */
class TeamInvitationController extends JetstreamTeamInvitationController
{
    /** Step one: show the invitation. Changes nothing. */
    public function accept(Request $request, $invitationId)
    {
        $invitation = Jetstream::teamInvitationModel()::whereKey($invitationId)->firstOrFail();

        if ($refusal = $this->refusal($request, $invitation)) {
            return $refusal;
        }

        return view('teams.invitation-confirm', [
            'invitation' => $invitation,
            'company' => $invitation->team->name,
            'role' => Jetstream::findRole(TeamRoles::normalise((string) $invitation->role))?->name ?? ucfirst((string) $invitation->role),
            'joinUrl' => URL::temporarySignedRoute('team-invitations.join', now()->addMinutes(30), ['invitation' => $invitation->getKey()]),
        ]);
    }

    /** Step two: the person pressed the button. */
    public function join(Request $request, $invitationId)
    {
        $invitation = Jetstream::teamInvitationModel()::whereKey($invitationId)->firstOrFail();

        if ($refusal = $this->refusal($request, $invitation)) {
            return $refusal;
        }

        return parent::accept($request, $invitationId);
    }

    private function refusal(Request $request, $invitation): ?RedirectResponse
    {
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

        return null;
    }
}
