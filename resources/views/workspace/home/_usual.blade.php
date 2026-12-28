{{-- Guided onboarding G7: the way to the lists that come round every day and week. --}}
@if ($usual && ($manages || $usual['taken'] > 0))
    <p class="ix-hs-note" data-home-usual>
        @if ($usual['taken'] === 0)
            The same work comes round every day and week in most businesses. <a href="{{ route('business.usual', $team) }}">Choose the lists that fit yours</a>
        @elseif ($usual['open'] > 0)
            {{ $usual['open'] }} {{ \Illuminate\Support\Str::plural('list', $usual['open']) }} still to tick off. <a href="{{ route('business.usual', $team) }}">Open the usual week</a>
        @else
            Every list is ticked off for now. <a href="{{ route('business.usual', $team) }}">See the usual week</a>
        @endif
    </p>
@endif
