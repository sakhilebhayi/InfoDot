{{-- Customer acquisition C4: where a way of finding customers stopped, what to look at, what to change and what else suits the business.
     $stopped is App\Services\Journey\CustomerStops::card(). --}}
@php
    $stop = $stopped['stop'];
@endphp
<section class="ix-panel fc-try fc-stop" id="where-it-stopped" aria-labelledby="where-it-stopped-h">
    <div class="ix-panel__head"><h2 id="where-it-stopped-h">{{ $stop['title'] ?? 'What held it back?' }}</h2></div>
    <div class="ix-panel__body">
        @if ($stop)
            <p>@if ($stopped['fact']){{ $stopped['fact'] }} @endif{{ $stop['about'] }}</p>
            <h3>Look at this first</h3>
            <ul class="fc-stop__look">
                @foreach ($stop['look'] as $line)<li>{{ $line }}</li>@endforeach
            </ul>
            @if ($stopped['read'] !== [])
                <p>This can help: @foreach ($stopped['read'] as $link)<a href="{{ $link['url'] }}">{{ $link['title'] }}</a>{{ $loop->last ? '.' : ($loop->remaining === 1 ? ' or ' : ', ') }}@endforeach</p>
            @endif

            <h3>{{ $run->isOpen() ? 'Change one thing' : 'Try it again with one change' }}</h3>
            <p>{{ $stop['change'] }}</p>
            @if ($stopped['again'])
                <p><a class="ix-btn ix-btn--primary ix-btn--sm" href="{{ $stopped['again'] }}">Plan it again</a></p>
            @endif

            @if ($stopped['ways'] !== [])
                <h3>Or try another way</h3>
                <ul class="fc-stop__ways">
                    @foreach ($stopped['ways'] as $way)
                        <li><a href="{{ $way['url'] }}">{{ $way['title'] }}</a><span>{{ $way['reason'] }}</span></li>
                    @endforeach
                </ul>
            @endif
            <p><a href="{{ route('find-customers') }}">See all the ways that suit you</a></p>
        @else
            <p>Choose what comes closest. You then see what to look at and what to try next.</p>
        @endif

        @if ($stopped['mayChoose'])
            <details class="fc-try__form" @if (! $stop || $errors->has('stopped_at')) open @endif>
                <summary @class(['ix-sr' => ! $stop, 'ix-btn', 'ix-btn--sm'])>{{ $stop ? 'It was something else' : 'Choose' }}</summary>
                <form method="POST" action="{{ route('business.processes.run.try-stopped', [$team, $run]) }}">
                    @csrf
                    <div class="ix-field">
                        <label class="ix-label" for="try-stopped">What held it back?</label>
                        <select class="ix-select" id="try-stopped" name="stopped_at">
                            <option value="">{{ $stopped['chosen'] ? 'Go by the figures' : 'Choose one' }}</option>
                            @foreach (\App\Services\Journey\CustomerStops::all() as $key => $s)<option value="{{ $key }}" @selected(old('stopped_at', $stopped['key']) === $key)>{{ $s['label'] }}</option>@endforeach
                        </select>
                        @error('stopped_at')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--sm">Save</button><span class="ix-hint">Seen only in your business.</span></div>
                </form>
            </details>
        @endif
    </div>
</section>
