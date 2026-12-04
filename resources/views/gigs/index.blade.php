<x-app-layout title="Gigs">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Gigs</h1>
            <p class="ix-lede">Small paid tasks from verified businesses. The business pays before the work starts; the money is held until it accepts the work.</p>
        </div>
        @auth
            <a class="ix-btn" href="{{ route('gigs.mine') }}">My gigs</a>
        @endauth
    </div>

    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif

    @auth
        @if ($whyNotEarner)
            <p class="ix-alert" role="note">To apply: {{ $whyNotEarner }} <a href="{{ route('gigs.earner') }}">Get set up</a></p>
        @endif
    @else
        <p class="ix-hint">Anyone can look. <a href="{{ route('login') }}">Sign in</a> or <a href="{{ route('register') }}">join InfoDot</a> to apply. Taking part is free.</p>
    @endauth

    <form class="ix-gigs__filter" method="get" action="{{ route('gigs.index') }}" aria-label="Filter gigs">
        <label class="ix-label" for="category">Kind of work</label>
        <select class="ix-select" id="category" name="category" x-data x-on:change="$el.form.requestSubmit()">
            <option value="">All kinds</option>
            @foreach (config('gigs.categories') as $key => $words)
                <option value="{{ $key }}" @selected($category === $key)>{{ $words }}</option>
            @endforeach
        </select>
        <noscript><button class="ix-btn ix-btn--sm" type="submit">Show</button></noscript>
    </form>

    <section class="ix-panel ix-panel--clip" aria-labelledby="gigs-h">
        <div class="ix-panel__body"><h2 class="ix-h2" id="gigs-h">Open gigs</h2></div>
        @if ($gigs->isEmpty())
            <div class="ix-panel__body">
                <p>No open gigs{{ $category ? ' of this kind' : '' }} right now. Businesses post new ones as they need help, so look again soon.</p>
            </div>
        @else
            <div class="ix-tablewrap">
                <table class="ix-table">
                    <thead><tr><th scope="col">Gig</th><th scope="col">Business</th><th scope="col">Kind</th><th scope="col" class="num">Pays</th><th scope="col">Due</th></tr></thead>
                    <tbody>
                        @foreach ($gigs as $gig)
                            <tr>
                                <td class="title" data-label="Gig"><a class="title" href="{{ route('gigs.show', $gig) }}">{{ $gig->title }}</a></td>
                                <td data-label="Business">{{ $gig->team->name }}</td>
                                <td data-label="Kind">{{ $gig->categoryWords() }}</td>
                                <td class="num" data-label="Pays">{{ \App\Models\Gig::money($gig->price_cents) }}</td>
                                <td data-label="Due"><time datetime="{{ $gig->due_on->toDateString() }}">{{ $gig->due_on->format('j M Y') }}</time></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
    {{ $gigs->links() }}

    <p class="ix-hint">Pay is what the business offers for the finished work. It is not a promise of income: how much you earn depends on the gigs you take and the work you deliver.</p>
</x-app-layout>
