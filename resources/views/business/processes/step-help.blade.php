{{-- Guided onboarding G8: help with one step, opened from the work a Dot platform holds for it. --}}
<x-app-layout :title="'Help with: '.$step->title">
    <a class="ix-back" href="{{ route('business.processes.run', [$team, $run]) }}#step-{{ $step->position }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>{{ $run->label ?? $process->name }}</a>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $step->title }}</h1>
            <p class="ix-hint">Step {{ $step->position }} of {{ $run->steps()->count() }} in {{ $process->name }}, at {{ $team->name }}.</p>
        </div>
    </div>

    <section class="ix-panel ix-vgap" aria-labelledby="sh-what">
        <div class="ix-panel__head"><h2 id="sh-what">What to do</h2></div>
        <div class="ix-panel__body ix-stephelp__body">
            <p class="ix-procpre">{{ $step->instructions ?: 'No instructions were written for this step.' }}</p>
            @if ($step->needs)<p><b>Have ready:</b> {{ $step->needs }}</p>@endif
            @if ($step->needs_approval)<p>The owner or an administrator approves this step before it counts as done.</p>@endif
        </div>
    </section>

    @if ($offers->has(\App\Services\Results\HelpNow::ANSWER) || $offers->has(\App\Services\Results\HelpNow::GUIDE))
        <section class="ix-panel ix-vgap" aria-labelledby="sh-read">
            <div class="ix-panel__head"><h2 id="sh-read">Read about it</h2></div>
            <div class="ix-panel__body ix-stephelp__body">
                <ul class="ix-stephelp">
                    @foreach ($offers->except(\App\Services\Results\HelpNow::ASK)->flatten(1) as $offer)
                        <li><a class="ix-link" href="{{ $offer['url'] }}">{{ $offer['title'] }}</a> <span class="ix-hint">{{ \App\Services\Results\HelpNow::KINDS[$offer['kind']] }}</span></li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    <section class="ix-panel ix-vgap" aria-labelledby="sh-ask">
        <div class="ix-panel__head"><h2 id="sh-ask">Still stuck?</h2></div>
        <div class="ix-panel__body ix-stephelp__body">
            @if ($colleague)<p>{{ $colleague }} started this work, so ask them first.</p>@endif
            @foreach ($offers->get(\App\Services\Results\HelpNow::ASK, []) as $offer)
                <p>{{ $colleague ? 'You can also ask' : 'Ask' }} other businesses. The question is started for you, without the name of your business, and you change it before it is posted.</p>
                <a class="ix-btn ix-btn--ghost" href="{{ $offer['url'] }}"><span class="material-symbols-rounded" aria-hidden="true">forum</span>{{ $offer['title'] }}</a>
            @endforeach
        </div>
    </section>
</x-app-layout>
