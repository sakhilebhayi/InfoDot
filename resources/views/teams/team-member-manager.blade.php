<div>
    @php($newLink = $newLink ?? null)
    @php($bulkResult = $bulkResult ?? [])
    @php($lic = app(\App\Services\Licensing\SeatLedger::class)->summary($team))
    @if (Gate::check('addTeamMember', $team) && $lic['applies'] && $lic['available'] < 1)
        {{-- R-53: no licence is free, so the way to add someone is to buy one. This is the upgrade moment: why, what it includes, the cost,
             monthly or yearly, and how to buy more. Nothing is withheld to push a sale, and no email is asked for until there is a licence. --}}
        @include('teams.team-member-manager._upgrade')
    @elseif (Gate::check('addTeamMember', $team))
        <!-- Add Team Member -->
        @include('teams.team-member-manager._add')
    @endif

    @if (Gate::check('addTeamMember', $team) && ! $team->personal_team && ! ($lic['applies'] && $lic['available'] < 1))
        <!-- Invite several people at once (R-62 phase 4) -->
        @include('teams.team-member-manager._bulk-invite')
    @endif

    @if (Gate::check('addTeamMember', $team) && ! $team->personal_team && \App\Support\TeamRoles::manages(auth()->user(), $team))
        <!-- Shareable link (R-62 phase 4) -->
        @php($links = \App\Models\TeamInviteLink::where('team_id', $team->id)->latest('id')->limit(10)->get())
        @include('teams.team-member-manager._invite-link')
    @endif

    @if ($team->teamInvitations->isNotEmpty() && Gate::check('addTeamMember', $team))
        <!-- Team Member Invitations -->
        @include('teams.team-member-manager._invitations')
    @endif

    @if ($team->users->isNotEmpty())
        <!-- Manage Team Members -->
        @include('teams.team-member-manager._members')
    @endif

    <!-- Role Management Modal -->
    @include('teams.team-member-manager._role-dialog')

    <!-- Leave Team Confirmation Modal -->
    @include('teams.team-member-manager._leave-dialog')

    <!-- Remove Team Member Confirmation Modal -->
    @include('teams.team-member-manager._remove-dialog')
</div>
