@php
    [$title, $label, $example] = match ($situation) {
        'skills' => ['What can you do?', 'Say it in your own words', 'I install cameras'],
        'idea' => ['What is the idea?', 'What would the business do?', 'A bakery'],
        'start' => ['What kind of business will it be?', 'What will it do?', 'A hair salon'],
        default => ['What kind of business is it?', 'What does it do?', 'We fix burst pipes'],
    };
@endphp
<x-join.screen :title="$title" number="2" :back="route('joining.situation')" lede="Your answer decides which work InfoDot puts in front of you, and what it leaves out.">
    <form method="GET" action="{{ route('joining.kind') }}" role="search" class="ix-entry__form">
        <div class="ix-field">
            <label class="ix-label" for="join-q">{{ $label }}</label>
            <input class="dsr-filter" id="join-q" name="q" type="search" maxlength="120" value="{{ $typed !== '' ? $typed : $chosen['words'] }}" placeholder="{{ $example }}" autocomplete="off" @if ($typed === '') autofocus @endif>
        </div>
        <button type="submit" class="ix-btn {{ $typed === '' ? 'ix-btn--primary' : 'ix-join__alt' }} ix-entry__go">Find it</button>
    </form>

    @if ($typed !== '')
        @if ($found !== [])
            <h2 class="ix-label ix-join__h" role="status">{{ count($found) === 1 ? 'This is the closest' : 'Choose the closest' }}</h2>
            @include('onboarding.join._kinds', ['kinds' => $found])
        @else
            <p class="ix-join__h" role="status">Nothing in the list matches “{{ $typed }}”. You can keep your own words: you get the general journey, and InfoDot uses them to decide what to add.</p>
        @endif
        <form method="POST" action="{{ route('joining.kind.save') }}">
            @csrf
            <input type="hidden" name="words" value="{{ $typed }}">
            <button type="submit" class="ix-btn {{ $found === [] ? 'ix-btn--primary' : 'ix-join__alt' }} ix-entry__go">{{ $found === [] ? 'Keep my words' : 'None of these: keep my words' }}</button>
        </form>
    @endif

    <details class="ix-join__all">
        <summary>See all {{ count($all) }} kinds</summary>
        @include('onboarding.join._kinds', ['kinds' => $all])
    </details>

    <div class="ix-entry__links">
        @if ($situation === 'idea')<a href="{{ route('earn.finder') }}">Help me find an idea</a>@endif
        <form method="POST" action="{{ route('joining.kind.save') }}">@csrf<button type="submit" class="ix-link">Skip this question</button></form>
    </div>
</x-join.screen>
