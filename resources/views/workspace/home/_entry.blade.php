<li @class(['is-late' => $e['late']])>
    <a href="{{ $e['url'] }}">@if ($e['timed'])<b>{{ $e['at']->format('H:i') }}</b> @endif{{ $e['title'] }}</a>
    <span>{{ $e['why'] }}</span>
</li>
