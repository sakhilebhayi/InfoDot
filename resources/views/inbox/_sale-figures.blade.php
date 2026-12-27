{{-- What a sale may be worth and when. $value (int|null), $month ("2027-02"|null), $months, $row (the field's class, optional). --}}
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
