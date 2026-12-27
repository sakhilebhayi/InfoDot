<x-join.screen title="What is it called?" number="3" :back="route('joining.kind')" :lede="$situation === 'manage' ? 'If the business is already on InfoDot, ask its owner to invite you instead. You join it with this same account.' : null">
    <form class="ix-entry__form" method="POST" action="{{ route('joining.name.save') }}">
        @csrf
        <div class="ix-field">
            <label class="ix-label" for="join-name">Business name</label>
            <input class="ix-input" id="join-name" name="name" type="text" maxlength="255" value="{{ old('name') }}" required autofocus autocomplete="organization">
        </div>
        <fieldset class="ix-choice">
            <legend class="ix-label">Who can see its page?</legend>
            @foreach ($visibility as $value => $words)
                <label class="ix-choice__opt">
                    <input type="radio" name="visibility" value="{{ $value }}" @checked(old('visibility') === $value) required>
                    <span><b>{{ \Illuminate\Support\Str::before($words, ': ') }}</b><span class="ix-hint">{{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::after($words, ': ')) }}</span></span>
                </label>
            @endforeach
        </fieldset>
        <button type="submit" class="ix-btn ix-btn--primary ix-entry__go">Continue</button>
    </form>

    <form class="ix-join__or" method="POST" action="{{ route('joining.name.save') }}">
        @csrf
        <button type="submit" name="no_name" value="1" class="ix-btn ix-join__alt ix-entry__go" aria-describedby="join-noname">I have no name yet</button>
        <p class="ix-hint" id="join-noname">We call it “{{ \App\Services\Onboarding\Joining::NO_NAME }}” until you name it. Only you can see it.</p>
    </form>

    @if (in_array($situation, ['have', 'self', 'manage'], true))
        <p class="ix-entry__links"><a href="{{ route('onboarding.business', ['form' => 1]) }}">Fill it in from a website or document instead</a></p>
    @endif
</x-join.screen>
