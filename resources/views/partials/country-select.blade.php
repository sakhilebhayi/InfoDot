{{-- A country, picked from the one list every form uses. `$value` is what is on record; a value the list does not know (typed before the list existed) stays selectable so saving the form never loses it. A form that starts a new record passes `fresh`, and then the person must choose from the list. --}}
@php
    $known = \App\Support\Capture\Country::resolve($value ?? '')->value;
    $legacy = filled($value ?? null) && $known === null && ! ($fresh ?? false) ? (string) $value : null;
@endphp
<select class="ix-select" id="{{ $id }}" name="{{ $name }}" autocomplete="country-name" @if($required ?? false) required @endif @error($name) aria-invalid="true" @enderror>
    @if (! ($required ?? false))<option value="">Not given</option>@elseif ($known === null && $legacy === null)<option value="" selected disabled>Choose the country</option>@endif
    @if ($legacy)<option value="{{ $legacy }}" selected>{{ $legacy }} (as given before)</option>@endif
    @foreach (\App\Support\Capture\Country::names() as $country)
        <option value="{{ $country }}" @selected($known === $country)>{{ $country }}</option>
    @endforeach
</select>
