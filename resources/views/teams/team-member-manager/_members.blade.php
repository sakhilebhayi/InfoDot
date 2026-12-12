        <x-jet-action-section>
            <x-slot name="title">
                {{ __('People in the company') }}
            </x-slot>

            <x-slot name="description">
                {{ __('Everyone who is part of this company.') }}
            </x-slot>

            <!-- Team Member List -->
            <x-slot name="content">
                <div>
                    @foreach ($team->users->sortBy('name') as $user)
                        <div @class(['flex items-center justify-between gap-3 py-3', 'ix-u-border-top' => ! $loop->first])>
                            <div class="flex min-w-0 items-center gap-3">
                                <x-ix.avatar :user="$user" :alt="$user->name" />
                                <div class="min-w-0 truncate">{{ $user->name }}</div>
                            </div>

                            <div class="flex shrink-0 items-center gap-2">
                                <!-- Manage Team Member Role -->
                                @if (Gate::check('updateTeamMember', $team) && \App\Support\TeamRoles::canChange(auth()->user(), $team, $user) && Laravel\Jetstream\Jetstream::hasRoles())
                                    <button class="ix-btn ix-btn--sm" wire:click="manageRole('{{ $user->id }}')">
                                        {{ (Laravel\Jetstream\Jetstream::findRole(\App\Support\TeamRoles::normalise($user->membership->role))?->name ?? ucfirst($user->membership->role)) }}
                                    </button>
                                @elseif (Laravel\Jetstream\Jetstream::hasRoles())
                                    <div class="text-sm ix-u-ink-2">
                                        {{ (Laravel\Jetstream\Jetstream::findRole(\App\Support\TeamRoles::normalise($user->membership->role))?->name ?? ucfirst($user->membership->role)) }}
                                    </div>
                                @endif

                                <!-- Leave Team -->
                                @if ($this->user->id === $user->id)
                                    <button class="ix-btn ix-btn--sm ix-btn--ghost ix-u-ink-danger" wire:click="$toggle('confirmingLeavingTeam')">
                                        {{ __('Leave') }}
                                    </button>

                                <!-- Remove Team Member -->
                                @elseif (Gate::check('removeTeamMember', $team) && \App\Support\TeamRoles::canChange(auth()->user(), $team, $user))
                                    <button class="ix-btn ix-btn--sm ix-btn--ghost ix-u-ink-danger" wire:click="confirmTeamMemberRemoval('{{ $user->id }}')">
                                        {{ __('Remove') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-slot>
        </x-jet-action-section>
