{{-- Notice board: when each platform last reported, and what changed in the company lately. --}}
<section class="ix-yd-box" aria-labelledby="ws-act-h" data-workspace-activity>
    <div class="ix-yd-box__head"><h2 id="ws-act-h">Notice board</h2></div>
    @if ($freshness !== [])
        @php([$quietFeeds, $liveFeeds] = collect($freshness)->partition(fn ($f) => $f['quiet']))
        @php($latest = $liveFeeds->max('reported_at'))
        <ul class="ix-yd-log">
            @foreach ($quietFeeds as $f)
                @include('office._feed-line', ['f' => $f])
            @endforeach
            @if ($liveFeeds->count() > 4)
                <li class="ix-yd-log__fold">
                    <details class="ix-yd-more">
                        <summary>{{ $liveFeeds->count() }} platforms reported, the last at {{ $latest->isToday() ? $latest->format('H:i') : $latest->format('j M H:i') }}</summary>
                        <ul class="ix-yd-log">
                            @foreach ($liveFeeds as $f)
                                @include('office._feed-line', ['f' => $f])
                            @endforeach
                        </ul>
                    </details>
                </li>
            @else
                @foreach ($liveFeeds as $f)
                    @include('office._feed-line', ['f' => $f])
                @endforeach
            @endif
        </ul>
    @endif
    @if ($activity === [])
        <p class="ix-yd-box__note">Nothing has happened in the last {{ \App\Services\Workspace\CompanyActivity::DAYS }} days that you can see.</p>
    @else
        @include('business._activity-list', ['entries' => array_slice($activity, 0, 3)])
    @endif
    <a class="ix-yd-box__more" href="{{ route('business.activity', $team) }}">All business activity</a>
</section>
