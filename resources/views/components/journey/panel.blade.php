@props(['journey'])
@php
    $labels = [
        'done' => 'Done', 'current' => 'Now', 'upcoming' => 'Next', 'skipped' => 'Not needed for your stage', 'untracked' => 'Not tracked yet', 'set_aside' => 'Set aside by you',
    ];
@endphp
<section class="ix-panel ix-journey" aria-labelledby="journey-h" data-journey data-ix-reveal>
    <div class="ix-panel__body">
        <h2 class="ix-h2" id="journey-h">Your business journey</h2>
        @if ($journey['next'])
            <div class="ix-journey__next" data-journey-next="{{ $journey['next']['stage'] }}">
                <p class="ix-journey__kicker">Your next step</p>
                <h3 class="ix-h3">{{ $journey['next']['title'] }}</h3>
                <p>{{ $journey['next']['why'] }}</p>
                <p>
                    <a class="ix-btn ix-btn--primary" href="{{ $journey['next']['url'] }}">{{ $journey['next']['action'] }}</a>
                    @if (in_array($journey['next']['stage'], \App\Services\Journey\Journey::SKIPPABLE, true))
                        <form method="POST" action="{{ route('journey.skip', $journey['next']['stage']) }}" class="ix-inline" data-skip>
                            @csrf
                            <button type="submit" class="ix-btn ix-btn--ghost">Not now</button>
                        </form>
                    @endif
                </p>
            </div>
        @else
            <p data-journey-all-done>Every step InfoDot can measure is done. Revenue and growth show here once a connected platform reports real figures. Until then, <a href="{{ route('journey.growth') }}">see how the business is doing</a> or <a href="{{ route('journey.customers') }}">read the guide to finding customers</a>.</p>
        @endif

        <p><a href="{{ route('journey.knowledge') }}">Business knowledge for your stage</a> · <a href="{{ route('journey.customers') }}">Find customers</a> · <a href="{{ route('journey.growth') }}">How the business is doing</a></p>

        <x-progress.bar label="Journey" :value="$journey['done']" :max="max(1, $journey['counted'])" :value-text="$journey['done'].' of '.$journey['counted'].' steps done'" size="sm" />

        <ol class="ix-journey__stages" aria-label="Journey stages">
            @foreach ($journey['stages'] as $stage)
                <li class="is-{{ $stage['state'] }}" data-stage="{{ $stage['key'] }}" @if ($stage['state'] === 'current') aria-current="step" @endif>
                    <span class="ix-journey__name">{{ $stage['label'] }}</span>
                    <span class="ix-journey__state">{{ $labels[$stage['state']] }}</span>
                    @if ($stage['state'] === 'done')
                        <span class="ix-journey__milestone">{{ $stage['milestone'] }}</span>
                        @if ($stage['url'])<a href="{{ $stage['url'] }}">Revisit</a>@endif
                    @endif
                    @if ($stage['state'] === 'set_aside')
                        <form method="POST" action="{{ route('journey.restore', $stage['key']) }}" data-restore>
                            @csrf
                            <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Bring back</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
</section>
