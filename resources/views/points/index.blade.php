<x-app-layout>
    @php
        $notice = session('points_notice');
        $date = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('j M Y');
    @endphp

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Dot Points</h1>
            <p class="ix-lede">Points come from answers other people find useful and from solutions that are accepted or verified. Spend them on the rewards below.</p>
        </div>
    </div>

    @if ($notice)
        <div class="ix-pts__notice ix-pts__notice--{{ $notice['level'] === 'ok' ? 'ok' : 'error' }}" role="{{ $notice['level'] === 'ok' ? 'status' : 'alert' }}">
            <span class="material-symbols-rounded" aria-hidden="true">{{ $notice['level'] === 'ok' ? 'check_circle' : 'error' }}</span>
            <p>{{ $notice['message'] }}</p>
        </div>
    @endif

    @if ($state !== 'ok')
        @include('points.index._unavailable')
    @else
        @include('points.index._summary')

        @include('points.index._rewards')

        @include('points.index._history')
    @endif

    @include('points.index._topic-suggestions')

    @include('points.index._expiry-emails')

    @include('points.index._digest-emails')

    @include('points.index._memory')

    @include('points.index._terms')
</x-app-layout>
