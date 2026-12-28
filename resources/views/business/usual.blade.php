@use('App\Services\Week\UsualWeek')
@use('App\Services\Workspace\HomeStage')
@use('App\Support\Processes\Rhythm')
@use('Illuminate\Support\Str')
{{-- Guided onboarding G7: today's lists to tick off, then the lists that usually come round in this kind of business. --}}
@php $used = collect([...$daily, ...$weekly])->pluck('process')->filter(); @endphp
<x-app-layout :title="'The usual week: '.$team->name">
    <a class="ix-back" href="{{ route('dashboard') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>Home</a>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">The usual week</h1>
            <p class="ix-lede">
                @if ($kinds !== [])
                    What comes round every day and week in a business like {{ $team->name }}: {{ implode(', ', $kinds) }}.@if ($manages && $kindsOn) <a href="{{ route('business.journey.kind', $team) }}">Change the kind of business</a>@endif
                @elseif ($works !== null)
                    What comes round every day and week when a business works like this: {{ Str::lcfirst(HomeStage::WAYS[$works]['label']) }}.@if ($manages && $kindsOn) <a href="{{ route('business.journey.kind', $team) }}">Say what kind of business it is</a> for closer lists.@endif
                @else
                    What comes round every day and week at {{ $team->name }}.
                @endif
            </p>
        </div>
    </div>

    @include('business.processes._flash')

    @if ($today !== [])
        <section class="ix-uw-today" aria-labelledby="uw-today-h">
            <h2 class="ix-procsec" id="uw-today-h">To tick off now</h2>
            <div class="ix-uw-sheets">
                @foreach ($today as $t)
                    @php
                        $open = $t['run']->isOpen();
                        $mine = $open && in_array(true, $t['may'], true);
                        $total = $t['run']->steps->count();
                        $id = 'list-'.$t['process']->uuid;
                    @endphp
                    <form class="ix-uw-sheet" id="{{ $id }}" method="POST" action="{{ route('business.usual.tick', [$team, $t['run']]) }}" aria-labelledby="{{ $id }}-h" data-usual-list="{{ $t['process']->usual }}">
                        @csrf
                        <div class="ix-uw-sheet__h">
                            <h3 id="{{ $id }}-h">{{ $t['process']->name }}</h3>
                            <p>{{ $open ? $t['done'].' of '.$total.' done' : 'Finished' }}</p>
                        </div>
                        <ul>
                            @foreach ($t['run']->steps->sortBy('position') as $step)
                                <li>
                                    @if ($open && $step->isDone() && $t['may'][$step->position])<input type="hidden" name="was[]" value="{{ $step->position }}">@endif
                                    <label>
                                        <input type="checkbox" name="done[]" value="{{ $step->position }}" @checked($step->isDone()) @disabled(! $open || ! $t['may'][$step->position])>
                                        <span>{{ $step->title }}@if ($step->isDone() && $step->doer)<small>{{ $step->doer->is(auth()->user()) ? 'You' : $step->doer->name }}, {{ $step->done_at->copy()->setTimezone(config('app.display_timezone', 'Africa/Johannesburg'))->format('H:i') }}</small>@endif</span>
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                        @if ($mine)
                            <button type="submit" class="ix-btn ix-btn--primary">Save<span class="ix-sr"> {{ $t['process']->name }}</span></button>
                        @endif
                        @if ($open && $t['process']->repeats)
                            <p class="ix-hint">What is not ticked is left behind when the next list starts on {{ $t['process']->repeats_next_on->format('l j F') }}.</p>
                        @elseif (! $open && $t['process']->repeats)
                            <p class="ix-hint">The next one is on {{ $t['process']->repeats_next_on->format('l j F') }}.</p>
                        @endif
                    </form>
                @endforeach
            </div>
        </section>
    @endif

    @if ($used->isNotEmpty())
        <section class="ix-uw-part" aria-labelledby="uw-used-h">
            <h2 class="ix-procsec" id="uw-used-h">Lists {{ $team->name }} uses</h2>
            <ul class="ix-uw-long">
                @foreach ($used as $process)
                    <li data-usual-used="{{ $process->usual }}">
                        <a href="{{ route('business.processes.show', [$team, $process]) }}{{ $manages ? '#repeat' : '' }}">{{ $process->name }}</a>
                        <span>{{ $process->repeats ? 'Comes round '.Rhythm::LABELS[$process->repeats].', next on '.$process->repeats_next_on->format('l j F').'.' : 'No longer comes round.' }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($manages)<p class="ix-hint">Open a list to change its lines or days, or to stop it.</p>@endif
        </section>
    @endif

    @if ($manages && $kinds === [] && $works === null)
        <section class="ix-uw-ask" aria-labelledby="uw-ask-h">
            <h2 class="ix-procsec" id="uw-ask-h">How does {{ $team->name }} work?</h2>
            <p class="ix-hint">Choose the closest one to see the lists that fit it.</p>
            <form method="POST" action="{{ route('business.usual.works', $team) }}">
                @csrf
                @foreach (HomeStage::WAYS as $key => $way)
                    <button type="submit" name="works" value="{{ $key }}"><b>{{ $way['label'] }}</b><span>{{ $way['eg'] }}</span></button>
                @endforeach
            </form>
        </section>
    @endif

    @if ($manages)
        @foreach (['daily' => 'Lists for every day', 'weekly' => 'Lists for every week'] as $rhythm => $heading)
            @php $rows = array_filter($$rhythm, fn (array $r): bool => $r['process'] === null); @endphp
            @continue($rows === [])
            <section class="ix-uw-part" aria-labelledby="uw-{{ $rhythm }}-h">
                <h2 class="ix-procsec" id="uw-{{ $rhythm }}-h">{{ $heading }}</h2>
                <ul class="ix-uw-rows">
                    @foreach ($rows as $key => $row)
                        <li data-usual-offer="{{ $key }}">
                            <div>
                                <h3>{{ $row['list']['name'] }}</h3>
                                <p>{{ $row['list']['when'] }} {{ $row['list']['why'] }}</p>
                                <form method="POST" action="{{ route('business.usual.take', $team) }}">
                                    @csrf
                                    <input type="hidden" name="list" value="{{ $key }}">
                                    <label for="uw-{{ $key }}">{{ $rhythm === 'daily' ? 'Days' : 'Day' }}<span class="ix-sr"> for {{ $row['list']['name'] }}</span></label>
                                    <select class="ix-select" id="uw-{{ $key }}" name="days">
                                        @foreach ($rhythm === 'daily' ? UsualWeek::DAILY : UsualWeek::WEEKDAYS as $value => $label)<option value="{{ $value }}" @selected(old('list') === $key && old('days') === (string) $value)>{{ $label }}</option>@endforeach
                                    </select>
                                    <button type="submit" class="ix-btn">Use this list<span class="ix-sr">: {{ $row['list']['name'] }}</span></button>
                                </form>
                            </div>
                            <ul>@foreach ($row['list']['lines'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif

    @if ($library !== [])
        <section class="ix-uw-part" aria-labelledby="uw-library-h">
            <h2 class="ix-procsec" id="uw-library-h">Longer work that comes round</h2>
            <p class="ix-hint">These are full processes, with each step explained.</p>
            <ul class="ix-uw-long">
                @foreach ($library as $item)
                    <li>
                        <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                        <span>{{ $item['process']?->repeats ? 'Comes round '.Rhythm::LABELS[$item['process']->repeats].', next on '.$item['process']->repeats_next_on->format('j F').'.' : ($item['process'] !== null ? 'You have this. Usually it comes round '.Rhythm::LABELS[$item['rhythm']].'.' : 'Usually '.Rhythm::LABELS[$item['rhythm']].'. '.$item['note']) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (! $manages && $used->isEmpty())
        <p>{{ $team->name }} does not use any lists yet. The owner or an administrator can choose them on this page.</p>
    @elseif ($manages)
        <p class="ix-hint ix-vgap">These lists are common practice, written by InfoDot. They are not legal advice. A list you use becomes your own, and you can change every line of it.</p>
    @endif
</x-app-layout>
