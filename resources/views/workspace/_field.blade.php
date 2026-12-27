@if ($fieldQuestions->isNotEmpty())
    {{-- Market brief (owner 2026-12-15): questions in this business's field that no business has shared its experience on yet. --}}
    <section class="ix-yd-box" aria-labelledby="yd-field-h" data-field-questions>
        <div class="ix-yd-box__head"><h2 id="yd-field-h">Questions in your field</h2>@if ($field)<span>{{ $field }}</span>@endif</div>
        <ul class="ix-yd-field">
            @foreach ($fieldQuestions as $q)
                <li><a href="{{ route('questions.view', ['qid' => $q->id]) }}">{{ $q->question }}</a></li>
            @endforeach
        </ul>
        <p class="ix-yd-box__note">No business has shared its own experience on these yet. What worked for {{ $team->name }} helps the next owner who asks.</p>
        <a class="ix-yd-box__more" href="{{ route('questions') }}">More questions</a>
    </section>
@endif
