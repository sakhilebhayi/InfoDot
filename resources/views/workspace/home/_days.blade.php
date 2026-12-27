@use('App\Services\Workspace\HomePanels')
@use('App\Services\Workspace\HomeStage')
{{-- The time ahead, in the shape the business works: today by the hour, the week by day, or the weeks ahead. --}}
@php
    $works = $home['works'];
    $today = collect($days)->firstWhere('today', true);
    $mine = $people && ! $manages;
    $word = $mine ? 'Your' : 'The';
@endphp
@if ($works === 'projects')
    <section class="ix-hs-p ix-hs-wide" id="days" aria-labelledby="hs-days-h" data-home-weeks>
        <div class="ix-hs-h"><h2 id="hs-days-h">{{ $word }} next four weeks</h2><p>What has a date on InfoDot: steps, appointments and customers to follow up.</p></div>
        <ol class="ix-hs-weeks">
            @foreach ($weeks as $i => $w)
                <li @class(['is-today' => $i === 0])>
                    <h3>{{ $i === 0 ? 'This week' : $w['from']->format('j M').' to '.$w['to']->format('j M') }}</h3>
                    @if ($w['entries']->isEmpty())
                        <p class="ix-hs-none">Nothing with a date</p>
                    @else
                        <ul>@foreach ($w['entries']->take(HomePanels::SHOWN) as $e)<li @class(['is-late' => $e['late']])><a href="{{ $e['url'] }}">{{ $e['title'] }}</a><span>{{ $e['at']->format('D j M') }}{{ $e['timed'] ? ', '.$e['at']->format('H:i') : '. '.$e['why'] }}</span></li>@endforeach</ul>
                        @if ($w['entries']->count() > HomePanels::SHOWN)<p class="ix-hs-none">And {{ $w['entries']->count() - HomePanels::SHOWN }} more</p>@endif
                    @endif
                </li>
            @endforeach
        </ol>
        @include('workspace.home._works')
    </section>
@else
    <section class="ix-hs-p ix-hs-wide" id="days" aria-labelledby="hs-days-h" data-home-week>
        <div class="ix-hs-h"><h2 id="hs-days-h">{{ $works === 'appointments' ? 'Today, '.$now->format('l j F') : $word.' week' }}</h2><p>What has a date on InfoDot: appointments, steps and customers to follow up.</p></div>
        @if ($works === 'appointments')
            @if ($today['entries']->isEmpty())
                <p class="ix-hs-none">Nothing is booked or due today.</p>
            @else
                <ol class="ix-hs-hours">
                    @foreach ($today['entries'] as $e)
                        <li @class(['is-late' => $e['late']])><b>{{ $e['timed'] ? $e['at']->format('H:i') : 'Any time' }}</b><div><a href="{{ $e['url'] }}">{{ $e['title'] }}</a><span>{{ $e['why'] }}</span></div></li>
                    @endforeach
                </ol>
            @endif
        @endif
        <ol class="ix-hs-days" aria-label="This week, day by day">
            @foreach ($days as $d)
                <li @class(['is-today' => $d['today'], 'is-past' => $d['past'], 'is-empty' => $d['entries']->isEmpty()])>
                    <h3>{{ $d['today'] ? 'Today, ' : '' }}{{ $d['date']->format('D j') }}</h3>
                    @if ($d['entries']->isEmpty())
                        <p class="ix-hs-none">{{ $d['past'] ? 'Nothing left' : 'Open' }}</p>
                    @elseif ($works === 'appointments' && $d['today'])
                        <p class="ix-hs-none">{{ $d['entries']->count() }} above</p>
                    @else
                        <ul>@foreach ($d['entries']->take(HomePanels::SHOWN) as $e) @include('workspace.home._entry', ['e' => $e]) @endforeach</ul>
                        @if ($d['entries']->count() > HomePanels::SHOWN)<p class="ix-hs-none">And {{ $d['entries']->count() - HomePanels::SHOWN }} more</p>@endif
                    @endif
                </li>
            @endforeach
        </ol>
        @if ($dailyList)
            <p class="ix-hs-note">A shop runs on the same list every morning and evening. <a href="{{ $dailyList }}">Write your opening and closing list</a></p>
        @endif
        @include('workspace.home._works')
    </section>
@endif
