<x-app-layout>
    @php
        $canDelete = Gate::check('delete', $team) && ! $team->personal_team;
        $canTransfer = Gate::check('transferOwnership', $team);
        $sections = array_values(array_filter([
            ['name', 'Company name'],
            ['members', 'People and roles'],
            Gate::check('viewLicence', $team) && ! $team->personal_team ? ['seats', 'Licences'] : null,
            $canTransfer ? ['transfer', 'Transfer ownership'] : null,
            $canDelete ? ['delete', 'Delete company'] : null,
        ]));
    @endphp
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Company settings</h1>
            <p class="ix-lede">{{ $team->name }}@if($team->code) &middot; owner code <span class="ix-ref">{{ $team->code }}</span>@endif</p>
        </div>
        @if (! $team->personal_team)
            <div class="ix-vbtns">
                <a href="{{ route('business.show', $team) }}" class="ix-btn ix-btn--ghost">
                    <span class="material-symbols-rounded" aria-hidden="true">storefront</span>Business profile
                </a>
                @can('viewLicence', $team)
                    <a href="{{ route('billing.show', $team->uuid) }}" class="ix-btn ix-btn--ghost" data-billing-link>
                        <span class="material-symbols-rounded" aria-hidden="true">payments</span>Billing
                    </a>
                @endcan
                @can('updateProfile', $team)
                    <a href="{{ route('business.verification', $team) }}" class="ix-btn ix-btn--ghost">
                        <span class="material-symbols-rounded" aria-hidden="true">verified</span>{{ $team->isVerified() ? 'Verified' : 'Verification' }}
                    </a>
                @endcan
            </div>
        @endif
    </div>

    <div class="ix-settings">
        <nav class="ix-settings__index" aria-label="Settings sections">
            @foreach ($sections as $i => [$id, $label])
                <a href="#{{ $id }}"><span class="ix-settings__no">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="ix-settings__body">
            <section id="name" class="ix-settings__sec">@livewire('teams.update-team-name-form', ['team' => $team])</section>
            <section id="members" class="ix-settings__sec">@livewire('teams.team-member-manager', ['team' => $team])</section>
            @if (Gate::check('viewLicence', $team) && ! $team->personal_team)
                <section id="seats" class="ix-settings__sec">@php(app(\App\Services\Licensing\FinanceEntitlements::class)->sync($team))@include('teams._seats', ['team' => $team, 'ov' => app(\App\Services\Licensing\LicenceOverview::class)->for($team)])</section>
            @endif
            @if ($canTransfer)
                <section id="transfer" class="ix-settings__sec">@livewire('teams.transfer-ownership-form', ['team' => $team])</section>
            @endif
            @if ($canDelete)
                <section id="delete" class="ix-settings__sec">@livewire('teams.delete-team-form', ['team' => $team])</section>
            @endif
        </div>
    </div>
</x-app-layout>
