@php
    $all = array_sum($kinds);
    $icons = ['design' => 'palette', 'social' => 'campaign', 'writing' => 'edit_note', 'translation' => 'language', 'data' => 'table_chart', 'research' => 'travel_explore', 'other' => 'add'];
    // "Design: logos, flyers, posters" is the full name; the part before the colon is enough on a card or a door
    $short = fn (string $words) => trim(explode(':', $words)[0]);
@endphp
<x-app-layout title="Gigs">
    <header class="ix-yard ix-yard--pack ix-yard--gigs">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All the ways to earn</a></p>
            <h1 class="ix-yard__h">{{ $all === 0 ? 'Small paid tasks from verified businesses' : ($all === 1 ? '1 paid gig open right now' : $all.' paid gigs open right now') }}</h1>
            <p class="ix-lede">{{ $all === 0 ? '' : 'Small paid tasks from verified businesses. ' }}The business pays before the work starts; the money is held until it accepts the work.</p>
        </div>
        <div class="ix-yard__go">
            @auth
                @if ($whyNotEarner)<a class="ix-btn ix-btn--primary" href="{{ route('gigs.earner') }}"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Get set up to apply</a>@endif
                <a @class(['ix-btn', 'ix-btn--primary' => ! $whyNotEarner]) href="{{ route('gigs.mine') }}"><span class="material-symbols-rounded" aria-hidden="true">checklist</span>My gigs</a>
            @else
                <a class="ix-btn ix-btn--primary" href="{{ route('login') }}"><span class="material-symbols-rounded" aria-hidden="true">person</span>Sign in to apply</a>
                <a class="ix-btn" href="{{ route('register') }}"><span class="material-symbols-rounded" aria-hidden="true">person_add</span>Join InfoDot</a>
            @endauth
        </div>
    </header>

    <dl class="ix-packfacts">
        <div><dt>Posted by</dt><dd>Verified businesses</dd></div>
        <div><dt>Paid</dt><dd>Before the work starts</dd></div>
        <div><dt>Held until</dt><dd>The work is accepted</dd></div>
        <div class="is-free"><dt>Taking part</dt><dd>Free</dd></div>
    </dl>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @auth
        @if ($whyNotEarner)<p class="ix-alert" role="note">To apply: {{ $whyNotEarner }} <a href="{{ route('gigs.earner') }}">Get set up</a></p>@endif
    @endauth

    <nav class="ix-yardfind ix-yardfind--kinds" aria-labelledby="kind-h">
        <div class="ix-have">
            <h2 class="ix-have__h" id="kind-h">What kind of work?</h2>
            <ul class="ix-have__doors" role="list">
                <li>
                    <a class="ix-have__door" href="{{ route('gigs.index') }}" @if (! $category) aria-current="true" @endif>
                        <span class="material-symbols-rounded" aria-hidden="true">grid_view</span>
                        <span class="ix-have__label">All kinds</span>
                        <span class="ix-have__count"><b>{{ $all }}</b> {{ $all === 1 ? 'gig' : 'gigs' }}</span>
                    </a>
                </li>
                @foreach (config('gigs.categories') as $key => $words)
                    @php($n = $kinds[$key] ?? 0)
                    <li>
                        <a class="ix-have__door" href="{{ route('gigs.index', ['category' => $key]) }}" title="{{ $words }}" @if ($category === $key) aria-current="true" @endif>
                            <span class="material-symbols-rounded" aria-hidden="true">{{ $icons[$key] ?? 'add' }}</span>
                            <span class="ix-have__label">{{ $short($words) }}</span>
                            <span class="ix-have__count"><b>{{ $n }}</b> {{ $n === 1 ? 'gig' : 'gigs' }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </nav>

    <h2 class="ix-sr" id="gigs-h">Open gigs</h2>
    @if ($gigs->isEmpty())
        <div class="ix-yardempty">
            <p>No open gigs{{ $category ? ' of this kind' : '' }} right now. Businesses post new ones as they need help, so look again soon.</p>
            @if ($category && $all > 0)<a class="ix-btn" href="{{ route('gigs.index') }}">Show all {{ $all }}</a>@endif
        </div>
    @else
        <ol class="ix-plategrid" role="list" aria-labelledby="gigs-h">
            @foreach ($gigs as $gig)
                <li>
                    <a class="ix-platecard ix-platecard--gig" href="{{ route('gigs.show', $gig) }}">
                        <span class="ix-platecard__top">
                            <span>{{ $short($gig->categoryWords()) }}</span>
                            <span class="ix-platecard__steps">Pays <b>{{ \App\Models\Gig::money($gig->price_cents) }}</b></span>
                        </span>
                        <span class="ix-platecard__body"><strong>{{ $gig->title }}</strong><span>{{ $gig->team->name }}, a verified business</span></span>
                        <span class="ix-platecard__facts">
                            <span><em>Due</em><time datetime="{{ $gig->due_on->toDateString() }}">{{ $gig->due_on->format('j M Y') }}</time></span>
                        </span>
                        <span class="ix-platecard__open" aria-hidden="true">See the gig<span class="material-symbols-rounded">arrow_forward</span></span>
                    </a>
                </li>
            @endforeach
        </ol>
    @endif
    {{ $gigs->links() }}

    <p class="ix-hint">Pay is what the business offers for the finished work. Nothing here promises income: how much you earn depends on the gigs you take and the work you deliver.</p>
</x-app-layout>
