        <x-jet-action-section>
            <x-slot name="title">{{ __('Invitation link') }}</x-slot>
            <x-slot name="description">{{ __('Anyone with the link can ask to join as a member once they have signed in with a confirmed account. It uses a licence for each person who joins, and stops working when it runs out, reaches its limit or you turn it off.') }}</x-slot>
            <x-slot name="content">
                @if ($newLink)
                    <div data-new-link>
                        <p>{{ __('Copy this link now. For safety it is shown only once.') }}</p>
                        <input type="text" class="ix-input" readonly value="{{ $newLink }}" x-data x-on:focus="$el.select()" aria-label="{{ __('Invitation link') }}">
                    </div>
                @endif

                <form wire:submit.prevent="createInviteLink" data-make-link>
                    <x-jet-label for="link-days" value="{{ __('Works for (days)') }}" />
                    <input class="ix-input" id="link-days" type="number" min="1" max="{{ \App\Models\TeamInviteLink::MAX_DAYS }}" wire:model.defer="linkDays">
                    <x-jet-label for="link-uses" value="{{ __('Most people who may use it (optional)') }}" />
                    <input class="ix-input" id="link-uses" type="number" min="1" max="{{ \App\Models\TeamInviteLink::MAX_USES_CEILING }}" wire:model.defer="linkMaxUses">
                    <div class="ix-actions"><x-jet-button>{{ __('Make a link') }}</x-jet-button></div>
                </form>

                @if ($links->isNotEmpty())
                    <ul data-link-list>
                        @foreach ($links as $l)
                            <li>
                                {{ __('Link made :date', ['date' => $l->created_at->timezone(config('app.timezone'))->format('j M Y')]) }}:
                                {{ __(['active' => 'working', 'expired' => 'ran out', 'revoked' => 'turned off', 'used_up' => 'limit reached'][$l->status()]) }},
                                {{ trans_choice('{0} nobody has joined|{1} 1 person joined|[2,*] :count people joined', $l->uses) }}{{ $l->max_uses ? ' '.__('of :max', ['max' => $l->max_uses]) : '' }}.
                                @if ($l->status() === 'active')
                                    <button type="button" class="ix-btn ix-btn--sm" wire:click="revokeInviteLink({{ $l->id }})">{{ __('Turn off') }}</button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-slot>
        </x-jet-action-section>
