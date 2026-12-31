<x-app-layout>
    @php
        $results = $search['results'];
        $reasons = $search['reasons'];
        $here = array_filter(['q' => $f['q'] ?? null, 'category' => $f['category'] ?? null, 'location' => $f['location'] ?? null, 'size' => $f['size'] ?? null,
            'type' => $f['type'] ?? null, 'verified' => $f['verified'] ? 1 : null, 'sort' => $f['sort'] ?? null, 'all' => ($f['all'] ?? false) ? 1 : null]);
        $category = $categories->firstWhere('slug', $f['category'] ?? null);
    @endphp

    @push('meta')
        <meta name="description" content="Find businesses on InfoDot by what they do, where they work and what they offer.">
        <link rel="canonical" href="{{ route('businesses.index') }}">
        <meta property="og:site_name" content="InfoDot">
        <meta property="og:type" content="website">
        <meta property="og:title" content="Business Network · InfoDot">
        <meta property="og:description" content="Find businesses on InfoDot by what they do, where they work and what they offer.">
        <meta property="og:url" content="{{ route('businesses.index') }}">
        @include('partials.share-image')
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) { document.documentElement.classList.add('has-motion'); window.__motionFailsafe = window.setTimeout(function () { document.documentElement.classList.add('motion-failsafe'); }, 1200); }</script>
        {!! \App\Support\OptionalVite::tags('resources/js/pages.js') !!}
    @endpush

    <div class="pg-dir">
    <header class="ix-dir__head">
        <span class="pg-plate" data-pg-plate style="--pg-tone: var(--ix-people)">Find a business</span>
        <h1 class="ix-h1 pg-hero__title" data-pg-in>Business Network</h1>
        <p class="ix-lede">Find a business by what it does, where it works or what it offers. Ask the way you would ask a person: “accounting firms in Johannesburg”.</p>
        @auth
            @php
                $mine = auth()->user()->currentTeam;
                $canList = $mine && ! $mine->personal_team && auth()->user()->can('updateProfile', $mine);
            @endphp
            <p class="ix-hint">
                @if ($canList)
                    {{ $mine->listing()['listed'] ? $mine->name.' is listed.' : $mine->name.' is not listed yet.' }} <a href="{{ route('business.edit', $mine) }}#directory">Open its listing</a>.
                @else
                    Run a business? <a href="{{ route('teams.create') }}">Add your business</a>.
                @endif
            </p>
        @endauth

        <form class="ix-dir__form" method="get" action="{{ route('businesses.index') }}" role="search" aria-label="Search businesses">
            {{-- The top bar's pill (owner, 2026-12-15); its arrow submits this form with the filters below. --}}
            <div class="ix-dir__bar">
                <x-dot.search :page="true" :form="false" id="dir-q" name="q" :value="$f['q'] ?? ''" label="What do you need, and where?"
                              placeholder="What do you need, and where?" maxlength="120" :autofocus="! $searching" />
            </div>

            @php
            $filtering = collect($f)->only(['category', 'location', 'size', 'type', 'sort'])->filter()->isNotEmpty() || $f['verified']
            @endphp
            <details class="ix-dir__more" open data-fold-on-phone @if($filtering) data-active @endif>
            <summary class="ix-btn ix-btn--ghost"><span class="material-symbols-rounded" aria-hidden="true">tune</span>Filters @if($filtering)<span class="ix-hint">in use</span>@endif</summary>
            <div class="ix-dir__filters">
                <label class="ix-dir__filter">
                    <span>Category</span>
                    <select class="ix-select" name="category">
                        <option value="">Any</option>
                        @foreach ($categories as $c)<option value="{{ $c->slug }}" @selected(($f['category'] ?? null) === $c->slug)>{{ $c->name }}</option>@endforeach
                    </select>
                </label>
                <label class="ix-dir__filter">
                    <span>Location</span>
                    <input class="ix-input" name="location" maxlength="80" value="{{ $f['location'] ?? '' }}" placeholder="Town, city or province">
                </label>
                <label class="ix-dir__filter">
                    <span>Type</span>
                    <select class="ix-select" name="type">
                        <option value="">Any</option>
                        @foreach ($types as $value => $label)<option value="{{ $value }}" @selected(($f['type'] ?? null) === $value)>{{ $label }}</option>@endforeach
                    </select>
                </label>
                @if ($sizes->isNotEmpty())
                    <label class="ix-dir__filter">
                        <span>Size</span>
                        <select class="ix-select" name="size">
                            <option value="">Any</option>
                            @foreach ($sizes as $size)<option value="{{ $size }}" @selected(($f['size'] ?? null) === $size)>{{ $size }}</option>@endforeach
                        </select>
                    </label>
                @endif
                <label class="ix-dir__filter">
                    <span>Order</span>
                    <select class="ix-select" name="sort">
                        <option value="">Best match</option>
                        <option value="newest" @selected(($f['sort'] ?? null) === 'newest')>Newest on InfoDot</option>
                        <option value="name" @selected(($f['sort'] ?? null) === 'name')>Name, A to Z</option>
                    </select>
                </label>
                <label class="ix-dir__check"><input type="checkbox" name="verified" value="1" @checked($f['verified'])> Verified by InfoDot only</label>
                <input type="hidden" name="view" value="{{ $view }}">
                <button type="submit" class="ix-btn">Apply</button>
            </div>
            </details>
            {{-- Folded here, as the page is parsed, so the first paint already has the folded filters: folding in app.js (a deferred module) moved the
                 results up after the first paint on a phone (CLS 0.11 to 0.14). The same rule as app.js, which stays as the fallback. --}}
            <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">(function (s) { var d = s.previousElementSibling; if (d && d.hasAttribute('data-fold-on-phone') && ! d.hasAttribute('data-active') && window.matchMedia('(max-width: 640px)').matches) { d.open = false; } })(document.currentScript);</script>
        </form>
        @if ($guest)
            <p class="ix-hint ix-guestnote" role="note">You are seeing businesses listed for everyone. <a href="{{ route('login') }}">Sign in</a> to also see the ones listed for InfoDot users.</p>
        @endif
    </header>
    <figure class="pg-photo" data-pg-photo>
        <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/market-door-1600.jpg') }}" srcset="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/market-door-800.jpg') }} 800w, {{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/market-door-1600.jpg') }} 1600w" sizes="(max-width: 900px) 100vw, 40vw" alt="A pine door with stained glass leaning against a car at an outdoor market in Cape Town" width="1600" height="1067" decoding="async" loading="lazy" decoding="async">
    </figure>
    </div>

    @if ($searching)
        <section class="ix-dir__found" aria-labelledby="found-h">
            <div class="ix-dir__sum">
                <div>
                    <h2 id="found-h" class="ix-dir__count"><span class="ix-stencil-num">{{ $results->total() }}</span> {{ \Illuminate\Support\Str::plural('business', $results->total()) }}</h2>
                    <p class="ix-hint">
                        {!! collect([
                            $search['words'] ? 'Looking for <b>'.e(implode(', ', $search['words'])).'</b>' : 'All listed businesses',
                            $category ? 'in the category <b>'.e($category->name).'</b>' : null,
                            $search['location'] ? 'located in or serving <b>'.e($search['location']).'</b>' : null,
                        ])->filter()->implode(' ').($f['verified'] ? ', verified only' : '').'.' !!}
                        <a href="{{ route('businesses.index', ['view' => $view === 'grid' ? null : $view]) }}">Start again</a>
                    </p>
                </div>
                <div class="ix-filters" role="group" aria-label="Show results as">
                    <a class="ix-pill" href="{{ route('businesses.index', $here + ['view' => 'grid']) }}" @if($view === 'grid') aria-current="true" @endif><span class="material-symbols-rounded" aria-hidden="true">grid_view</span>Grid</a>
                    <a class="ix-pill" href="{{ route('businesses.index', $here + ['view' => 'list']) }}" @if($view === 'list') aria-current="true" @endif><span class="material-symbols-rounded" aria-hidden="true">view_list</span>List</a>
                </div>
            </div>

            @if ($results->isEmpty())
                <div class="ix-empty">
                    <h2>No listed business matches that yet</h2>
                    <p>Try fewer words, a nearby town, or a wider category. Only businesses that chose to be listed appear here{{ $guest ? ', and you are seeing the ones listed for everyone' : '' }}.</p>
                    <a class="ix-btn" href="{{ route('businesses.index') }}">Browse all businesses</a>
                </div>
            @else
                <ul class="ix-dir__results {{ $view === 'list' ? 'is-list' : 'is-grid' }}">
                    @foreach ($results as $team)
                        @include('businesses._card', ['team' => $team, 'why' => $reasons[$team->id] ?? []])
                    @endforeach
                </ul>
                @include('partials.pager', ['pager' => $results, 'label' => 'Businesses'])
            @endif
        </section>
    @else
        @if ($featured->isNotEmpty())
            <section class="ix-dir__browse ix-featured" aria-labelledby="feat-h">
                <div class="ix-featured__head">
                    <h2 id="feat-h" class="ix-dir__h2">Featured</h2>
                    <p class="ix-hint">A placement InfoDot gave under <a href="{{ route('businesses.featured') }}">published rules</a>. It is not a rating, a recommendation or a verification.</p>
                </div>
                <ul class="ix-dir__results is-grid">
                    @foreach ($featured as $team)
                        @include('businesses._card', ['team' => $team, 'why' => []])
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="ix-dir__browse" aria-labelledby="cat-h">
            <h2 id="cat-h" class="ix-dir__h2">Browse by category</h2>
            @php
                $showCounts = $browse['categories']->sum('teams_count') >= 12;
                $liveCats = $browse['categories']->filter(fn ($c) => $c->teams_count > 0);
                $quietCats = $browse['categories']->filter(fn ($c) => $c->teams_count === 0);
            @endphp
            <ul class="ix-dir__cats ix-dir__cats--live">
                @foreach ($liveCats as $c)
                    <li>
                        <a href="{{ route('businesses.index', ['category' => $c->slug]) }}">
                            <span class="ix-dir__catname">{{ $c->name }}</span>
                            @if ($showCounts)<span class="ix-dir__catn">{{ $c->teams_count }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($quietCats->isNotEmpty())
                <details class="ix-dir__more-cats">
                    <summary><span class="material-symbols-rounded" aria-hidden="true">add</span>{{ $quietCats->count() }} more {{ \Illuminate\Support\Str::plural('category', $quietCats->count()) }}</summary>
                    <ul class="ix-dir__cats">
                        @foreach ($quietCats as $c)
                            <li>
                                <a href="{{ route('businesses.index', ['category' => $c->slug]) }}" class="is-empty">
                                    <span class="ix-dir__catname">{{ $c->name }}</span>
                                    
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>

        @if ($places && ($places['towns'] || $places['provinces']))
            <section class="ix-dir__browse" aria-labelledby="place-h">
                <h2 id="place-h" class="ix-dir__h2">Browse by place</h2>
                <p class="ix-hint ix-dir__placehint">Towns and provinces as businesses gave them. InfoDot does not check addresses, so there is no map.</p>
                <ul class="ix-dir__svcs">
                    @foreach ($places['provinces'] as $p)<li><a href="{{ route('businesses.index', ['location' => $p['place']]) }}"><b>{{ $p['place'] }}</b> <span>{{ $p['businesses'] }}</span></a></li>@endforeach
                    @foreach ($places['towns'] as $p)<li><a href="{{ route('businesses.index', ['location' => $p['place']]) }}">{{ $p['place'] }} <span>{{ $p['businesses'] }}</span></a></li>@endforeach
                </ul>
            </section>
        @endif

        @if ($browse['services']->isNotEmpty())
            <section class="ix-dir__browse" aria-labelledby="svc-h">
                <h2 id="svc-h" class="ix-dir__h2">Services on offer</h2>
                <ul class="ix-dir__svcs">
                    @foreach ($browse['services'] as $s)
                        <li><a href="{{ route('businesses.index', ['q' => $s->name]) }}">{{ $s->name }} <span>{{ $s->businesses }}</span></a></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="ix-dir__browse" aria-labelledby="new-h">
            <h2 id="new-h" class="ix-dir__h2">Recently listed</h2>
            @if ($browse['newest']->isEmpty())
                <div class="ix-empty">
                    <h2>No business is listed yet</h2>
                    <p>Businesses appear here once they choose to be listed and say what they do.@auth If you run one, open its profile and choose who can find it.@endauth</p>
                </div>
            @else
                <ul class="ix-dir__results is-grid">
                    @foreach ($browse['newest'] as $team)
                        @include('businesses._card', ['team' => $team, 'why' => []])
                    @endforeach
                </ul>
                <p class="ix-vgap"><a class="ix-btn" href="{{ route('businesses.index', ['all' => 1, 'sort' => 'newest']) }}">See every listed business</a></p>
            @endif
        </section>
    @endif
</x-app-layout>
