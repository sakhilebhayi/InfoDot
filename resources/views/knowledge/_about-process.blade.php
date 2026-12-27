{{-- Business navigation N1: the guide a process comes from and the answered questions about it. $linked is LinkedContent::process(). --}}
@if ($linked['solutions']->isNotEmpty() || $linked['questions']->isNotEmpty())
    <section class="ix-vgap" aria-labelledby="answers-h">
        <h2 class="ix-procsec" id="answers-h">Guides and answers about this</h2>
        <ul class="tp-list" role="list">
            @foreach ($linked['solutions'] as $guide)
                <li><a class="tp-list__title" href="{{ route('solutions.view', ['id' => $guide->id]) }}">{{ $guide->solution_title }}</a><p class="tp-list__about">Step by step guide</p></li>
            @endforeach
            @foreach ($linked['questions'] as $question)
                <li><a class="tp-list__title" href="{{ route('questions.view', ['qid' => $question->id]) }}">{{ $question->question }}</a><p class="tp-list__about">Answered question</p></li>
            @endforeach
        </ul>
    </section>
@endif
