<x-join.screen :title="$stages === [] ? 'What is hardest right now?' : 'Where is it now?'" number="4" :lede="'This is about '.$team->name.'. Leave out anything you would rather not say.'">
    <form class="ix-entry__form" method="POST" action="{{ route('joining.now.save', $team) }}">
        @csrf
        @if ($stages !== [])
            <fieldset class="ix-choice">
                <legend class="ix-label">How far along is it?</legend>
                @foreach ($stages as $key => $label)
                    <label class="ix-choice__opt ix-join__one"><input type="radio" name="stage" value="{{ $key }}" @checked(old('stage', $stage) === $key)><span><b>{{ $label }}</b></span></label>
                @endforeach
            </fieldset>
        @endif
        @if ($employs !== [])
            <div class="ix-field">
                <label class="ix-label" for="join-employs">Does anyone work for you?</label>
                <select class="ix-select" id="join-employs" name="employs">
                    <option value="">Choose one</option>
                    @foreach ($employs as $key => $label)<option value="{{ $key }}" @selected(old('employs', $employsNow) === $key)>{{ $label }}</option>@endforeach
                </select>
            </div>
        @endif
        <div class="ix-field">
            <label class="ix-label" for="join-challenge">What do you most need help with?</label>
            <select class="ix-select" id="join-challenge" name="challenge">
                <option value="">Choose one</option>
                @foreach ($challenges as $key => $label)<option value="{{ $key }}" @selected(old('challenge', $challenge) === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <button type="submit" class="ix-btn ix-btn--primary ix-entry__go">Show me my first step</button>
    </form>
</x-join.screen>
