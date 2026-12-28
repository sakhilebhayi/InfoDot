@php
    $template = $item['template'] ?? null;
    $steps = $template->steps ?? [];
@endphp
<x-join.screen :title="$template ? 'Start here' : 'You are in'" number="5" :back="route('joining.now', $team)">
    @if ($waiting !== [])
        <p class="ix-join__note">InfoDot has work written for {{ implode(' and ', $waiting) }} that is still being checked. It joins your journey once it has been. What you see now suits any business.</p>
    @endif
    @if ($restricted)
        <p class="ix-join__note"><b>Check this first.</b> Some of the work in your trade may only be done by someone qualified or registered for it. Make sure you may do it before you take a job.</p>
    @endif

    @if ($template)
        <section class="ix-join__first" aria-labelledby="join-first-h">
            <h2 id="join-first-h">{{ $template->title }}</h2>
            <p>{{ ($item['fit']['reason'] ?? '') ?: \App\Services\Journey\JourneyFit::rules()['default'] }}@if ($item['fit']['source'] ?? null) <a href="{{ $item['fit']['source'] }}" rel="noopener noreferrer" target="_blank">Required by law: official source<span class="ix-sr"> (opens in a new tab)</span></a>@endif</p>
            @if ($steps !== [])
                <p class="ix-label">Step 1 of {{ count($steps) }}</p>
                <p class="ix-join__step"><b>{{ $steps[0]['title'] }}</b><span>{{ $steps[0]['instructions'] ?? '' }}</span></p>
            @endif
            <form method="POST" action="{{ route('business.journey.start', [$team, $template]) }}">
                @csrf
                <button type="submit" class="ix-btn ix-btn--primary ix-entry__go">Start this now</button>
            </form>
        </section>
    @else
        <p class="ix-entry__lede">There is nothing waiting at your level right now. Your journey shows every level, and you can start anything in it.</p>
        <p><a class="ix-btn ix-btn--primary ix-entry__go" href="{{ route('business.journey.progress', $team) }}">Open your journey</a></p>
    @endif

    @if ($helps)
        <section class="ix-join__help" aria-labelledby="join-help-h">
            <h2 class="ix-label" id="join-help-h">What you asked for help with</h2>
            <p><a href="{{ route('business.processes.template', [$team, $helps['template']]) }}">{{ $helps['template']->title }}</a><span class="ix-hint">{{ $helps['reason'] }}</span></p>
        </section>
    @endif
    @if ($earlier > 0)
        <p class="ix-hint">There {{ $earlier === 1 ? 'is 1 thing' : 'are '.$earlier.' things' }} from earlier levels to confirm when you have a minute. <a href="{{ route('business.journey.setup', $team) }}">See {{ $earlier === 1 ? 'it' : 'them' }}</a></p>
    @endif
    @if ($nameless)
        <p class="ix-hint">When you have a name, <a href="{{ route('business.edit', $team) }}">give it to your business here</a>.</p>
    @endif
    @if ($template)
        <x-guidance.note :template="$template" />
        <p class="ix-entry__links"><a href="{{ route('dashboard') }}">Not now, take me to my desk</a></p>
    @endif
</x-join.screen>
