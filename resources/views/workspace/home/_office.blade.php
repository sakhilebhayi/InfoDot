{{-- The rooms of the office this person can open, with what waits in each. --}}
<section class="ix-hs-p" aria-labelledby="hs-office-h" data-home-office>
    <h2 id="hs-office-h">{{ $manages ? 'Your office' : 'The office' }}</h2>
    <ul class="ix-hs-rooms">
        @foreach ($rooms as $room)
            <li><a href="{{ route('dashboard', ['view' => 'office']) }}#dept-{{ $room['key'] }}-h">{{ $room['label'] }}</a><span @class(['is-late' => $room['tone'] === 'over'])>{{ $room['need'] === 0 ? 'All clear' : $room['need'].' waiting' }}</span></li>
        @endforeach
    </ul>
    @if ($suggestions !== [])
        <p class="ix-hs-note">You could add {{ collect($suggestions)->pluck('name')->join(' or ') }}. <a href="{{ route('onboarding.recommendations') }}">See what suits the business</a></p>
    @endif
</section>
