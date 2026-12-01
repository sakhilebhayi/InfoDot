<x-app-layout title="Idea finder">
    @php($old = fn (string $k, $default = null) => old($k, $answers[$k] ?? $default))
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Find an idea that fits you</h1>
            <p class="ix-lede">Six questions, about two minutes. You do not need an account. We keep nothing unless you sign in and save your ideas.</p>
        </div>
    </div>
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    <form class="ix-form ix-settings__body" method="post" action="{{ route('earn.find') }}">
        @csrf
        <fieldset class="ix-settings__sec ix-earn__q">
            <legend><span class="ix-earn__qno" aria-hidden="true">1</span> What are you good at?</legend>
            <p class="ix-hint">Choose everything that is true, even if you have never been paid for it.</p>
            <div class="ix-choice__grid">
                @foreach (\App\Services\Earn\IdeaFinder::SKILLS as $k => $w)
                    <label class="ix-check"><input type="checkbox" name="skills[]" value="{{ $k }}" @checked(in_array($k, (array) $old('skills', []), true))> <span class="ix-check__text">{{ $w }}</span></label>
                @endforeach
            </div>
        </fieldset>
        <fieldset class="ix-settings__sec ix-earn__q">
            <legend><span class="ix-earn__qno" aria-hidden="true">2</span> What do you enjoy?</legend>
            <div class="ix-choice__grid">
                @foreach (\App\Services\Earn\IdeaFinder::ENJOYS as $k => $w)
                    <label class="ix-check"><input type="checkbox" name="enjoys[]" value="{{ $k }}" @checked(in_array($k, (array) $old('enjoys', []), true))> <span class="ix-check__text">{{ $w }}</span></label>
                @endforeach
            </div>
        </fieldset>
        @foreach ([['hours', '3', 'How much time can you give each week?', \App\Services\Earn\IdeaFinder::HOURS, '3'], ['budget', '4', 'How much can you spend to start?', \App\Services\Earn\IdeaFinder::BUDGET, '0'], ['device', '5', 'What do you have to work with?', \App\Services\Earn\IdeaFinder::DEVICE, 'phone'], ['place', '6', 'Where do you want to work?', \App\Services\Earn\IdeaFinder::PLACE, 'both']] as [$name, $no, $question, $options, $default])
            <fieldset class="ix-settings__sec ix-earn__q">
                <legend><span class="ix-earn__qno" aria-hidden="true">{{ $no }}</span> {{ $question }}</legend>
                <div class="ix-choice__grid">
                    @foreach ($options as $k => $w)
                        <label class="ix-check"><input type="radio" name="{{ $name }}" value="{{ $k }}" @checked((string) $old($name, $default) === (string) $k) required> <span class="ix-check__text">{{ $w }}</span></label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
        <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Show me ideas</button></div>
    </form>
</x-app-layout>
