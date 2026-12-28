@use('App\Services\Journey\BusinessGoals')
@use('App\Services\Journey\JourneyDesk')
@use('App\Support\Processes\ProcessShape')
{{-- Growing the business: the level, and what is not in place yet, each one opening the process that puts it there. --}}
@php
    $level = $desk['levels'][$desk['current']];
    $gaps = JourneyDesk::queue($desk)->take(3);
    $aims = $desk['goals'];
@endphp
<section class="ix-hs-p" aria-labelledby="hs-grow-h" data-journey-desk>
    <h2 id="hs-grow-h">Growing the business</h2>
    @if ($unasked)
        <p>InfoDot does not know yet what {{ $team->name }} has in place. A short check finds the level it is at, from the foundations to growing.</p>
        <ul class="ix-hs-steps"><li><a href="{{ route('business.journey.setup', $team) }}">Say what is in place</a></li></ul>
    @else
    <p>Level {{ $desk['current'] }} of {{ count(ProcessShape::JOURNEY_LEVELS) }}, {{ $level['name'] }}. {{ $level['done'] }} of {{ max(1, $level['counted']) }} processes in place.</p>
    <ol class="ix-hs-levels" aria-hidden="true">
        @foreach ($desk['levels'] as $n => $l)<li @class(['is-now' => $n === $desk['current'], 'is-past' => $n < $desk['current']])></li>@endforeach
    </ol>
    @endif
    @if ($gaps->isNotEmpty() && ! $unasked)
        <h3>Not in place yet</h3>
        <ul class="ix-hs-steps">@foreach ($gaps as $g)<li>@if ($gap = JourneyDesk::gap($g))<span class="ix-hs-gap">{{ $gap }}.</span>@endif<a href="{{ route('business.processes.template', [$team, $g['template']]) }}">{{ $g['template']->title }}</a></li>@endforeach</ul>
    @endif
    @if ($aims?->isNotEmpty())
        <h3>Working towards</h3>
        <ul class="ix-hs-steps" data-aims>@foreach ($aims->take(3) as $aim)<li><a href="{{ route('business.goals.show', [$team, $aim]) }}">{{ $aim->title }}</a><span>by {{ $aim->due_on->format('j F Y') }}</span></li>@endforeach</ul>
    @elseif ($aims !== null && app(BusinessGoals::class)->canSet(auth()->user(), $team))
        <h3>Working towards</h3>
        <ul class="ix-hs-steps" data-aims><li><a href="{{ route('business.goals.create', $team) }}">Say what you want to reach</a><span>What helps you get there then comes first.</span></li></ul>
    @endif
    @if ($processes !== [])
        <h3>Under way</h3>
        <ul class="ix-hs-steps">@foreach (array_slice($processes, 0, 3) as $run)<li><a href="{{ $run['url'] }}">{{ $run['name'] }}</a><span>{{ $run['done'] }} of {{ $run['total'] }} steps done</span></li>@endforeach</ul>
    @endif
    <a class="ix-hs-more" href="{{ route('business.journey.progress', $team) }}">The whole journey</a>
</section>
