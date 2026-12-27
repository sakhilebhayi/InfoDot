<x-app-layout title="Idea finder">
    @php
        $old = fn (string $k, $default = null) => old($k, $answers[$k] ?? $default);
        $questions = [
            ['name' => 'skills', 'many' => true, 'q' => 'What are you good at?', 'hint' => 'Choose everything that is true, even if you have never been paid for it.', 'options' => \App\Services\Earn\IdeaFinder::SKILLS, 'default' => []],
            ['name' => 'enjoys', 'many' => true, 'q' => 'What do you enjoy?', 'hint' => 'Skip this one if nothing fits.', 'options' => \App\Services\Earn\IdeaFinder::ENJOYS, 'default' => []],
            ['name' => 'hours', 'many' => false, 'q' => 'How much time can you give each week?', 'hint' => null, 'options' => \App\Services\Earn\IdeaFinder::HOURS, 'default' => '3'],
            ['name' => 'budget', 'many' => false, 'q' => 'How much can you spend to start?', 'hint' => null, 'options' => \App\Services\Earn\IdeaFinder::BUDGET, 'default' => '0'],
            ['name' => 'device', 'many' => false, 'q' => 'What do you have to work with?', 'hint' => null, 'options' => \App\Services\Earn\IdeaFinder::DEVICE, 'default' => 'phone'],
            ['name' => 'place', 'many' => false, 'q' => 'Where do you want to work?', 'hint' => null, 'options' => \App\Services\Earn\IdeaFinder::PLACE, 'default' => 'both'],
        ];
    @endphp
    <header class="ix-yard ix-yard--pack ix-yard--finder">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All the ways to earn</a></p>
            <h1 class="ix-yard__h">{{ count($questions) }} questions, then the businesses that fit you</h1>
            <p class="ix-lede">About two minutes. You do not need an account. We keep nothing unless you sign in and save your ideas.</p>
            @if ($bySkill)<p class="ix-yard__other">Already have a trade or a skill? <a href="{{ route('skills') }}">Start from what you know how to do</a>.</p>@endif
        </div>
    </header>
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    <form class="ix-finder" method="post" action="{{ route('earn.find') }}" data-finder data-packs='@json($fits)'>
        @csrf
        @foreach ($questions as $i => $question)
            <fieldset class="ix-fq">
                <legend class="ix-fq__q"><span class="ix-fq__no" aria-hidden="true">{{ $i + 1 }}</span><span>{{ $question['q'] }}</span></legend>
                @if ($question['hint'])<p class="ix-fq__hint">{{ $question['hint'] }}</p>@endif
                <div class="ix-chips">
                    @foreach ($question['options'] as $k => $w)
                        <label class="ix-chip">
                            @if ($question['many'])
                                <input type="checkbox" name="{{ $question['name'] }}[]" value="{{ $k }}" @checked(in_array((string) $k, array_map('strval', (array) $old($question['name'], [])), true))>
                            @else
                                <input type="radio" name="{{ $question['name'] }}" value="{{ $k }}" @checked((string) $old($question['name'], $question['default']) === (string) $k) required>
                            @endif
                            <span class="ix-chip__text">{{ $w }}</span>
                            <span class="ix-chip__tick material-symbols-rounded" aria-hidden="true">check</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach

        <div class="ix-finderbar">
            <p class="ix-finderbar__fit" role="status" data-fit>Choose at least one thing you are good at.</p>
            <button class="ix-btn ix-btn--primary" type="submit">Show me ideas<span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span></button>
        </div>
    </form>
</x-app-layout>
