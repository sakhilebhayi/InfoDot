{{-- Success indicators and recommended Dot platforms, in the draft editor and the template review editor. --}}
@php
    $shape = \App\Support\Processes\ProcessShape::class;
    // The indicators written so far, then empty rows to make three (at least one, never past the limit), so the form works without a script.
    $indicators = array_values(array_filter($indicators, fn ($r) => is_array($r)));
    $indicators = array_merge($indicators, array_fill(0, max(0, min($shape::MAX_INDICATORS - count($indicators), max(1, 3 - count($indicators)))), []));
@endphp
        <div class="ix-field">
            <p class="ix-label" id="ind-label">What to measure</p>
            <p class="ix-hint" id="ind-hint">Up to {{ $shape::MAX_INDICATORS }}. Give each one a name, what it is counted in, and how it is measured. Leave a row empty to skip it.</p>
            <div class="ix-procindedit" role="group" aria-labelledby="ind-label" aria-describedby="ind-hint">
                @foreach ($indicators as $n => $row)
                    <div class="ix-procindedit__row">
                        <div class="ix-field">
                            <label class="ix-label" for="ind-{{ $n }}-name">Measure</label>
                            <input class="ix-input" id="ind-{{ $n }}-name" name="indicators[{{ $n }}][name]" type="text" maxlength="120" value="{{ $row['name'] ?? '' }}" placeholder="Invoices paid late">
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="ind-{{ $n }}-unit">Counted in</label>
                            <input class="ix-input" id="ind-{{ $n }}-unit" name="indicators[{{ $n }}][unit]" type="text" maxlength="40" value="{{ $row['unit'] ?? '' }}" placeholder="%">
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="ind-{{ $n }}-how">How it is measured</label>
                            <input class="ix-input" id="ind-{{ $n }}-how" name="indicators[{{ $n }}][how]" type="text" maxlength="300" value="{{ $row['how'] ?? '' }}" placeholder="From the age analysis at month-end">
                        </div>
                    </div>
                @endforeach
            </div>
            @error('indicators')<p class="ix-error">{{ $message }}</p>@enderror
        </div>

        <div class="ix-field">
            <p class="ix-label" id="plat-label">Dot platforms that help</p>
            <div class="ix-procplatpick" role="group" aria-labelledby="plat-label">
                @foreach ($shape::platformChoices() as $key => $name)
                    <label class="ix-check">
                        <input type="checkbox" name="platforms[]" value="{{ $key }}" @checked(in_array($key, $chosenPlatforms, true))>
                        <span class="ix-check__text">{{ $name }}</span>
                    </label>
                @endforeach
            </div>
            @error('platforms.*')<p class="ix-error">{{ $message }}</p>@enderror
        </div>
