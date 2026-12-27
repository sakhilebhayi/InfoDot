        <x-jet-action-section>
            <x-slot name="title">{{ __('Add a person') }}</x-slot>
            <x-slot name="description">{{ __('Your included licence covers you. Each extra person needs a licence.') }}</x-slot>
            <x-slot name="content">
                <div data-upgrade-panel>
                    @include('licences._why', ['team' => $team, 'price' => $lic['price'], 'bands' => app(\App\Services\Licensing\LicencePricing::class)->bandText()])
                    @if (Gate::check('changeLicence', $team))
                        <div class="ix-actions"><a class="ix-btn ix-btn--primary" href="{{ route('licences.buy', $team->uuid) }}" data-upgrade-buy>{{ $lic['price'] ? __('Choose licences') : __('See how licences work') }}</a></div>
                    @else
                        <p class="ix-hint" data-upgrade-ask-owner>{{ __('Only the owner can buy licences. Ask :owner to buy one, and you can invite the person once it appears here.', ['owner' => $team->owner?->name ?? __('the owner')]) }}</p>
                    @endif
                    @if ($lic['reserved'] > 0)<p class="ix-hint">{{ __('You can also release a licence by cancelling an invitation that has not been answered, below.') }}</p>@endif
                </div>
            </x-slot>
        </x-jet-action-section>
