        <x-jet-action-section>
            <x-slot name="title">{{ __('Invite several people') }}</x-slot>
            <x-slot name="description">{{ __('Paste a list of email addresses, up to :max at a time. Each person gets their own invitation and holds a licence until they answer.', ['max' => \App\Actions\Jetstream\InviteManyTeamMembers::MAX]) }}</x-slot>
            <x-slot name="content">
                <form wire:submit.prevent="inviteMany" data-bulk-invite>
                    <x-jet-label for="bulk-emails" value="{{ __('Email addresses') }}" />
                    <textarea id="bulk-emails" class="ix-textarea" rows="4" wire:model.defer="bulkEmails" required placeholder="{{ __('One per line, or separated by commas') }}"></textarea>
                    @php($bulkRoles = \App\Support\TeamRoles::assignableBy(auth()->user(), $team))
                    <x-jet-label for="bulk-role" value="{{ __('They join as') }}" />
                    <select class="ix-select" id="bulk-role" wire:model.defer="bulkRole">
                        @foreach ($bulkRoles as $r)<option value="{{ $r }}">{{ ucfirst($r) }}</option>@endforeach
                    </select>
                    <div class="ix-actions"><x-jet-button wire:loading.attr="disabled">{{ __('Send invitations') }}</x-jet-button></div>
                </form>

                @if (! empty($bulkResult))
                    <div data-bulk-result role="status">
                        @if (count($bulkResult['invited']))<p>{{ trans_choice('{1} 1 invitation sent.|[2,*] :count invitations sent.', count($bulkResult['invited'])) }}</p>@endif
                        @if ($bulkResult['too_many'])<p class="ix-hint">{{ __('Only the first :max addresses were used. Send the rest in a second batch.', ['max' => \App\Actions\Jetstream\InviteManyTeamMembers::MAX]) }}</p>@endif
                        @if (count($bulkResult['skipped']))
                            <p>{{ __('These were not invited, and are still in the box so you can fix them:') }}</p>
                            <ul>@foreach ($bulkResult['skipped'] as $row)<li>{{ $row['email'] }}: {{ $row['reason'] }}</li>@endforeach</ul>
                        @endif
                    </div>
                @endif
            </x-slot>
        </x-jet-action-section>
