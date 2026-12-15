{{--
    "Browse public answers" with nothing typed: the business knowledge centre (owner brief 2026-12-13, section 7).
    Only InfoDot's researched library is listed, the same for every visitor. A search with words, a subject or a stage
    leaves this page for the results ledger (partials/search-results).
--}}
@php($fmt = fn (int $n): string => number_format($n, 0, '.', ' '))
@php($checked = function ($question): ?string {
    $date = $question->library['last_reviewed'] ?? null;

    return $date ? \Illuminate\Support\Carbon::parse($date)->format('j M Y') : null;
})

<div class="ix-kc">
    <header class="ix-kc__head">
        <h1 class="ix-kc__title">Answers for your business</h1>
        <p class="ix-kc__lede">
            {{ $fmt($centre['total']) }} questions about starting, running and growing a business in South Africa.
            Each is answered from official sources where they exist, with the sources listed and the date the answer was last checked.
        </p>

        <form class="ix-kc__search" action="{{ route('solution_search_results') }}" method="GET" role="search">
            <label for="kc-search" class="ix-kc__ask">What would you like to know about your business?</label>
            <div class="ix-kc__field">
                <span class="material-symbols-rounded" aria-hidden="true">search</span>
                <input id="kc-search" type="search" name="search" maxlength="200" autocomplete="off" required
                       placeholder="For example: registering for VAT" class="ix-input ix-kc__input">
                <button type="submit" class="ix-btn ix-btn--primary ix-kc__go">Search</button>
            </div>
        </form>
    </header>

    @if ($centre['total'] === 0)
        <section class="ix-empty" aria-labelledby="kc-none">
            <h2 id="kc-none">No researched answers are published yet</h2>
            <p>Search above finds the questions and solutions you may see. Or try a word such as register, tax or pricing to search InfoDot's researched solutions. If nobody has written it down, ask it: someone who knows can reply.</p>
            <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">add_comment</span>Ask a question</a>
            @guest <a href="{{ route('login') }}" class="ix-btn">Sign in</a> @endguest
        </section>
    @else
    <section class="ix-kc__stages" aria-labelledby="kc-stages">
        <h2 id="kc-stages" class="ix-kc__h2">Where is your business now?</h2>
        <div class="ix-kc__stagegrid">
            @foreach ($centre['stages'] as $stage)
                <div class="ix-kc__stage">
                    <h3 class="ix-kc__stagehead">
                        <span class="ix-stencil-num ix-kc__stagenum">{{ $fmt($stage['total']) }}</span>
                        <span>{{ $stage['label'] }}</span>
                    </h3>
                    <ul class="ix-kc__rows">
                        @foreach ($stage['questions'] as $question)
                            <li><a href="{{ route('questions.view', ['qid' => $question->id]) }}">{{ $question->question }}</a></li>
                        @endforeach
                    </ul>
                    <a class="ix-kc__more" href="{{ route('solution_search_results', ['stage' => $stage['key']]) }}">
                        All {{ $fmt($stage['total']) }} for {{ \Illuminate\Support\Str::lower($stage['label']) }}<x-ix.arrow />
                    </a>
                </div>
            @endforeach
        </div>
    </section>

    <div class="ix-kc__split">
        <div class="ix-kc__main">
            @if ($centre['mostRead']->isNotEmpty())
                <section aria-labelledby="kc-read">
                    <h2 id="kc-read" class="ix-kc__h2">Most read</h2>
                    <ol class="ix-kc__ranked">
                        @foreach ($centre['mostRead'] as $question)
                            <li>
                                <span class="ix-stencil-num ix-kc__rank" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                <a href="{{ route('questions.view', ['qid' => $question->id]) }}">{{ $question->question }}</a>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            <section aria-labelledby="kc-recent">
                <h2 id="kc-recent" class="ix-kc__h2">Recently published</h2>
                <ul class="ix-kc__ledger">
                    @foreach ($centre['recent'] as $question)
                        <li>
                            <a href="{{ route('questions.view', ['qid' => $question->id]) }}" class="ix-kc__ledgertitle">{{ $question->question }}</a>
                            <p class="ix-kc__meta">
                                <span class="ix-ref">{{ \App\Support\Reference::for($question) }}</span>
                                @if ($topic = $question->topics->first())<span>{{ $topic->name }}</span>@endif
                                @if ($date = $checked($question))<span>Checked {{ $date }}</span>@endif
                            </p>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>

        <section class="ix-kc__subjects" aria-labelledby="kc-subjects">
            <h2 id="kc-subjects" class="ix-kc__h2">Browse by subject</h2>
            <ul class="ix-kc__register">
                @foreach ($centre['topics'] as $topic)
                    <li>
                        <a href="{{ route('solution_search_results', ['topic' => $topic->slug]) }}">
                            <span>{{ $topic->name }}</span>
                            <span class="ix-kc__count">{{ $fmt((int) $topic->library_count) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    @endif

    <section class="ix-kc__act" aria-labelledby="kc-act">
        <h2 id="kc-act" class="ix-kc__h2">Turn an answer into work</h2>
        <ul class="ix-kc__doors">
            <li>
                <a href="{{ route('process-library') }}">
                    <span class="material-symbols-rounded" aria-hidden="true">checklist</span>
                    <span><strong>Business processes</strong> The step-by-step ways of working that the answers point to, ready to run in your business.</span>
                </a>
            </li>
            <li>
                <a href="{{ route('topics') }}">
                    <span class="material-symbols-rounded" aria-hidden="true">view_list</span>
                    <span><strong>All topics</strong> Every subject the library and the community write under.</span>
                </a>
            </li>
            <li>
                <a href="{{ route('seek') }}">
                    <span class="material-symbols-rounded" aria-hidden="true">add_comment</span>
                    <span><strong>Ask a question</strong> Not answered here yet? Ask it, and someone who knows can reply.</span>
                </a>
            </li>
        </ul>
    </section>
</div>
