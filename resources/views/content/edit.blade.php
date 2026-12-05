@php
    $titles = ['question' => 'Edit your question', 'answer' => 'Edit your answer', 'solution' => 'Edit your solution'];
    $labels = ['question' => 'Question', 'description' => 'Details', 'body' => 'Your answer', 'solution_title' => 'Title', 'solution_description' => 'Description', 'tags' => 'Tags'];
    $long = ['description', 'body', 'solution_description'];
@endphp
<x-app-layout>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $titles[$kind] }}</h1>
            <p class="ix-lede">Your changes show straight away, marked as edited. Moderators can see what the text said before.</p>
        </div>
    </div>

    <form class="ix-form" method="POST" action="{{ route('content.update', ['kind' => $kind, 'id' => $item->id]) }}">
        @csrf
        @method('PUT')
        @error('content')<p class="ix-error" role="alert">{{ $message }}</p>@enderror

        @foreach ($fields as $field)
            <div class="ix-field">
                <label class="ix-label" for="{{ $field }}">{{ $labels[$field] }}</label>
                @if (in_array($field, $long, true))
                    <textarea class="ix-textarea" name="{{ $field }}" id="{{ $field }}" rows="9" required @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>{{ old($field, $item->{$field}) }}</textarea>
                @else
                    <input class="ix-input" name="{{ $field }}" id="{{ $field }}" type="text" value="{{ old($field, $item->{$field}) }}" maxlength="255" @if ($field !== 'tags') required @endif @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                @endif
                @error($field)<p class="ix-error" id="{{ $field }}-error">{{ $message }}</p>@enderror
            </div>
        @endforeach

        <p>
            <button type="submit" class="ix-btn ix-btn--primary">Save changes</button>
            <a class="ix-btn ix-btn--ghost" href="{{ $back }}">Cancel</a>
        </p>
    </form>
</x-app-layout>
