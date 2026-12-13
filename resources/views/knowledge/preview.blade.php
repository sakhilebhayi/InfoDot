{{-- A question or solution as a signed-out visitor (or a search engine) meets it: enough to know what it is, and the way in.
     Reading it needs an account, so nothing past the title and the search-result excerpt is here: no steps, answers, comments or files.
     The official library ($full) is the exception: its whole text, its steps and its official answers are here; comments, other
     people's answers and files are still for members. --}}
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
            <meta name="twitter:card" content="summary">
        @endif
    @endpush

    <article class="ix-preview">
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

        <p class="ix-preview__by">{{ $isSolution ? 'Written by' : 'Asked by' }} {{ $item->user->name ?? 'a former member' }}@if ($full) <span class="ix-q__state is-done">Official</span>@endif, {{ $item->created_at->diffForHumans() }}</p>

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

        @if ($full && $answers->isNotEmpty())
            <section class="ix-answers" aria-labelledby="readanswers-h">
                <h2 id="readanswers-h" class="ix-answers__title">{{ $answers->count() === 1 ? 'The answer' : 'The answers' }}</h2>
                @foreach ($answers as $answer)
                    <article class="ix-answer {{ $answer->accepted_at ? 'is-accepted' : '' }}">
                        <div class="ix-prose">{!! nl2br(e($answer->body)) !!}</div>
                    </article>
                @endforeach
            </section>
        @endif

        <section class="ix-joinread" aria-labelledby="joinread-h">
            @if ($full)
                <h2 id="joinread-h">{{ $isSolution ? 'Put it to work in your business' : 'Ask about your own business' }}</h2>
                <p>{{ $isSolution ? 'With an account you can turn these steps into a process for your business and talk them through with other businesses.' : 'With an account you can ask your own question, read what other businesses answered and follow the steps for it.' }}</p>
            @else
                <h2 id="joinread-h">{{ $isSolution ? 'Sign in to read the full solution' : 'Sign in to read the question and its answers' }}</h2>
                <p>@if ($holds){{ $holds }} @endif Reading it in full needs an InfoDot account.</p>
            @endif
            <p class="ix-actions">
                <a class="ix-btn ix-btn--primary" href="{{ route('register') }}">Create account</a>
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
