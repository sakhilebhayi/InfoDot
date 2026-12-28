{{-- Customer acquisition C3: the plan for a way of finding customers. $try (CustomerTry|null). Every field may stay empty.
     $again (bool, optional): it follows on an earlier try, so it also asks what changes (C4). --}}
@if (($again ?? false) || $try?->changing !== null)
    <div class="ix-field fc-plan__who">
        <label class="ix-label" for="try-changing">What you will change this time <span class="ix-hint">one thing, so you can tell whether it helped</span></label>
        <input class="ix-input" id="try-changing" name="changing" type="text" maxlength="300" value="{{ old('changing', $try?->changing) }}">
        @error('changing')<p class="ix-error">{{ $message }}</p>@enderror
    </div>
@endif
<div class="ix-field fc-plan__who">
    <label class="ix-label" for="try-who">Who it is for <span class="ix-hint">a kind of customer, not a person’s name</span></label>
    <input class="ix-input" id="try-who" name="who" type="text" maxlength="160" value="{{ old('who', $try?->who) }}" placeholder="Guest houses in Mbombela">
    @error('who')<p class="ix-error">{{ $message }}</p>@enderror
</div>
<div class="ix-field">
    <label class="ix-label" for="try-target">How many you will reach</label>
    <input class="ix-input" id="try-target" name="target" type="number" inputmode="numeric" min="1" max="1000000" step="1" value="{{ old('target', $try?->target) }}">
    @error('target')<p class="ix-error">{{ $message }}</p>@enderror
</div>
<div class="ix-field">
    <label class="ix-label" for="try-until">By when</label>
    <input class="ix-input" id="try-until" name="until" type="date" value="{{ old('until', $try?->until?->format('Y-m-d')) }}">
    @error('until')<p class="ix-error">{{ $message }}</p>@enderror
</div>
<div class="ix-field">
    <label class="ix-label" for="try-budget">What you will spend, in rand</label>
    <input class="ix-input" id="try-budget" name="budget" type="number" inputmode="numeric" min="0" max="999999999" step="1" value="{{ old('budget', $try?->budget) }}">
    @error('budget')<p class="ix-error">{{ $message }}</p>@enderror
</div>
