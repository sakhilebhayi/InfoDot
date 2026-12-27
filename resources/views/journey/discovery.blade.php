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
        <input type="hidden" name="business" value="{{ $team->uuid }}">
        <div class="ix-panel__body">
            <fieldset class="ix-choice" id="ask-stage">
                <legend class="ix-label">What stage is your business at?</legend>
                @foreach ($stages as $key => $label)
                    <label class="ix-choice__opt"><input type="radio" name="stage" value="{{ $key }}" @checked(old('stage', $stage) === $key)><span><b>{{ $label }}</b></span></label>
                @endforeach
            </fieldset>

            <fieldset class="ix-choice" id="ask-offering">
                <legend class="ix-label">What does your business offer?</legend>
                @foreach ($offerings as $key => $label)
                    <label class="ix-choice__opt"><input type="radio" name="offering" value="{{ $key }}" @checked(old('offering', $offering) === $key)><span><b>{{ $label }}</b></span></label>
                @endforeach
            </fieldset>

            <fieldset class="ix-choice" id="ask-model">
                <legend class="ix-label">Who does your business sell to?</legend>
                @foreach ($businessModels as $key => $label)
                    <label class="ix-choice__opt"><input type="radio" name="business_model" value="{{ $key }}" @checked(old('business_model', $businessModel) === $key)><span><b>{{ $label }}</b></span></label>
                @endforeach
            </fieldset>

            <fieldset class="ix-choice" id="ask-size">
                <legend class="ix-label">How many people work in the business, including you?</legend>
                @foreach ($sizeBands as $key => $label)
                    <label class="ix-choice__opt"><input type="radio" name="size_band" value="{{ $key }}" @checked(old('size_band', $sizeBand) === $key)><span><b>{{ $label }}</b></span></label>
                @endforeach
            </fieldset>

            <div class="ix-field" id="ask-employees">
                <label class="ix-label" for="employee_count">How many people does the business employ?</label>
                <input class="ix-input ix-input--narrow" id="employee_count" name="employee_count" type="number" inputmode="numeric" min="0" max="100000" step="1" value="{{ old('employee_count', $employeeCount) }}" aria-describedby="employee_count-hint">
                <p class="ix-hint" id="employee_count-hint">People on the payroll, not counting the owners. Enter 0 if nobody is employed yet, or leave it empty if you would rather not say.</p>
                @error('employee_count')<p class="ix-error">{{ $message }}</p>@enderror
            </div>

            <fieldset class="ix-choice" id="ask-challenges">
                <legend class="ix-label">What is your biggest challenge right now? (up to {{ $maxChallenges }})</legend>
                @foreach ($challenges as $key => $label)
                    <label class="ix-choice__opt"><input type="checkbox" name="challenges[]" value="{{ $key }}" @checked(in_array($key, old('challenges', $selectedChallenges), true))><span><b>{{ $label }}</b></span></label>
                @endforeach
            </fieldset>

            <div id="ask-objectives">
                @include('onboarding._objectives', ['selected' => old('objectives', $selected)])
            </div>

            <p class="ix-hint">We use these answers only to suggest knowledge, processes and platforms. They are not shown on your public page.</p>
            <p>
                <button type="submit" class="ix-btn ix-btn--primary">Save my answers</button>
                <a class="ix-btn ix-btn--ghost" href="{{ route('dashboard') }}">Not now</a>
            </p>
        </div>
    </form>
</x-app-layout>
