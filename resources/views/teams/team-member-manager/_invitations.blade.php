        <x-jet-action-section>
            <x-slot name="title">
                {{ __('Invitations not yet answered') }}
            </x-slot>

            <x-slot name="description">
                {{ __('These people have been sent an invitation email. They join the company by accepting it.') }}
            </x-slot>

            <x-slot name="content">
                <div>
                    @foreach ($team->teamInvitations as $invitation)
                        <div @class(['flex flex-wrap items-center justify-between gap-3 py-3', 'ix-u-border-top' => ! $loop->first])>
                            <div class="min-w-0">
                                <div class="truncate ix-u-ink-2">{{ $invitation->email }}</div>
                                <div class="text-xs ix-u-ink-3">
                                    @if ($invitation->isExpired())
                                        <span class="ix-chip ix-chip--open">{{ __('Expired') }}</span>
                                        {{ __('Ran out on :date and holds no licence. Send it again to give it another :days days.', ['date' => $invitation->expires_at->timezone(config('app.timezone'))->format('j M Y'), 'days' => config('licensing.invitation_days', 14)]) }}
                                    @elseif ($invitation->expires_at)
                                        {{ __('Can be accepted until :date.', ['date' => $invitation->expires_at->timezone(config('app.timezone'))->format('j M Y')]) }}
                                    @endif
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <button type="button" class="ix-btn ix-btn--sm" wire:click="resendTeamInvitation({{ $invitation->id }})" wire:loading.attr="disabled" wire:target="resendTeamInvitation({{ $invitation->id }})"
                                        aria-label="{{ __('Send the invitation to :email again', ['email' => $invitation->email]) }}">
                                    {{ __('Send again') }}
                                </button>
                                @if (Gate::check('removeTeamMember', $team))
                                    <!-- Cancel Team Invitation -->
                                    <button type="button" class="ix-btn ix-btn--sm ix-btn--ghost ix-u-ink-danger"
                                                        wire:click="cancelTeamInvitation({{ $invitation->id }})"
                                                        aria-label="{{ __('Cancel the invitation to :email', ['email' => $invitation->email]) }}">
                                        {{ __('Cancel') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                    <x-jet-action-message on="invitation-resent">{{ __('Sent again. It can be accepted for :days days.', ['days' => config('licensing.invitation_days', 14)]) }}</x-jet-action-message>
                </div>
            </x-slot>
        </x-jet-action-section>
