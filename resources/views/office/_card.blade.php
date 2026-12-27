{{-- Digital office: one platform's desk. Its own figures, the work open for this person (most pressing first), and how fresh it is. A desk
     with a figure that needs attention carries the danger rule; every other desk stays quiet. --}}
@php($alarm = collect($card['figures'])->contains('tone', 'attention') || collect($card['items'])->contains(fn ($i) => in_array($i['priority'], ['critical', 'high'], true)))
<article @class(['ix-desk', 'is-alarm' => $alarm, 'is-quiet' => $card['quiet']]) aria-labelledby="desk-{{ $card['platform'] }}" data-office-card="{{ $card['platform'] }}">
    <header class="ix-desk__head">
        @include('office._logo', ['logo' => $card['logo'], 'class' => 'ix-desk__logo'])
        <div class="ix-desk__id">
            <h3 id="desk-{{ $card['platform'] }}"><a href="{{ $card['open'] }}">{{ $card['name'] }}</a></h3>
            <p>{{ $card['about'] }}</p>
        </div>
    </header>

    @if ($card['figures'] !== [])
        <dl class="ix-desk__figs">
            @foreach ($card['figures'] as $f)
                <div @class(['ix-desk__fig', 'is-'.$f['tone']])>
                    <dt>@if ($f['open'])<a href="{{ $f['open'] }}">{{ $f['label'] }}</a>@else{{ $f['label'] }}@endif</dt>
                    <dd><span class="ix-desk__num">{{ number_format($f['count']) }}</span>@if ($f['amount'])<span class="ix-desk__amt">{{ $f['amount'] }}</span>@endif @if (($f['last_week'] ?? null) !== null)<span class="ix-desk__amt" data-last-week>{{ $f['last_week'] === $f['count'] ? 'Same as last week' : 'Last week '.number_format($f['last_week']) }}</span>@endif</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @if ($card['items'] === [])
        <p class="ix-desk__none">{{ $card['empty'] }}</p>
    @else
        <ol class="ix-desk__items">
            @foreach ($card['items'] as $item)
                <li>
                    <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                    <span class="ix-desk__why">@if (in_array($item['priority'], ['critical', 'high'], true))<strong>{{ $item['label'] }}.</strong> @endif{{ $item['what'] }}@include('office._when', ['inline' => true])</span>
                </li>
            @endforeach
        </ol>
    @endif

    <footer class="ix-desk__foot">
        <a href="{{ $card['open'] }}">@if ($card['more'] > 0){{ $card['more'] }} more in {{ $card['name'] }}@else Open {{ $card['name'] }}@endif</a>
        @if ($card['unavailable'])
            <span class="ix-desk__stale"><strong>{{ $card['name'] }} cannot be opened right now.</strong> What shows here is from its last report.</span>
        @elseif ($card['quiet'])
            <span class="ix-desk__stale"><strong>Not reporting since {{ $card['reported_at']->format('j M, H:i') }}.</strong> What shows here may be out of date.</span>
        @else
            <span>Updated <time datetime="{{ $card['reported_at']->toIso8601String() }}">{{ $card['reported_at']->isToday() ? $card['reported_at']->format('H:i') : $card['reported_at']->format('j M, H:i') }}</time></span>
        @endif
    </footer>
</article>
