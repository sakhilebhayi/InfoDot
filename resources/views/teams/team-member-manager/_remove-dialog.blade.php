    <x-jet-confirmation-modal wire:model="confirmingTeamMemberRemoval">
        <x-slot name="title">
            {{ __('Remove person') }}
        </x-slot>

        <x-slot name="content">
            @php($leaving = $teamMemberIdBeingRemoved ? $team->users->firstWhere('id', $teamMemberIdBeingRemoved) : null)
            @if ($leaving)
                {{ __(':name loses access to :team on InfoDot and on every platform it has switched on, straight away. Their account and anything they wrote stay; nothing is deleted. The licence they held becomes available for you to give to someone else.', ['name' => $leaving->name, 'team' => $team->name]) }}
            @else
                {{ __('Are you sure you would like to remove this person from the company?') }}
            @endif
        </x-slot>

        <x-slot name="footer">
            <x-jet-secondary-button wire:click="$toggle('confirmingTeamMemberRemoval')" wire:loading.attr="disabled">
                {{ __('Cancel') }}
            </x-jet-secondary-button>

            <x-jet-danger-button wire:click="removeTeamMember" wire:loading.attr="disabled">
                {{ __('Remove') }}
            </x-jet-danger-button>
        </x-slot>
    </x-jet-confirmation-modal>
