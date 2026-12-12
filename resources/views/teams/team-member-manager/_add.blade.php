        <x-jet-form-section submit="addTeamMember">
            <x-slot name="title">
                {{ __('Add a person') }}
            </x-slot>

            <x-slot name="description">
                {{ __('Invite someone to your company so they can work in it with you.') }}
            </x-slot>

            <x-slot name="form">
                <div class="col-span-6">
                    <div class="max-w-xl text-sm ix-u-ink-2">
                        {{ __('Enter the email address of the person you want to add to this company.') }}
                    </div>
                </div>

                <!-- Member Email -->
                <div class="col-span-6 sm:col-span-4">
                    <x-jet-label for="email" value="{{ __('Email') }}" />
                    <x-jet-input id="email" type="email" class="block w-full" wire:model.defer="addTeamMemberForm.email" required autocomplete="off" inputmode="email" />
                    <x-jet-input-error for="email" />
                </div>

                <!-- Role -->
                @if (count($this->roles) > 0)
                    <div class="col-span-6 lg:col-span-4">
                        <x-jet-label id="add-member-role" value="{{ __('Role') }}" />
                        <x-jet-input-error for="role" />

                        <div class="relative z-0 overflow-hidden ix-u-border-strong ix-u-radius" role="group" aria-labelledby="add-member-role">
                            @foreach (collect($this->roles)->filter(fn ($r) => in_array($r->key, \App\Support\TeamRoles::assignableBy(auth()->user(), $team), true))->values() as $index => $role)
                                @php($selected = isset($addTeamMemberForm['role']) && $addTeamMemberForm['role'] === $role->key)
                                <button type="button" @class(['relative flex w-full items-start justify-between gap-3 px-4 py-3 text-left focus:z-10', 'ix-u-border-top' => $index > 0, 'ix-u-bg-signal-wash' => $selected])
                                                aria-pressed="{{ $selected ? 'true' : 'false' }}"
                                                wire:click="$set('addTeamMemberForm.role', '{{ $role->key }}')">
                                    <div>
                                        <!-- Role Name -->
                                        <div @class(['text-sm', 'ix-u-w-600' => $selected, 'ix-u-w-500' => ! $selected])>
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
                    </div>
                @endif
            </x-slot>

            <x-slot name="actions">
                <x-jet-action-message on="saved" toast="The person was added or invited.">
                    {{ __('Added.') }}
                </x-jet-action-message>

                <x-jet-button>
                    {{ __('Add') }}
                </x-jet-button>
            </x-slot>
        </x-jet-form-section>
