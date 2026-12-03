@php
    $keep = fn (array $over) => route('earn.packs', array_filter(array_merge(['q' => $q, 'with' => $with, 'nothing' => $nothing ? 1 : null], $over), fn ($v) => $v !== null && $v !== '' && $v !== false));
@endphp
<x-app-layout title="Business packs">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Business packs</h1>
            <p class="ix-lede">Pick a small business, then follow its route one step at a time: who pays, what to charge, your first customer and the legal basics. Each pack was reviewed before it was published.</p>
        </div>
        @if (app(\App\Services\Earn\EarnFeatures::class)->available('idea_finder'))<a class="ix-btn" href="{{ route('earn.finder') }}">Not sure? Find one that fits</a>@endif
    </div>

    <div class="ix-packfind">
        <form method="get" action="{{ route('earn.packs') }}" role="search">
            @if ($with !== '')<input type="hidden" name="with" value="{{ $with }}">@endif
            @if ($nothing)<input type="hidden" name="nothing" value="1">@endif
            <div><label class="ix-label" for="q">Search packs</label>
                <input class="ix-input" id="q" name="q" type="search" value="{{ $q }}" maxlength="80" placeholder="tutor, design, bookkeeping"></div>
            <button class="ix-btn ix-btn--sm" type="submit">Search</button>
        </form>
        <nav aria-label="Filter packs">
            <ul class="ix-chips">
                <li><a href="{{ $keep(['with' => null, 'nothing' => null]) }}" @if ($with === '' && ! $nothing) aria-current="true" @endif>All packs</a></li>
                @foreach (\App\Models\BusinessPack::STARTS_WITH as $key => $label)
                    <li><a href="{{ $keep(['with' => $with === $key ? null : $key]) }}" @if ($with === $key) aria-current="true" @endif>Starts with {{ strtolower($label) }}</a></li>
                @endforeach
                <li><a href="{{ $keep(['nothing' => $nothing ? null : 1]) }}" @if ($nothing) aria-current="true" @endif>R0 to start</a></li>
            </ul>
        </nav>
    </div>

    @if ($packs->isEmpty())
        <p>{{ ($q !== '' || $with !== '' || $nothing) ? 'No pack matches that. Try fewer filters.' : 'No packs are published yet.' }} @if ($q !== '' || $with !== '' || $nothing)<a href="{{ route('earn.packs') }}">Show all packs</a>@endif</p>
    @else
        <p class="ix-hint" role="status">{{ $packs->count() }} {{ \Illuminate\Support\Str::plural('pack', $packs->count()) }}</p>
        <ol class="ix-plategrid" role="list">
            @foreach ($packs as $pack)
                <li>
                    <a class="ix-platecard" href="{{ route('earn.pack', $pack) }}">
                        <span class="ix-platecard__top"><span>{{ \App\Models\BusinessPack::PLACES[$pack->place] ?? '' }}</span><span>{{ count($pack->lines('steps')) }} steps</span></span>
                        <span class="ix-platecard__body"><strong>{{ $pack->title }}</strong><span>{{ $pack->offer }}</span></span>
                        <span class="ix-platecard__foot"><span>Starts with {{ strtolower(\App\Models\BusinessPack::STARTS_WITH[$pack->starts_with] ?? $pack->starts_with) }}</span><span><b>{{ $pack->hours_per_week }}</b> hours a week</span><span>{{ $pack->budget_cents === 0 ? 'R0 extra to start' : 'About '.\App\Models\Gig::money($pack->budget_cents) }}</span></span>
                    </a>
                </li>
            @endforeach
        </ol>
    @endif
</x-app-layout>
