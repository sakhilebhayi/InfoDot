<x-app-layout title="Business packs">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Business packs</h1>
            <p class="ix-lede">Small businesses you can start this week, each reviewed before it was published: what to charge, how to find a first customer, and the legal and tax basics.</p>
        </div>
        @if (app(\App\Services\Earn\EarnFeatures::class)->available('idea_finder'))<a class="ix-btn" href="{{ route('earn.finder') }}">Not sure? Find one that fits</a>@endif
    </div>

    <form class="ix-gigs__filter" method="get" action="{{ route('earn.packs') }}" role="search">
        <label class="ix-label" for="q">Search packs</label>
        <input class="ix-input" id="q" name="q" type="search" value="{{ $q }}" maxlength="80" placeholder="tutor, design, bookkeeping">
        <button class="ix-btn ix-btn--sm" type="submit">Search</button>
    </form>

    @if ($packs->isEmpty())
        <p>{{ $q !== '' ? 'No pack matches “'.$q.'”.' : 'No packs are published yet.' }}</p>
    @else
        <ol class="ix-earn__packs" role="list">
            @foreach ($packs as $pack)
                <li>
                    <a href="{{ route('earn.pack', $pack) }}">
                        <strong>{{ $pack->title }}</strong>
                        <span>{{ $pack->offer }}</span>
                        <span class="ix-hint">Starts with {{ strtolower(\App\Models\BusinessPack::STARTS_WITH[$pack->starts_with] ?? $pack->starts_with) }}. {{ \App\Models\BusinessPack::PLACES[$pack->place] ?? '' }}.</span>
                    </a>
                </li>
            @endforeach
        </ol>
    @endif
</x-app-layout>
