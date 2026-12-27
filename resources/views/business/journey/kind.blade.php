<x-app-layout :title="'Kind of business: '.$team->name">
    <a class="ix-back" href="{{ route('business.journey.setup', $team) }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>Where {{ $team->name }} stands</a>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">What kind of business is it?</h1>
            <p class="ix-lede">The answer decides which processes are in your business journey and which are left out. Choose up to three, the main one first.</p>
        </div>
    </div>

    @include('business.processes._flash')

    @if ($chosen !== [])
        <section aria-labelledby="kind-now-h">
            <h2 class="ix-procsec" id="kind-now-h">Chosen</h2>
            <ul class="ix-kinds" data-kinds-chosen>
                @foreach ($chosen as $key => $kind)
                    <li>
                        <span><b>{{ $kind['name'] }}</b>@if ($loop->first && ! $loop->last) <span class="ix-hint">Main</span>@endif</span>
                        <form method="POST" action="{{ route('business.journey.kind.destroy', [$team, $key]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Remove<span class="ix-sr"> {{ $kind['name'] }}</span></button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="ix-vgap" aria-labelledby="kind-find-h">
        <h2 class="ix-procsec" id="kind-find-h">{{ $chosen === [] ? 'Find it' : 'Add another' }}</h2>
        <form method="GET" action="{{ route('business.journey.kind', $team) }}" role="search" class="ix-procgive">
            <label class="ix-label" for="kind-q">What the business does, or what you can do</label>
            <input class="dsr-filter ix-kinds__q" id="kind-q" name="q" type="search" maxlength="120" value="{{ $typed }}" placeholder="Hair salon, or I install cameras">
            <button type="submit" class="ix-btn ix-btn--ghost"><span class="material-symbols-rounded" aria-hidden="true">search</span>Search</button>
        </form>
        @error('kind')<p class="ix-error">{{ $message }}</p>@enderror

        @if ($full)
            <p class="ix-hint">Three are chosen, which is the most. Remove one to choose another.</p>
        @elseif ($found !== [])
            <p class="ix-hint" role="status">{{ $typed === '' ? 'All '.count($found).' kinds, by name.' : count($found).' '.\Illuminate\Support\Str::plural('match', count($found)).' for “'.$typed.'”.' }}@if ($typed !== '') <a href="{{ route('business.journey.kind', $team) }}">Show all</a>@endif</p>
            <ul class="ix-kinds ix-kinds--all">
                @foreach ($found as $key => $kind)
                    @continue(isset($chosen[$key]))
                    <li>
                        <span>{{ $kind['name'] }}</span>
                        <form method="POST" action="{{ route('business.journey.kind.store', $team) }}">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $key }}">
                            <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Choose<span class="ix-sr"> {{ $kind['name'] }}</span></button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @else
            <p role="status">Nothing in the list fits “{{ $typed }}”. Try another word, <a href="{{ route('business.journey.kind', $team) }}">see all kinds</a>, or keep your own words below.</p>
        @endif
    </section>

    @if ($chosen === [])
        <section class="ix-vgap" aria-labelledby="kind-own-h">
            <h2 class="ix-procsec" id="kind-own-h">Mine is not here</h2>
            <p class="ix-hint">Say it in your own words. You get the general journey, and InfoDot uses the words to decide which kinds to add.</p>
            <form method="POST" action="{{ route('business.journey.kind.store', $team) }}" class="ix-procgive">
                @csrf
                <label class="ix-label" for="kind-words">What the business does</label>
                <input class="dsr-filter ix-kinds__q" id="kind-words" name="words" type="text" maxlength="120" value="{{ old('words', $words ?? $typed) }}" required>
                <button type="submit" class="ix-btn ix-btn--ghost">Keep my words</button>
                @error('words')<p class="ix-error">{{ $message }}</p>@enderror
            </form>
        </section>
    @endif
</x-app-layout>
