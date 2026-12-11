@php
    $key = $row['key'];
    $name = $row['name'];
    $until = $entitlement->current_period_ends_at;
@endphp
<x-app-layout :title="'Stop paying for '.$name">
    <div class="ix-plat ix-plat--confirm">
        <h1 class="ix-h1">Stop paying for {{ $name }} for {{ $team->name }}?</h1>
        <p class="ix-lede">This is what happens when you confirm. Nothing happens until you press the button.</p>

        <ul class="ix-plat__terms" data-confirm-terms>
            <li><strong>The plan stops renewing.</strong> Nothing more is charged for it.</li>
            @if ($until !== null && $until->isFuture())
                <li>{{ $name }} stays open until <time datetime="{{ $until->toDateString() }}">{{ $until->format('j F Y') }}</time>, the end of the time already paid. The time already paid is not refunded.</li>
            @else
                <li>{{ $name }} closes for {{ $team->name }} now.</li>
            @endif
            <li>Nothing is deleted. What {{ $team->name }} made in {{ $name }} is kept there.</li>
            <li>You can buy a plan again later.</li>
        </ul>

        <form method="POST" action="{{ route('platforms.stop', ['platform' => $key]) }}" class="ix-actions" data-platform-confirm="stop">
            @csrf
            <input type="hidden" name="company" value="{{ $team->uuid }}">
            <button type="submit" class="ix-btn ix-btn--danger">Stop paying for {{ $name }}</button>
            <a href="{{ route('platforms.show', ['platform' => $key]) }}" class="ix-btn ix-btn--ghost">Keep the plan</a>
        </form>
    </div>
</x-app-layout>
