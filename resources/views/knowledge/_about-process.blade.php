{{-- Business navigation N1: the guide a process comes from and the answered questions about it. $linked is LinkedContent::process(). --}}
@if ($linked['solutions']->isNotEmpty() || $linked['questions']->isNotEmpty())
    <section class="ix-vgap" aria-labelledby="answers-h">
        <h2 class="ix-procsec" id="answers-h">Guides and answers about this</h2>
        <ul class="ix-proctpl__sources">
            @foreach ($linked['solutions'] as $guide)
                <li><a href="{{ route('solutions.view', ['id' => $guide->id]) }}">{{ $guide->solution_title }}</a><div class="ix-hint">Step by step guide</div></li>
            @endforeach
            @foreach ($linked['questions'] as $question)
                <li><a href="{{ route('questions.view', ['qid' => $question->id]) }}">{{ $question->question }}</a><div class="ix-hint">Answered question</div></li>
            @endforeach
        </ul>
    </section>
@endif
