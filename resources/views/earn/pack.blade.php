<x-app-layout :title="$pack->title">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $pack->title }}</h1>
            <p class="ix-lede">{{ $pack->offer }}</p>
            <div class="ix-meta">
                <span>Starts with {{ strtolower(\App\Models\BusinessPack::STARTS_WITH[$pack->starts_with] ?? $pack->starts_with) }}</span>
                <span>{{ \App\Models\BusinessPack::PLACES[$pack->place] ?? '' }}</span>
                <span>{{ $pack->costToStart() }}</span>
                @if ($ratingCount >= 3)<span>Rated {{ $ratingAverage }} out of 5 by {{ $ratingCount }} people</span>@endif
            </div>
        </div>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    <div class="ix-prose--ledger ix-earn__pack">
        @foreach (\App\Models\BusinessPack::SECTIONS as $field => $heading)
            @continue(trim((string) $pack->getAttribute($field)) === '')
            <h2 id="sec-{{ $field }}">{{ $heading }}</h2>
            <div>
                @if ($field === 'steps')
                    <ol>@foreach ($pack->lines($field) as $line)<li>{{ $line }}</li>@endforeach</ol>
                @elseif (count($pack->lines($field)) > 1)
                    <ul>@foreach ($pack->lines($field) as $line)<li>{{ $line }}</li>@endforeach</ul>
                @else
                    <p>{{ $pack->getAttribute($field) }}</p>
                @endif
            </div>
        @endforeach
        @if ($pack->toolNames() !== [])
            <h2 id="sec-tools">Tools in the kit</h2>
            <div><p>{{ implode(', ', $pack->toolNames()) }}, opened with your InfoDot account.</p></div>
        @endif
    </div>

    <p class="ix-hint">Prices are examples, not promises: what you earn depends on you and your customers. Legal and tax notes are general information, not advice. Reviewed {{ $pack->reviewed_at?->format('j M Y') }}, version {{ $pack->version }}.</p>
    <div class="ix-actions">
        @if (app(\App\Services\Earn\EarnFeatures::class)->available('starter_kits'))<a class="ix-btn ix-btn--primary" href="{{ route('earn.kit', $pack) }}">Set up my starter kit</a>@endif
        @if ($gigsOpen)<a class="ix-btn" href="{{ route('gigs.index') }}">Look for paid gigs while you start</a>@endif
    </div>

    @auth
        <section class="ix-gig__act" aria-labelledby="rate-h">
            <h2 class="ix-h2" id="rate-h">Was this pack useful?</h2>
            <form class="ix-form" method="post" action="{{ route('earn.pack.rate', $pack) }}">
                @csrf
                <fieldset class="ix-field"><legend class="ix-label">Out of 5</legend>
                    <div class="ix-gig__score">@foreach (range(1, 5) as $n)<label class="ix-check"><input type="radio" name="score" value="{{ $n }}" @checked($mine === $n) required> <span>{{ $n }}</span></label>@endforeach</div>
                </fieldset>
                <div class="ix-actions"><button class="ix-btn ix-btn--sm" type="submit">{{ $mine ? 'Change my rating' : 'Rate' }}</button></div>
            </form>
            <details class="ix-gig__report">
                <summary>Suggest an improvement</summary>
                <form class="ix-form" method="post" action="{{ route('earn.pack.suggest', $pack) }}">
                    @csrf
                    <div class="ix-field"><label class="ix-label" for="suggestion">What should change?</label><textarea class="ix-textarea" id="suggestion" name="suggestion" rows="4" maxlength="2000" required></textarea>
                        <p class="ix-hint">A reviewer reads every suggestion before a pack is updated.</p></div>
                    <div class="ix-actions"><button class="ix-btn ix-btn--sm" type="submit">Send suggestion</button></div>
                </form>
            </details>
        </section>
    @endauth
</x-app-layout>
