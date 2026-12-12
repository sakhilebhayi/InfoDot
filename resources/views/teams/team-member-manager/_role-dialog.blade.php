    <x-jet-dialog-modal wire:model="currentlyManagingRole">
        <x-slot name="title">
            {{ __('Manage role') }}
        </x-slot>

        <x-slot name="content">
            <div class="relative z-0 overflow-hidden ix-u-border-strong ix-u-radius">
                @foreach (collect($this->roles)->filter(fn ($r) => in_array($r->key, \App\Support\TeamRoles::assignableBy(auth()->user(), $team), true))->values() as $index => $role)
                    @php($selected = $currentRole == $role->key)
                    <button type="button" @class(['relative flex w-full items-start justify-between gap-3 px-4 py-3 text-left focus:z-10', 'ix-u-border-top' => $index > 0, 'ix-u-bg-signal-wash' => $selected])
                                    aria-pressed="{{ $selected ? 'true' : 'false' }}"
                                    wire:click="$set('currentRole', '{{ $role->key }}')">
                        <div>
                            <!-- Role Name -->
                            <div @class(['text-sm', 'ix-u-w-600' => $selected, 'ix-u-w-500' => ! $selected, 'ix-u-ink'])>
                                {{ $role->name }}
                            </div>

                            <!-- Role Description -->
                            <div class="mt-1 text-xs ix-u-ink-2">
                                {{ $role->description }}
                            </div>
                        </div>

                        @if ($selected)
                            <span class="material-symbols-rounded ix-u-ink-signal" aria-hidden="true">check</span>
                        @endif
                    </button>
                @endforeach
            </div>
        </x-slot>

        <x-slot name="footer">
            <x-jet-secondary-button wire:click="stopManagingRole" wire:loading.attr="disabled">
                {{ __('Cancel') }}
            </x-jet-secondary-button>

            <x-jet-button wire:click="updateRole" wire:loading.attr="disabled">
                {{ __('Save') }}
            </x-jet-button>
        </x-slot>
    </x-jet-dialog-modal>
