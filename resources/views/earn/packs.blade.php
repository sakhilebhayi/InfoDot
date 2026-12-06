@php
    $keep = fn (array $over) => route('earn.packs', array_filter(array_merge(['q' => $q, 'with' => $with, 'nothing' => $nothing ? 1 : null], $over), fn ($v) => $v !== null && $v !== '' && $v !== false));
    $filtered = $q !== '' || $with !== '' || $nothing;
    $finder = app(\App\Services\Earn\EarnFeatures::class)->available('idea_finder');
    // The "what do you have" doors: each is a filter, with the number of packs behind it.
    $have = [
        ['key' => 'phone', 'icon' => 'smartphone', 'label' => 'A phone', 'href' => $keep(['with' => $with === 'phone' ? null : 'phone']), 'on' => $with === 'phone', 'count' => $doors['phone']],
        ['key' => 'laptop', 'icon' => 'desktop_windows', 'label' => 'A laptop', 'href' => $keep(['with' => $with === 'laptop' ? null : 'laptop']), 'on' => $with === 'laptop', 'count' => $doors['laptop']],
        ['key' => 'skill', 'icon' => 'badge', 'label' => 'A skill I already have', 'href' => $keep(['with' => $with === 'skill' ? null : 'skill']), 'on' => $with === 'skill', 'count' => $doors['skill']],
        ['key' => 'nothing', 'icon' => 'payments', 'label' => 'No money to put in', 'href' => $keep(['nothing' => $nothing ? null : 1]), 'on' => $nothing, 'count' => $doors['nothing']],
    ];
@endphp
<x-app-layout title="Business packs">
    <header class="ix-yard">
        <div class="ix-yard__say">
            <h1 class="ix-yard__h">{{ $doors['total'] }} {{ \Illuminate\Support\Str::plural('business', $doors['total']) }} you could start. Which one is yours?</h1>
            <p class="ix-lede">Pick a small business, then follow its route one step at a time: who pays, what to charge, your first customer and the legal basics. Each pack was reviewed before it was published.</p>
        </div>
        @if ($finder || $lucky)
            <div class="ix-yard__go">
                @if ($finder)<a class="ix-btn ix-btn--primary" href="{{ route('earn.finder') }}"><span class="material-symbols-rounded" aria-hidden="true">lightbulb</span>Find one that fits me</a>@endif
                @if ($lucky)<a class="ix-btn" href="{{ route('earn.pack', $lucky) }}" data-yard-lucky><span class="material-symbols-rounded" aria-hidden="true">bolt</span>Pick one for me</a>@endif
            </div>
        @endif
    </header>

    <section class="ix-yardfind" aria-label="Find a pack">
        <nav class="ix-have" aria-labelledby="have-h">
            <h2 class="ix-have__h" id="have-h">What do you have right now?</h2>
            <ul class="ix-have__doors" role="list">
                @foreach ($have as $door)
                    <li>
                        <a class="ix-have__door" href="{{ $door['href'] }}" @if ($door['on']) aria-current="true" @endif>
                            <span class="material-symbols-rounded" aria-hidden="true">{{ $door['icon'] }}</span>
                            <span class="ix-have__label">{{ $door['label'] }}</span>
                            <span class="ix-have__count"><b>{{ $door['count'] }}</b> {{ \Illuminate\Support\Str::plural('pack', $door['count']) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <form class="ix-yardsearch" method="get" action="{{ route('earn.packs') }}" role="search">
            @if ($with !== '')<input type="hidden" name="with" value="{{ $with }}">@endif
            @if ($nothing)<input type="hidden" name="nothing" value="1">@endif
            <label class="ix-label" for="q">Or search for a kind of work</label>
            <div class="ix-yardsearch__row">
                <input class="ix-input" id="q" name="q" type="search" value="{{ $q }}" maxlength="80" placeholder="tutor, cakes, cleaning, repairs">
                <button class="ix-btn" type="submit">Search</button>
            </div>
        </form>
    </section>

    @if ($packs->isEmpty())
        <div class="ix-yardempty">
            <p><strong>{{ $filtered ? 'No pack matches that yet.' : 'No packs are published yet.' }}</strong> @if ($filtered) Try a different word, or take a filter off.@endif</p>
            @if ($filtered)<a class="ix-btn" href="{{ route('earn.packs') }}">Show all packs</a>@endif
        </div>
    @else
        <div class="ix-yardcount">
            <p role="status"><b>{{ $packs->count() }}</b> {{ \Illuminate\Support\Str::plural('pack', $packs->count()) }}{{ $filtered ? ' that fit' : ', A to Z' }}</p>
            @if ($filtered)<a href="{{ route('earn.packs') }}">Show all {{ $doors['total'] }}</a>@endif
        </div>
        <ol class="ix-plategrid" role="list" data-load-more="24" data-load-more-noun="packs">
            @foreach ($packs as $pack)
                @include('earn.partials.pack-card', ['pack' => $pack])
            @endforeach
        </ol>
    @endif
</x-app-layout>
