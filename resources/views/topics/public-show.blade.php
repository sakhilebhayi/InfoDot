{{-- One topic as a visitor who is not signed in meets it (owner, 2026-12-15): the questions shared with everyone, 40 to a page, each
     a link to its page, and on the first page the public solutions. Each numbered page is its own address and says so. --}}
@php
    $page = $questions->currentPage();
    $pageUrl = fn (int $n) => $n === 1 ? $topic->url() : $topic->url().'?page='.$n;
    $here = $pageUrl($page);
    $title = $topic->name.($page > 1 ? ', page '.$page : '');
    $description = Str::limit($summary, 155);
    $trail = [['InfoDot', url('/')], ['Topics', route('topics')], [$topic->name, $topic->url()]];
    $listed = $questions->getCollection()->map(fn ($q) => [$q->question, route('questions.view', ['qid' => $q->id])])
        ->concat($solutions->map(fn ($s) => [$s->solution_title, route('solutions.view', ['id' => $s->id])]))->all();
@endphp
<x-public-layout :title="$title" band="KNOWLEDGE" :crumb="$topic->name" :trail="[['Topics', route('topics')]]" :canonical="$here" :description="$description">
    @push('meta')
        @if ($page > 1)<link rel="prev" href="{{ $pageUrl($page - 1) }}">@endif
        @if ($questions->hasMorePages())<link rel="next" href="{{ $pageUrl($page + 1) }}">@endif
        <script type="application/ld+json">{!! \App\Support\Knowledge\TopicMarkup::collection($title, $summary, $here, $listed, $trail, ($page - 1) * $questions->perPage()) !!}</script>
    @endpush

    <article class="tp-page">
        <header class="tp-head">
            <h1 class="ix-h1">{{ $topic->name }}</h1>
            <p class="ix-lede">{{ $summary }}</p>
            <p class="tp-head__count">
                {{ collect([
                    $questions->total() > 0 ? number_format($questions->total()).' '.Str::plural('question', $questions->total()) : null,
                    $solutionTotal > 0 ? $solutionTotal.' '.Str::plural('solution', $solutionTotal) : null,
                ])->filter()->implode(', ') }}@if ($questions->lastPage() > 1), page {{ $page }} of {{ $questions->lastPage() }}@endif
            </p>
        </header>

        @if ($questions->isNotEmpty())
            <section aria-labelledby="tp-questions-h">
                <h2 id="tp-questions-h" class="tp-h2">Questions</h2>
                <ol class="tp-list" role="list" start="{{ $questions->firstItem() }}">
                    @foreach ($questions as $question)
                        <li>
                            <a class="tp-list__title" href="{{ route('questions.view', ['qid' => $question->id]) }}">{{ $question->question }}</a>
                            @if (filled($question->description))
                                <p class="tp-list__about">{{ Str::limit(trim((string) preg_replace('/\s+/', ' ', (string) $question->description)), 170, '…', preserveWords: true) }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>

                @if ($questions->lastPage() > 1)
                    <nav class="tp-pages" aria-label="Pages of {{ $topic->name }}">
                        @if ($page > 1)
                            <a class="ix-btn" href="{{ $pageUrl($page - 1) }}" rel="prev"><span class="material-symbols-rounded" aria-hidden="true">chevron_left</span>Previous</a>
                        @endif
                        {{-- The first and last page and two either side of this one; a gap stands for the pages between. --}}
                        @php($shown = collect([1, $questions->lastPage()])->concat(range(max(1, $page - 2), min($questions->lastPage(), $page + 2)))->unique()->sort()->values())
                        <ul class="tp-pages__list" role="list">
                            @foreach ($shown as $i => $n)
                                @if ($i > 0 && $n - $shown[$i - 1] > 1)
                                    <li class="tp-pages__gap" aria-hidden="true">…</li>
                                @endif
                                <li>
                                    @if ($n === $page)
                                        <span class="tp-pages__here" aria-current="page">{{ $n }}</span>
                                    @else
                                        <a href="{{ $pageUrl($n) }}" aria-label="Page {{ $n }}">{{ $n }}</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if ($questions->hasMorePages())
                            <a class="ix-btn" href="{{ $pageUrl($page + 1) }}" rel="next">Next<span class="material-symbols-rounded" aria-hidden="true">chevron_right</span></a>
                        @endif
                    </nav>
                @endif
            </section>
        @endif

        @if ($solutions->isNotEmpty())
            <section aria-labelledby="tp-solutions-h">
                <h2 id="tp-solutions-h" class="tp-h2">Step by step solutions</h2>
                <ul class="tp-list" role="list">
                    @foreach ($solutions as $solution)
                        <li>
                            <a class="tp-list__title" href="{{ route('solutions.view', ['id' => $solution->id]) }}">{{ $solution->solution_title }}</a>
                            <p class="tp-list__about">
                                @if ((int) $solution->steps > 0)<span class="tp-list__steps">{{ (int) $solution->steps }} {{ Str::plural('step', (int) $solution->steps) }}</span>@endif
                                {{ Str::limit(trim((string) preg_replace('/\s+/', ' ', (string) $solution->solution_description)), 150, '…', preserveWords: true) }}
                            </p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($others->isNotEmpty())
            <nav class="tp-more" aria-labelledby="tp-more-h">
                <h2 id="tp-more-h" class="tp-h2">More topics</h2>
                <ul class="tp-more__list" role="list">
                    @foreach ($others as $row)
                        <li><a href="{{ $row['topic']->url() }}">{{ $row['topic']->name }}</a></li>
                    @endforeach
                    <li><a href="{{ route('topics') }}">All topics</a></li>
                </ul>
            </nav>
        @endif

        @include('topics._public-join')
    </article>
</x-public-layout>
