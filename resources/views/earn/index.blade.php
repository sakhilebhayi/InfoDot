@php
    $features = app(\App\Services\Earn\EarnFeatures::class);
    $packCount = $doors['total'] ?? 0;
    // Every way to earn that is open, in the order a newcomer would try them. A fact is shown only where there is a true one to show.
    $ways = array_values(array_filter([
        in_array('idea_finder', $open, true) ? ['icon' => 'lightbulb', 'href' => route('earn.finder'), 'title' => 'Find an idea that fits you', 'text' => 'Answer a few questions about your skills, time and budget, and get three to five small businesses that fit.', 'fact' => '<b>2</b> minutes', 'go' => 'Answer the questions'] : null,
        in_array('business_packs', $open, true) ? ['icon' => 'storefront', 'href' => route('earn.packs'), 'title' => 'Pick a ready-made business', 'text' => 'Step-by-step guides with what to charge, a first-customer script, templates, and the legal and tax basics.', 'fact' => $packCount > 0 ? '<b>'.$packCount.'</b> '.\Illuminate\Support\Str::plural('pack', $packCount) : null, 'go' => 'See the packs'] : null,
        in_array('gigs', $open, true) ? ['icon' => 'task_alt', 'href' => route('gigs.index'), 'title' => 'Do a paid gig', 'text' => 'Small tasks from verified businesses. The business pays first; the money is held until it accepts your work.', 'fact' => null, 'go' => 'See the gigs'] : null,
        $features->available('sell_what_you_know') && config('seminars.listed') ? ['icon' => 'school', 'href' => route('earn.sell'), 'title' => 'Sell what you know', 'text' => 'Turn helpful answers into seminars and lessons, one step at a time.', 'fact' => null, 'go' => 'See how it works'] : null,
        $features->available('partners') ? ['icon' => 'groups', 'href' => route('earn.partners'), 'title' => 'Become a Dot partner', 'text' => 'Help local businesses get set up on InfoDot and earn a share of their paid licences.', 'fact' => null, 'go' => 'See how it works'] : null,
        $features->available('copy_a_business') ? ['icon' => 'content_copy', 'href' => route('earn.models'), 'title' => 'Copy a business that works', 'text' => 'How verified businesses started, shared by choice, so you can start the same where you live.', 'fact' => null, 'go' => 'See the businesses'] : null,
        $features->available('first_income_challenge') ? ['icon' => 'flag', 'href' => route('earn.challenge'), 'title' => 'Take the 30-day challenge', 'text' => 'One small task a day, from choosing an idea to your first paid job.', 'fact' => '<b>30</b> days', 'go' => 'See the challenge'] : null,
    ]));
    $have = $doors ? [
        ['icon' => 'smartphone', 'label' => 'A phone', 'href' => route('earn.packs', ['with' => 'phone']), 'count' => $doors['phone']],
        ['icon' => 'desktop_windows', 'label' => 'A laptop', 'href' => route('earn.packs', ['with' => 'laptop']), 'count' => $doors['laptop']],
        ['icon' => 'badge', 'label' => 'A skill I already have', 'href' => route('earn.packs', ['with' => 'skill']), 'count' => $doors['skill']],
        ['icon' => 'payments', 'label' => 'No money to put in', 'href' => route('earn.packs', ['nothing' => 1]), 'count' => $doors['nothing']],
    ] : [];
    $finder = in_array('idea_finder', $open, true);
@endphp
<x-app-layout title="Earn">
    <header class="ix-yard">
        <div class="ix-yard__say">
            <h1 class="ix-yard__h">{{ count($ways) }} {{ \Illuminate\Support\Str::plural('way', count($ways)) }} to start earning without a business idea</h1>
            <p class="ix-lede">Start with what you already have. Taking part is free; what you earn depends on the work you do.</p>
        </div>
        @if ($finder || $lucky)
            <div class="ix-yard__go">
                @if ($finder)<a class="ix-btn ix-btn--primary" href="{{ route('earn.finder') }}"><span class="material-symbols-rounded" aria-hidden="true">lightbulb</span>Find one that fits me</a>@endif
                @if ($lucky)<a class="ix-btn" href="{{ route('earn.pack', $lucky) }}" data-yard-lucky><span class="material-symbols-rounded" aria-hidden="true">bolt</span>Pick a business for me</a>@endif
            </div>
        @endif
    </header>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif

    @if ($have !== [] && $packCount > 0)
        <section class="ix-yardfind" aria-label="Find a business pack">
            <nav class="ix-have" aria-labelledby="have-h">
                <h2 class="ix-have__h" id="have-h">What do you have right now?</h2>
                <ul class="ix-have__doors" role="list">
                    @foreach ($have as $door)
                        <li>
                            <a class="ix-have__door" href="{{ $door['href'] }}">
                                <span class="material-symbols-rounded" aria-hidden="true">{{ $door['icon'] }}</span>
                                <span class="ix-have__label">{{ $door['label'] }}</span>
                                <span class="ix-have__count"><b>{{ $door['count'] }}</b> {{ \Illuminate\Support\Str::plural('pack', $door['count']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <form class="ix-yardsearch" method="get" action="{{ route('earn.packs') }}" role="search">
                <label class="ix-label" for="q">Or search for a kind of work</label>
                <div class="ix-yardsearch__row">
                    <input class="ix-input" id="q" name="q" type="search" maxlength="80" placeholder="tutor, cakes, cleaning, repairs">
                    <button class="ix-btn" type="submit">Search</button>
                </div>
            </form>
        </section>
    @endif

    <section aria-labelledby="ways-h">
        <div class="ix-yardcount"><h2 class="ix-ways__h" id="ways-h">Choose how you want to start</h2></div>
        <ol class="ix-ways" role="list">
            @foreach ($ways as $way)
                <li>
                    <a class="ix-way" href="{{ $way['href'] }}">
                        <span class="ix-way__icon material-symbols-rounded" aria-hidden="true">{{ $way['icon'] }}</span>
                        <span class="ix-way__body"><strong>{{ $way['title'] }}</strong><span>{{ $way['text'] }}</span></span>
                        <span class="ix-way__foot">
                            <span class="ix-way__fact">{!! $way['fact'] ?? '' !!}</span>
                            <span class="ix-way__open">{{ $way['go'] }}<span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span></span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>
    </section>

    @if ($saved->isNotEmpty())
        <section class="ix-panel ix-panel--clip ix-ways__saved" aria-labelledby="saved-h">
            <div class="ix-panel__body"><h2 class="ix-h2" id="saved-h">Your saved ideas</h2><p class="ix-hint">Only you can see these.</p></div>
            <div class="ix-tablewrap">
                <table class="ix-table">
                    <thead><tr><th scope="col">Saved</th><th scope="col">Ideas</th><th scope="col"></th></tr></thead>
                    <tbody>
                        @foreach ($saved as $result)
                            <tr>
                                <td data-label="Saved"><time datetime="{{ $result->created_at->toIso8601String() }}">{{ $result->created_at->format('j M Y') }}</time></td>
                                <td data-label="Ideas">
                                    @foreach ($result->pack_slugs as $slug)
                                        @php($p = $packs->firstWhere('slug', $slug))
                                        @if ($p)<a href="{{ route('earn.pack', $p) }}">{{ $p->title }}</a>@if (! $loop->last), @endif @endif
                                    @endforeach
                                </td>
                                <td><form method="post" action="{{ route('earn.forget', $result->id) }}">@csrf<button class="ix-btn ix-btn--ghost ix-btn--sm" type="submit">Delete</button></form></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <p class="ix-hint ix-ways__note">Nothing here promises income, work or customers. Never pay anyone to "start" a business or join a scheme found through InfoDot; report it instead.@auth <a href="{{ route('earn.export') }}">Download your Earn data</a>.@endauth</p>
</x-app-layout>
