{{-- What a sale may be worth and when. $value (int|null), $month ("2027-02"|null), $months, $row (the field's class, optional), $ways (id => name, from
     App\Services\Journey\CustomerTries) and $way (the one that brought it). One this person may not see, or that ended long ago, is left as it is. --}}
<div class="{{ $row ?? 'ix-field' }}">
    <label class="ix-label" for="value">Expected value in rand <span class="ix-hint">optional</span></label>
    <input class="ix-input" type="number" id="value" name="value" min="0" max="999999999" step="1" inputmode="numeric" value="{{ old('value', $value) }}">
</div>
<div class="{{ $row ?? 'ix-field' }}">
    <label class="ix-label" for="month">Expected month <span class="ix-hint">optional</span></label>
    <select class="ix-select" id="month" name="month">
        <option value="">Not known</option>
        @foreach ($months as $key => $label)<option value="{{ $key }}" @selected(old('month', $month) === $key)>{{ $label }}</option>@endforeach
    </select>
</div>
@if ($ways->isNotEmpty() && ($way === null || $ways->has($way)))
    <div class="{{ $row ?? 'ix-field' }}">
        <label class="ix-label" for="way">What brought them to you <span class="ix-hint">optional</span></label>
        <select class="ix-select" id="way" name="way">
            <option value="">Not one of these</option>
            @foreach ($ways as $key => $label)<option value="{{ $key }}" @selected((int) old('way', $way) === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
@endif
