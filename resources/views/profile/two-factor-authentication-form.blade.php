<x-jet-action-section>
    <x-slot name="title">
        {{ __('Two factor authentication') }}
    </x-slot>

    <x-slot name="description">
        {{ __('Add additional security to your account using two factor authentication.') }}
    </x-slot>

    <x-slot name="content">
        <h3 class="ix-u-m-0 ix-u-size-body ix-u-w-600">
            @if ($this->enabled && $showingConfirmation)
                {{ __('Finish turning on two factor authentication.') }}
            @elseif ($this->enabled)
                {{ __('You have enabled two factor authentication.') }}
            @else
                {{ __('You have not enabled two factor authentication.') }}
            @endif
        </h3>

        <div class="mt-3 max-w-xl text-sm ix-u-ink-2">
            <p>
                When two factor authentication is on, signing in also asks for a six-digit code from an authenticator app on your phone. Any authenticator app works.
            </p>
        </div>

        @if ($this->enabled)
            @if ($showingQrCode)
                <div class="mt-4 max-w-xl text-sm ix-u-ink-2">
                    <p class="ix-u-w-600 ix-u-ink">
                        @if ($showingConfirmation)
                            {{ __('It is not on yet. Scan this QR code with the authenticator app on your phone, or type the setup key into it, then enter the six-digit code the app shows.') }}
                        @else
                            {{ __('Two factor authentication is now enabled. Scan the following QR code using your phone\'s authenticator application.') }}
                        @endif
                    </p>
                </div>

                {{-- A QR code must be dark on light to scan, so it keeps a white ground in both colour schemes. --}}
                <div class="mt-4 inline-block ix-qr-plate">
                    {!! $this->user->twoFactorQrCodeSvg() !!}
                </div>

                <p class="mt-4 max-w-xl text-sm ix-u-ink-2 ix-u-break">
                    {{ __('Setup key') }}: <span class="ix-u-w-600 ix-u-ink">{{ decrypt($this->user->two_factor_secret) }}</span>
                </p>

                @if ($showingConfirmation)
                    <div class="mt-4 max-w-xs">
                        <x-jet-label for="two-factor-setup-code" value="{{ __('Code from your authenticator app') }}" />
                        <x-jet-input id="two-factor-setup-code" type="text" name="code" class="block w-full" inputmode="numeric" autocomplete="one-time-code"
                            wire:model="code" wire:keydown.enter="confirmTwoFactorAuthentication" aria-describedby="two-factor-setup-code-error" />
                        <x-jet-input-error for="code" id="two-factor-setup-code-error" />
                    </div>
                @endif
            @endif

            @if ($showingRecoveryCodes)
                <div class="mt-4 max-w-xl text-sm ix-u-ink-2">
                    <p class="ix-u-w-600 ix-u-ink">
                        {{ __('Store these recovery codes in a secure password manager. They can be used to recover access to your account if your two factor authentication device is lost.') }}
                    </p>
                </div>

                <div class="mt-4 grid max-w-xl gap-1 text-sm ix-u-p-12-16 ix-u-font ix-u-bg-sunken ix-u-border ix-u-radius">
                    @foreach (json_decode(decrypt($this->user->two_factor_recovery_codes), true) as $code)
                        <div>{{ $code }}</div>
                    @endforeach
                </div>
            @endif
        @endif

        <div class="mt-5 flex flex-wrap items-center gap-2">
            @if (! $this->enabled)
                <x-jet-confirms-password wire:then="enableTwoFactorAuthentication">
                    <x-jet-button type="button" wire:loading.attr="disabled">
                        {{ __('Enable') }}
                    </x-jet-button>
                </x-jet-confirms-password>
            @else
                @if ($showingRecoveryCodes)
                    <x-jet-confirms-password wire:then="regenerateRecoveryCodes">
                        <x-jet-secondary-button>
                            {{ __('Regenerate recovery codes') }}
                        </x-jet-secondary-button>
                    </x-jet-confirms-password>
                @elseif ($showingConfirmation)
                    <x-jet-confirms-password wire:then="confirmTwoFactorAuthentication">
                        <x-jet-button type="button" wire:loading.attr="disabled">
                            {{ __('Confirm and turn on') }}
                        </x-jet-button>
                    </x-jet-confirms-password>
                @else
                    <x-jet-confirms-password wire:then="showRecoveryCodes">
                        <x-jet-secondary-button>
                            {{ __('Show recovery codes') }}
                        </x-jet-secondary-button>
                    </x-jet-confirms-password>
                @endif

                @if ($showingConfirmation)
                    <x-jet-confirms-password wire:then="disableTwoFactorAuthentication">
                        <x-jet-secondary-button wire:loading.attr="disabled">
                            {{ __('Cancel') }}
                        </x-jet-secondary-button>
                    </x-jet-confirms-password>
                @else
                    <x-jet-confirms-password wire:then="disableTwoFactorAuthentication">
                        <x-jet-danger-button wire:loading.attr="disabled">
                            {{ __('Disable') }}
                        </x-jet-danger-button>
                    </x-jet-confirms-password>
                @endif
            @endif
        </div>
    </x-slot>
</x-jet-action-section>
