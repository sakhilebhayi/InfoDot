{{-- The line under a website or social profile field: what to type, or why the last save refused it. `$field` is the dotted name, `$id` the input's id, `$words` the hint. --}}
@error($field)
    <p class="ix-error" id="{{ $id }}-hint" data-capture-words="{{ $words }}">{{ $message }}</p>
@else
    <p class="ix-hint" id="{{ $id }}-hint">{{ $words }}</p>
@enderror
