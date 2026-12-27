{{-- The one thing to do, why, and what comes after it. $lead is a line of the work list; $step a step on the way to the first paid job. --}}
@php
    $title = $step['title'] ?? $lead['title'] ?? null;
    // Until the business says what it has, the start of the journey waits under "something else".
    $after = ($unasked ? $rest->where('kind', '!=', 'journey') : $rest)->take(2)->values();
    $more = $rest->whereNotIn('key', $after->pluck('key'))->values();
    $heading = $continue ? 'Continue where you stopped' : ($view === \App\Services\Workspace\HomeStage::SKILL ? 'Do this today' : ($people ? ($manages ? 'Needs you' : 'Your work') : 'What to do next'));
@endphp
<section class="ix-hs-lead ix-yd-work" id="work" aria-labelledby="hs-lead-h" data-work>
    <div class="ix-hs-lead__one" @if ($lead) data-work-line="{{ $lead['key'] }}" @endif>
        <h2 id="hs-lead-h">{{ $heading }}</h2>
        @if ($errors->hasAny(['until', 'reason', 'choice', 'item', 'view', 'works']))
            <p class="ix-yd-work__p ix-yd-work__p--back" role="alert">{{ $errors->first() }}</p>
        @endif
        @if ($ask)
            <p class="ix-hs-lead__t">Say what the business already does</p>
            <p class="ix-hs-lead__why">Tick what {{ $team->name }} already has in place, so this page starts where the business really is and not at the beginning.</p>
            <a class="ix-hs-lead__go" href="{{ route('business.journey.setup', $team) }}">Start the check</a>
        @elseif ($title === null)
            <p class="ix-hs-lead__t">Nothing needs you right now</p>
            <p class="ix-hs-lead__why">Everything on your list is done or set aside.</p>
        @else
            <p class="ix-hs-lead__t">{{ $title }}</p>
            <p class="ix-hs-lead__why">{{ $step ? $step['about'].'. This is the next step to your first paid job.' : $lead['why'] }}</p>
            @isset($lead['back'])
                <p class="ix-yd-work__p ix-yd-work__p--back">{{ $lead['back'] }}</p>
            @endisset
            @if (isset($lead['stopped']) && $continue)
                <p class="ix-yd-work__p">{{ $lead['stopped'] }}</p>
            @endif
            <a class="ix-hs-lead__go" href="{{ $step['url'] ?? $lead['url'] }}">{{ match (true) {
                $step !== null, isset($lead['template']) => 'See the steps',
                $lead['kind'] === 'approval' => 'Look at it',
                $lead['kind'] === 'profile' => 'Finish it',
                $lead['kind'] === 'blocked' => 'See what is blocking it',
                default => 'Open it',
            } }}</a>
            @if ($lead)
                @include('workspace._work-acts', ['line' => $lead])
            @endif
        @endif
    </div>
    @if ($rest->isNotEmpty() || $work['aside']->isNotEmpty())
        <div class="ix-hs-lead__then">
            @if ($after->isNotEmpty())
                <h3>{{ $view === \App\Services\Workspace\HomeStage::SKILL ? 'Also useful' : 'Then' }}</h3>
                <ol>@foreach ($after as $line) @include('workspace._work-line', ['line' => $line]) @endforeach</ol>
            @endif
            @if ($more->isNotEmpty())
                <details class="ix-yd-work__more">
                    <summary>Show me something else ({{ $more->count() }})</summary>
                    <ol>@foreach ($more as $line) @include('workspace._work-line', ['line' => $line]) @endforeach</ol>
                </details>
            @endif
            @if ($work['aside']->isNotEmpty())
                @include('workspace._work-aside')
            @endif
        </div>
    @endif
</section>
