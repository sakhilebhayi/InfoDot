{{-- One line of the list of work: what it is, why it is here, and what the person can do with it. --}}
@php
    $list = app(\App\Services\Journey\WorkList::class);
    $everyone = $list->forEveryone($line, $team, auth()->user());
    $id = 'work-'.\Illuminate\Support\Str::slug(str_replace(':', '-', $line['key']));
@endphp
<li data-work-line="{{ $line['key'] }}" data-next-kind="{{ $line['kind'] }}">
    <a href="{{ $line['url'] }}">{{ $line['title'] }}</a>
    <p class="ix-yd-work__p">{{ $line['why'] }}</p>
    @if (isset($line['stopped']) && ($inContinue ?? false))
        <p class="ix-yd-work__p">{{ $line['stopped'] }}</p>
    @endif
    @isset($line['back'])
        <p class="ix-yd-work__p ix-yd-work__p--back">{{ $line['back'] }}</p>
    @endisset
    <div class="ix-yd-work__acts">
        @isset($line['repeat'])
            <form method="POST" action="{{ route('business.processes.repeat.start', [$team, $line['repeat']]) }}">
                @csrf
                <button type="submit" class="ix-yd-work__b">Start it<span class="sr-only">: {{ $line['title'] }}</span></button>
            </form>
            <form method="POST" action="{{ route('business.processes.repeat.skip', [$team, $line['repeat']]) }}">
                @csrf
                <button type="submit" class="ix-yd-work__b">Skip this time<span class="sr-only">: {{ $line['title'] }}</span></button>
            </form>
        @endisset
        @if ($line['step'])
            <form method="POST" action="{{ route('business.processes.step.done', [$team, $line['step']->run, $line['step']]) }}">
                @csrf
                <button type="submit" class="ix-yd-work__b">Mark done<span class="sr-only">: {{ $line['title'] }}</span></button>
            </form>
            <a class="ix-yd-work__b" href="{{ route('seek', ['step' => $line['step']->id]) }}">I'm stuck<span class="sr-only"> on {{ $line['title'] }}</span></a>
        @endif
        @if ($list->mayBeInPlace($line, $team, auth()->user()))
            <form method="POST" action="{{ route('business.work.choose', $team) }}">
                @csrf
                <input type="hidden" name="item" value="{{ $line['key'] }}">
                <button type="submit" name="choice" value="in_place" class="ix-yd-work__b">We already do this<span class="sr-only">: {{ $line['title'] }}</span></button>
            </form>
        @endif
        @if ($line['pinned'] ?? false)
            <form method="POST" action="{{ route('business.work.back', [$team, $line['choice']->id]) }}">
                @csrf
                <button type="submit" class="ix-yd-work__b">No longer first<span class="sr-only">: {{ $line['title'] }}</span></button>
            </form>
        @else
            <form method="POST" action="{{ route('business.work.choose', $team) }}">
                @csrf
                <input type="hidden" name="item" value="{{ $line['key'] }}">
                <button type="submit" name="choice" value="first" class="ix-yd-work__b">Put first<span class="sr-only">: {{ $line['title'] }}</span></button>
            </form>
        @endif
        <details>
            <summary>Later<span class="sr-only">: {{ $line['title'] }}</span></summary>
            <form method="POST" action="{{ route('business.work.choose', $team) }}" class="ix-yd-work__form">
                @csrf
                <input type="hidden" name="item" value="{{ $line['key'] }}">
                <input type="hidden" name="choice" value="later">
                <label for="{{ $id }}-until">Show it again on
                    <input class="ix-input" id="{{ $id }}-until" type="date" name="until" required value="{{ today()->addWeek()->toDateString() }}" min="{{ today()->addDay()->toDateString() }}" max="{{ today()->addYear()->toDateString() }}">
                </label>
                <button type="submit" class="ix-yd-go ix-yd-go--line">Move it</button>
            </form>
        </details>
        @if ($list->mayRefuse($line))
            <details>
                <summary>{{ $everyone ? 'Not for us' : 'Not for me' }}<span class="sr-only">: {{ $line['title'] }}</span></summary>
                <form method="POST" action="{{ route('business.work.choose', $team) }}" class="ix-yd-work__form">
                    @csrf
                    <input type="hidden" name="item" value="{{ $line['key'] }}">
                    <input type="hidden" name="choice" value="not_for_us">
                    <label for="{{ $id }}-reason">{{ $everyone ? 'Why the business does not need it' : 'Why it is not for you' }}
                        <input class="ix-input" id="{{ $id }}-reason" type="text" name="reason" required maxlength="300">
                    </label>
                    <button type="submit" class="ix-yd-go ix-yd-go--line">Set it aside</button>
                </form>
            </details>
        @endif
    </div>
</li>
