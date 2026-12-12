{{-- One platform on the notice board: when it last reported, or since when it has been quiet. --}}
<li @class(['is-quiet' => $f['quiet']])>
    <span>{{ $f['name'] }} {{ $f['quiet'] ? 'has been quiet' : 'reported' }}</span>
    <time datetime="{{ $f['reported_at']->toIso8601String() }}">{{ $f['quiet'] ? 'since '.$f['reported_at']->format('j M') : ($f['reported_at']->isToday() ? $f['reported_at']->format('H:i') : $f['reported_at']->format('j M')) }}</time>
</li>
