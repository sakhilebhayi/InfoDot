{{-- Guided onboarding G4: how often this process comes round. The library's suggestion is filled in, and nothing holds until it is saved. --}}
@php
    $usual = \App\Services\Week\Repeats::suggestion($process);
    $chosen = old('repeats', $process->repeats ?? $usual['rhythm'] ?? '');
@endphp
<section aria-labelledby="repeat" class="ix-vgap">
    <h2 class="ix-procsec" id="repeat">When it comes round</h2>
    @if ($process->repeats)
        <p class="ix-hint">{{ \Illuminate\Support\Str::ucfirst(\App\Support\Processes\Rhythm::LABELS[$process->repeats]) }}, next on {{ $process->repeats_next_on->format('j F Y') }}. {{ $process->usual !== null && $process->repeats_start ? 'A new list starts by itself on its day, in place of the last one.' : ($process->repeats_start ? 'It starts by itself once the last one is finished.' : 'It is offered on the business desk when it is due.') }}</p>
    @elseif ($usual)
        <p class="ix-hint">This usually comes round {{ \App\Support\Processes\Rhythm::LABELS[$usual['rhythm']] }}. Choose the next date to confirm it. {{ $usual['note'] }}</p>
    @else
        <p class="ix-hint">Leave this as it is for work that starts when something happens.</p>
    @endif
    <form method="POST" action="{{ route('business.processes.repeat', [$team, $process]) }}" class="ix-form ix-procside__form ix-u-mt-12">
        @csrf
        <div class="ix-field">
            <label class="ix-label" for="r-often">How often</label>
            <select class="ix-select" id="r-often" name="repeats">
                <option value="">Only when something happens</option>
                @foreach (\App\Support\Processes\Rhythm::LABELS as $key => $label)<option value="{{ $key }}" @selected($chosen === $key)>{{ \Illuminate\Support\Str::ucfirst($label) }}</option>@endforeach
            </select>
            @error('repeats')<p class="ix-error">{{ $message }}</p>@enderror
        </div>
        <div class="ix-field">
            <label class="ix-label" for="r-next">Next date</label>
            <input class="ix-input" id="r-next" name="next_on" type="date" value="{{ old('next_on', $process->repeats_next_on?->toDateString() >= \App\Support\Processes\Rhythm::today()->toDateString() ? $process->repeats_next_on?->toDateString() : '') }}" min="{{ \App\Support\Processes\Rhythm::today()->toDateString() }}" @error('next_on') aria-invalid="true" aria-describedby="r-next-e" @enderror>
            @error('next_on')<p class="ix-error" id="r-next-e">{{ $message }}</p>@enderror
        </div>
        <label class="ix-check">
            <input type="checkbox" name="starts" value="1" @checked(old('starts', $process->repeats_start))>
            <span class="ix-check__text">{{ $process->usual !== null ? 'Start it by itself. Whoever is on duty ticks it off, and nobody is sent a message.' : 'Start it by itself. Each step goes to the person who had it last time, and they are told.' }}</span>
        </label>
        <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--sm">Save</button></div>
    </form>
</section>
