{{-- Guided onboarding G4: the first visit of a new week, until the person closes it. $review is WeeklyReview::for(). --}}
<section class="ix-yd-cont ix-yd-rev" aria-labelledby="yd-rev-h" data-week-review>
    <h2 id="yd-rev-h">Last week, {{ $review['from']->format($review['from']->month === $review['to']->month ? 'j' : 'j F') }} to {{ $review['to']->format('j F') }}</h2>
    <div class="ix-yd-rev__cols">
        <div>
            <h3>Finished</h3>
            @if ($review['finished'] === [] && $review['steps'] === 0 && $review['elsewhere'] === [])
                <p>Nothing was marked as finished.</p>
            @else
                <ul>
                    @foreach ($review['finished'] as $r)<li><a href="{{ $r['url'] }}">{{ $r['title'] }}</a></li>@endforeach
                    @if ($review['finished_total'] > count($review['finished']))<li>and {{ $review['finished_total'] - count($review['finished']) }} more</li>@endif
                    @if ($review['steps'] > 0)<li>You finished {{ $review['steps'] }} {{ \Illuminate\Support\Str::plural('step', $review['steps']) }}.</li>@endif
                    @if ($review['elsewhere'] !== [])<li>The business finished {{ \Illuminate\Support\Arr::join($review['elsewhere'], ', ', ' and ') }}.</li>@endif
                </ul>
            @endif
        </div>
        <div>
            <h3>Still open</h3>
            @if ($review['open'] === [])
                <p>Nothing is left over.</p>
            @else
                <ul>
                    @foreach ($review['open'] as $r)<li><a href="{{ $r['url'] }}">{{ $r['title'] }}</a> <span>{{ $r['note'] }}</span></li>@endforeach
                    @if ($review['open_total'] > count($review['open']))<li><a href="{{ route('business.processes', $team) }}">{{ $review['open_total'] - count($review['open']) }} more</a></li>@endif
                </ul>
            @endif
        </div>
        <div>
            <h3>Coming up this week</h3>
            @if ($review['coming'] === [])
                <p>Nothing has a date this week.</p>
            @else
                <ul>@foreach ($review['coming'] as $r)<li><a href="{{ $r['url'] }}">{{ $r['title'] }}</a> <span>{{ $r['note'] }}</span></li>@endforeach</ul>
            @endif
        </div>
    </div>
    @if ($review['suggested'] !== [])
        <p class="ix-yd-rev__more">Worth starting when you have time: @foreach ($review['suggested'] as $r)<a href="{{ $r['url'] }}">{{ $r['title'] }}</a>{{ $loop->last ? '.' : ' or ' }}@endforeach</p>
    @endif
    <form method="POST" action="{{ route('business.week.close', $team) }}">
        @csrf
        <button type="submit" class="ix-yd-go ix-yd-go--line">Close the review</button>
        <span>What is unfinished stays on your list.</span>
    </form>
</section>
