@use('Illuminate\Support\Str')
{{-- Who has what: steps given to each person, their appointments today and leave. For whoever manages the business only. --}}
<section class="ix-hs-p ix-hs-wide" aria-labelledby="hs-crew-h" data-home-people>
    <div class="ix-hs-h"><h2 id="hs-crew-h">{{ $home['works'] === 'projects' ? 'Who has what' : 'Who is doing what' }}</h2><p>Steps and appointments on InfoDot. A task given to someone in Dot.Tasks or Dot.Projects shows only to them.</p></div>
    @if ($crew['nobody_total'] > 0)
        <div class="ix-hs-nobody">
            <h3>Nobody has {{ $crew['nobody_total'] === 1 ? 'this yet' : 'these yet' }}</h3>
            <ul class="ix-hs-steps">
                @foreach ($crew['nobody'] as $s)
                    <li @class(['is-late' => $s['late']])><a href="{{ $s['url'] }}">{{ $s['title'] }}</a><span>{{ $s['why'] }}</span></li>
                @endforeach
            </ul>
            @if ($crew['nobody_total'] > count($crew['nobody']))<p class="ix-hs-none">And {{ $crew['nobody_total'] - count($crew['nobody']) }} more</p>@endif
        </div>
    @endif
    <ul class="ix-hs-crew">
        @foreach ($crew['people'] as $p)
            <li>
                <div>
                    <h3>{{ $p['user']->id === auth()->id() ? 'You' : $p['user']->name }}</h3>
                    <p @class(['is-late' => $p['late'] > 0])>
                        @if ($p['away'])On leave until {{ $p['away']->format('j M') }}@if ($p['open'] > 0), with {{ $p['open'] }} {{ Str::plural('step', $p['open']) }} open @endif
                        @elseif ($p['open'] + $p['today'] === 0)Nothing given yet
                        @else{{ collect([$p['late'] > 0 ? $p['late'].' late' : null, $p['open'] > 0 ? $p['open'].' '.Str::plural('step', $p['open']).' open' : null, $p['today'] > 0 ? $p['today'].' '.Str::plural('appointment', $p['today']).' today' : null])->filter()->implode(', ') }}
                        @endif
                    </p>
                </div>
                @if ($p['next'] !== [])
                    <ul class="ix-hs-steps">
                        @foreach ($p['next'] as $s)
                            <li @class(['is-late' => $s['late']])><a href="{{ $s['url'] }}">{{ $s['title'] }}</a><span>{{ $s['why'] }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ul>
    <p class="ix-hs-note">@if ($memberCount > count($crew['people'])){{ $memberCount - count($crew['people']) }} more people are not shown. @endif<a href="{{ route('teams.show', $team) }}">Invite and manage people</a></p>
</section>
