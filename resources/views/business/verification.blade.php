<x-app-layout>
    @php
        $focus = $open ?? $standing ?? $latest;
        $state = $focus?->status;
        [$mark, $tone, $headline, $explain] = match (true) {
            $standing?->isCurrent() && ! $open => ['Verified', 'ok', 'InfoDot verified '.$team->name, 'The approval plate is on the business page. Review is due by '.$standing->expires_at->format('j F Y').'; renewal opens a month before.'],
            $state === \App\Models\BusinessVerification::PENDING => ['Submitted', 'wait', 'Your application is with InfoDot', 'A reviewer who is not part of your business will look at it. You can still add documents or confirm an official email meanwhile.'],
            $state === \App\Models\BusinessVerification::UNDER_REVIEW && $focus->verified_at === null => ['In review', 'wait', 'A reviewer is looking at your application', 'You can still add documents. You will hear in your notices when there is a decision.'],
            $state === \App\Models\BusinessVerification::UNDER_REVIEW => ['In review', 'wait', 'Your verified details changed', 'The business changed its name, registration details or website after it was verified, so the plate is off until a reviewer confirms the new details. Nothing is needed from you unless InfoDot asks.'],
            $state === \App\Models\BusinessVerification::INFO_REQUIRED => ['More info', 'wait', 'InfoDot needs more from you', 'Read the note below, add what is asked for, then send the application back.'],
            $state === \App\Models\BusinessVerification::SUSPENDED => ['Suspended', 'stop', 'Verification is suspended', 'The plate is off while InfoDot looks into something. The reason is below.'],
            $state === \App\Models\BusinessVerification::REVOKED => ['Revoked', 'stop', 'Verification was withdrawn', 'The reason is below. You can apply again with fresh evidence.'],
            $state === \App\Models\BusinessVerification::REJECTED => ['Not approved', 'stop', 'The last application was not approved', 'The reason is below. You can apply again with what was missing.'],
            $state === \App\Models\BusinessVerification::EXPIRED => ['Lapsed', 'muted', 'Verification has lapsed', 'Verification lasts a year so it stays true. Apply again to renew it.'],
            default => ['Unverified', 'muted', $team->name.' is not verified yet', 'Verification shows people on InfoDot that this account really is the business it says it is.'],
        };
        $toneClass = ['ok' => 'ix-vstate__mark--ok', 'wait' => 'ix-vstate__mark--wait', 'stop' => 'ix-vstate__mark--stop', 'muted' => ''][$tone];
        $sections = array_values(array_filter([
            $open ? ['application', 'Your application'] : null,
            $open ? ['email', 'Official email'] : null,
            $canApply ? ['meaning', 'What verification means'] : null,
            $canApply ? ['apply', ($standing ? 'Apply again' : 'Apply')] : null,
            ['linked', 'Linked businesses'],
            ($alerts->isNotEmpty() || $standing?->isCurrent()) ? ['identity', 'Identity alerts'] : null,
            ['history', 'History'],
        ]));
    @endphp

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Verification</h1>
            <p class="ix-lede">Evidence-based verification of <b>{{ $team->name }}</b> by InfoDot. <a href="{{ route('business.show', $team) }}">Open the business page</a>.</p>
        </div>
    </div>

    @if (session('status'))
        <p class="ix-alert" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="ix-error" role="alert"><p>{{ $errors->first() }}</p></div>
    @endif

    @include('business.verification._state')

    <div class="ix-settings">
        <nav class="ix-settings__index" aria-label="Verification sections">
            @foreach ($sections as $i => [$id, $label])
                <a href="#{{ $id }}"><span class="ix-settings__no">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="ix-settings__body">
            @if ($open)
                @include('business.verification._application')

                @include('business.verification._email')
            @endif

            @if ($canApply)
                @include('business.verification._meaning')

                @include('business.verification._apply')
            @endif

            @include('business.verification._linked')

            @if ($alerts->isNotEmpty() || $standing?->isCurrent())
                @include('business.verification._identity')
            @endif

            @include('business.verification._history')
        </div>
    </div>
</x-app-layout>
