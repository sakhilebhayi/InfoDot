{{-- One written section of a process, in the draft editor or the template review editor. --}}
@php
    $section = \App\Support\Processes\ProcessShape::SECTIONS[$field];
    $prefix ??= 'p';
@endphp
<div class="ix-field">
    <label class="ix-label" for="{{ $prefix }}-{{ $field }}">{{ $label ?? $section['label'] }}</label>
    @if ($section['max'] > 255)
        <textarea class="ix-textarea ix-textarea--short" id="{{ $prefix }}-{{ $field }}" name="{{ $field }}" maxlength="{{ $section['max'] }}" @if ($section['hint'] !== '') placeholder="{{ $section['hint'] }}" @endif>{{ $value }}</textarea>
    @else
        <input class="ix-input" id="{{ $prefix }}-{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ $section['max'] }}" value="{{ $value }}" @if ($section['hint'] !== '') placeholder="{{ $section['hint'] }}" @endif>
    @endif
    @error($field)<p class="ix-error">{{ $message }}</p>@enderror
</div>
