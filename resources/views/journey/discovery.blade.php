<x-app-layout title="Where is your business?">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Where is {{ $team->name }} today?</h1>
            <p class="ix-lede">A few questions so the advice and tools we suggest fit your business. Every question is optional, and you can change your answers whenever you like.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="ix-error" role="alert"><p>{{ $errors->first() }}</p></div>
    @endif

    <form method="POST" action="{{ route('journey.discovery.update') }}" class="ix-panel" data-discovery>
        @csrf
        <div class="ix-panel__body">
            <fieldset class="ix-choice">
                <legend class="ix-label">What stage is your business at?</legend>
                @foreach ($stages as $key => $label)
                    <label class="ix-choice__opt"><input type="radio" name="stage" value="{{ $key }}" @checked(old('stage', $stage) === $key)><span><b>{{ $label }}</b></span></label>
                @endforeach
            </fieldset>

            <fieldset class="ix-choice">
                <legend class="ix-label">What does your business offer?</legend>
                @foreach ($offerings as $key => $label)
                    <label class="ix-choice__opt"><input type="radio" name="offering" value="{{ $key }}" @checked(old('offering', $offering) === $key)><span><b>{{ $label }}</b></span></label>
                @endforeach
            </fieldset>

            <fieldset class="ix-choice">
                <legend class="ix-label">What is your biggest challenge right now? (up to {{ $maxChallenges }})</legend>
                @foreach ($challenges as $key => $label)
                    <label class="ix-choice__opt"><input type="checkbox" name="challenges[]" value="{{ $key }}" @checked(in_array($key, old('challenges', $selectedChallenges), true))><span><b>{{ $label }}</b></span></label>
                @endforeach
            </fieldset>

            @include('onboarding._objectives', ['selected' => old('objectives', $selected)])

            <p class="ix-hint">We use these answers only to suggest knowledge and platforms. They are not shown on your public page.</p>
            <p>
                <button type="submit" class="ix-btn ix-btn--primary">Save my answers</button>
                <a class="ix-btn ix-btn--ghost" href="{{ route('dashboard') }}">Not now</a>
            </p>
        </div>
    </form>
</x-app-layout>
