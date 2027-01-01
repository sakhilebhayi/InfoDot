{{-- A question or solution as a signed-out visitor (or a search engine) meets it. A question shared with everyone is read in
     full with its published answers and the QAPage markup ($markup, KnowledgeMarkup); an official solution is read in full with its
     steps; any other solution is the title, the search-result excerpt and the way in. Comments and files are always for members. --}}
<x-app-layout :title="$title">
    @php
        $ref = \App\Support\Reference::for($item);
        $isSolution = $kind === 'solution';
    @endphp

    @push('meta')
        @if ($demo)
            <meta name="robots" content="noindex">
        @else
            <meta name="description" content="{{ $excerpt !== '' ? $excerpt : $title }}">
            <link rel="canonical" href="{{ $url }}">
            <meta property="og:site_name" content="InfoDot">
            <meta property="og:type" content="article">
            <meta property="og:title" content="{{ $title }}">
            <meta property="og:description" content="{{ $excerpt !== '' ? $excerpt : $title }}">
            <meta property="og:url" content="{{ $url }}">
            @include('partials.share-image')
            @if ($markup)
                <script type="application/ld+json">{!! $markup !!}</script>
            @endif
            @if ($breadcrumbs)
                <script type="application/ld+json">{!! $breadcrumbs !!}</script>
            @endif
        @endif
    @endpush

    <article class="ix-preview ix-preview--full">
        @unless ($demo)
            {{-- Where it sits in the public library (owner, 2026-12-15): the last step is this page, so it is not a link. --}}
            <nav class="ix-crumbs ix-preview__trail" aria-label="Filed under">
                @foreach (array_slice($trail, 1, -1) as [$trailLabel, $trailUrl])
                    <a href="{{ $trailUrl }}">{{ $trailLabel }}</a>
                    @unless ($loop->last)<span class="material-symbols-rounded sep" aria-hidden="true">chevron_right</span>@endunless
                @endforeach
            </nav>
        @endunless
        <div class="ix-itemhead">
            <span class="ix-ref ix-ref--lg" aria-label="Reference {{ $ref }}">{{ $ref }}</span>
        </div>

        <p class="ix-detail__kind">
            @if ($isSolution)
                <span class="ix-q__state is-open ix-preview__kind">Solution</span>
                @if ($verified)<span class="ix-q__state is-done">Verified by moderator</span>@endif
            @else
                <span class="ix-q__state {{ $solved ? 'is-done' : 'is-open' }}">{{ $solved ? 'Solved question' : 'Question' }}</span>
            @endif
            <x-demo-mark :of="$item" />
        </p>
        <h1 class="ix-detail__title">{{ $title }}</h1>

        @if ($full)
            @if (trim($text) !== '')
                <div class="ix-statement"><p class="ix-prose">{!! nl2br(e($text)) !!}</p></div>
            @endif
        @elseif ($excerpt !== '')
            <div class="ix-statement"><p class="ix-prose">{{ $excerpt }}</p></div>
        @endif

        <p class="ix-preview__by">{{ $isSolution ? 'Written by' : 'Asked by' }} {{ $item->user->name ?? 'a former member' }}@if ($official) <span class="ix-q__state is-done">Official</span>@endif, {{ $item->created_at->diffForHumans() }}</p>

        @if ($topics->isNotEmpty() && ! $demo)
            <div class="ix-preview__topics">@include('topics._chips', ['item' => $item])</div>
        @endif

        @if ($full)
            @include('partials.join-here', $isSolution
                ? ['from' => 'guides', 'say' => 'Doing this in your own business? With an account you can turn these steps into a process and keep track of what is done.']
                : ['from' => 'answers', 'say' => 'Is this about your own business? With an account InfoDot shows you what to do next, step by step.'])
        @endif

        @if ($full && $steps->isNotEmpty())
            <section class="ix-proc" aria-labelledby="readsteps-h">
                <h2 id="readsteps-h" class="ix-answers__title">The steps</h2>
                <ol class="ix-proc__list">
                    @foreach ($steps as $step)
                        <li class="ix-pstep">
                            <span class="ix-pstep__n" aria-hidden="true"><span class="ix-stencil-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span></span>
                            <div>
                                <h3>{{ $step->solution_heading }}</h3>
                                <p>{!! nl2br(e($step->solution_body)) !!}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @if (! $isSolution)
            <section class="ix-answers" aria-labelledby="readanswers-h">
                <h2 id="readanswers-h" class="ix-answers__title">{{ $answers->count() === 1 ? 'The answer' : 'The answers' }}</h2>
                @forelse ($answers as $answer)
                    <article id="answer-{{ $answer->id }}" class="ix-answer {{ $answer->accepted_at ? 'is-accepted' : '' }}">
                        @if ($answer->accepted_at)<p class="ix-q__state is-done">Accepted answer</p>@endif
                        <div class="ix-prose">{!! nl2br(e($answer->body)) !!}</div>
                        <p class="ix-preview__by">Answered by {{ $answer->user->name ?? 'a former member' }}@if ($answer->user?->isOfficialAccount()) <span class="ix-q__state is-done">Official</span>@endif, {{ $answer->created_at->diffForHumans() }}</p>
                    </article>
                @empty
                    <p class="ix-prose">No one has answered yet. If you have done this before, sign in and tell the next person how.</p>
                @endforelse
            </section>
        @endif

        @if ($besides['questions']->isNotEmpty() || $besides['solutions']->isNotEmpty() || $besides['processes']->isNotEmpty())
            <section class="ix-besides" aria-labelledby="besides-h">
                <h2 id="besides-h">Read next</h2>
                <ul class="tp-list" role="list">
                    @foreach ($besides['solutions'] as $nextSolution)
                        <li>
                            <a class="tp-list__title" href="{{ route('solutions.view', ['id' => $nextSolution->id]) }}">{{ $nextSolution->solution_title }}</a>
                            <p class="tp-list__about">Step by step solution</p>
                        </li>
                    @endforeach
                    @foreach ($besides['processes'] as $nextProcess)
                        <li>
                            <a class="tp-list__title" href="{{ route('process-library.show', $nextProcess) }}">{{ $nextProcess->title }}</a>
                            <p class="tp-list__about">Business process</p>
                        </li>
                    @endforeach
                    @foreach ($besides['questions'] as $nextQuestion)
                        <li><a class="tp-list__title" href="{{ route('questions.view', ['qid' => $nextQuestion->id]) }}">{{ $nextQuestion->question }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="ix-joinread" aria-labelledby="joinread-h">
            @if ($full)
                <h2 id="joinread-h">{{ $isSolution ? 'Put it to work in your business' : 'Answer it, or ask about your own business' }}</h2>
                <p>{{ $isSolution ? 'With an account you can turn these steps into a process for your business and talk them through with other businesses.' : 'With an account you can add your own answer, join the conversation under it and ask a question about your own business.' }}</p>
            @else
                <h2 id="joinread-h">{{ $isSolution ? 'Sign in to read the full solution' : 'Sign in to read the question and its answers' }}</h2>
                <p>@if ($holds){{ $holds }} @endif Reading it in full needs an InfoDot account.</p>
            @endif
            <p class="ix-actions">
                <a class="ix-btn ix-btn--primary" href="{{ route('register', ['from' => $isSolution ? 'guides' : 'answers']) }}">Create account</a>
                <a class="ix-btn" href="{{ route('login') }}">Sign in</a>
            </p>
        </section>

        @unless ($demo)
            <section class="ix-preview__share" aria-labelledby="share-h">
                <h2 id="share-h">Pass it on</h2>
                @include('partials.share', ['url' => $url, 'say' => $title.':'])
            </section>
        @endunless
    </article>
</x-app-layout>
