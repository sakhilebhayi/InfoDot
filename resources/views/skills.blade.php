{{-- "What do you know how to do?" (owner brief 2026-12-26, skills to business). Only businesses whose process and guide are both public reach
     this page (App\Services\Skills\SkillFinder). A search is a view of the same page: it is not indexed and the canonical address drops it. --}}
<x-public-layout title="What do you know how to do?" band="PROCESSES" crumb="Skills" :trail="[['Business process templates', route('process-library')]]" description="Type a skill you have, a tool you use or a problem you solve, and see the businesses it can become in South Africa, with a guide and the steps for each.">
    @if ($words !== '')
        @push('meta')<meta name="robots" content="noindex">@endpush
    @endif
    <article class="ix-prose pl-page sk-page">
        <h1 class="ix-h1 pg-title">What do you know how to do?</h1>
        <p class="ix-lede">Type a skill you have, a tool you use or a problem you solve. See the businesses it can become, and how to build each one.</p>

        <form class="lp-search sk-search" action="{{ route('skills') }}" method="GET" role="search">
            <label for="sk-q" class="ix-sr">What you know how to do</label>
            <span class="material-symbols-rounded lp-search__icon" aria-hidden="true">search</span>
            <input id="sk-q" type="search" name="q" class="lp-search__input" value="{{ $words }}" maxlength="120" placeholder="I know how to…" autocomplete="off" required>
            <button type="submit" class="lp-search__go" aria-label="Find businesses"><x-ix.arrow /></button>
        </form>

        @if ($words !== '')
            <section class="pl-stage" aria-labelledby="found-h">
                @if ($found->isNotEmpty())
                    <h2 id="found-h">{{ $found->count() }} {{ Str::plural('business', $found->count()) }} for “{{ $words }}”</h2>
                    <ol class="sk-list" role="list">
                        @foreach ($found as $business)
                            <li class="sk-biz">
                                <div class="sk-biz__head">
                                    <h3 class="sk-biz__name">{{ $business['name'] }}</h3>
                                    <p class="sk-biz__industry">{{ $business['industry'] }}</p>
                                </div>
                                <div class="sk-biz__body">
                                    @if ($business['restricted'])
                                        <p class="sk-biz__law"><strong>Before you work for customers.</strong> {{ $business['restricted'] }}</p>
                                    @endif
                                    <p>{{ $business['summary'] }}</p>
                                    @if (! $business['restricted'])
                                        <p>The guide says which registrations and permissions apply. Read that part before you take paid work.</p>
                                    @endif
                                    @if ($business['problems'] !== [])
                                        <dl class="sk-biz__facts">
                                            <div><dt>Work you could sell</dt><dd>{{ collect($business['can'])->map(fn ($line) => Str::ucfirst(Str::after($line, 'I ')))->reject(fn ($line) => Str::startsWith($line, 'Am '))->take(5)->implode('. ') }}.</dd></div>
                                            <div><dt>Problems you would solve</dt><dd>{{ collect($business['problems'])->take(4)->implode('. ') }}.</dd></div>
                                            <div><dt>Tools and equipment</dt><dd>{{ Str::ucfirst(implode(', ', $business['equipment'])) }}.</dd></div>
                                        </dl>
                                    @endif
                                    <ul class="sk-biz__next" role="list">
                                        <li><span>Steps to start:</span> <a href="{{ route('process-library.show', $business['start']) }}">{{ $business['start']->title }}</a></li>
                                        @if ($business['run'])
                                            <li><span>Steps to run it:</span> <a href="{{ route('process-library.show', $business['run']) }}">{{ $business['run']->title }}</a></li>
                                        @endif
                                        <li><span>Full guide:</span> <a href="{{ route('solutions.view', ['id' => $business['guide']->id]) }}">{{ $business['guide']->solution_title }}</a></li>
                                    </ul>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <h2 id="found-h">No full path for “{{ $words }}” yet</h2>
                    <p>Try another word for the work, or the thing you work on or with.@if ($questions->isNotEmpty()) The answers below may already help.@endif</p>
                @endif
            </section>

            @if ($questions->isNotEmpty())
                <section class="pl-stage" aria-labelledby="answers-h">
                    <h2 id="answers-h">Questions already answered</h2>
                    <ul class="pl-list" role="list">
                        @foreach ($questions as $question)
                            <li><a class="pl-list__title" href="{{ route('questions.view', ['qid' => $question->id]) }}">{{ $question->question }}</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif

        @if ($total === 0)
            <p class="sk-empty">The first businesses are being checked before they are published. Until then, the <a href="{{ route('topics') }}">answers by topic</a> cover starting many kinds of business.</p>
        @elseif ($words === '' || $found->isEmpty())
            <section class="pl-stage" aria-labelledby="all-h">
                <h2 id="all-h">Or choose by industry <span class="pl-stage__count">{{ $total }}</span></h2>
                @foreach ($industries as $industry => $businesses)
                    <div class="sk-industry">
                        <h3 class="pl-industry">{{ $industry }}</h3>
                        <ol class="pl-list" role="list">
                            @foreach ($businesses as $business)
                                <li><a class="pl-list__title" href="{{ route('process-library.show', $business['start']) }}">{{ $business['name'] }}</a></li>
                            @endforeach
                        </ol>
                    </div>
                @endforeach
            </section>
        @else
            <p class="sk-empty"><a href="{{ route('skills') }}">See all {{ $total }} businesses by industry</a></p>
        @endif

        <section class="pl-open" aria-labelledby="noskill-h">
            <h2 id="noskill-h">Not sure what you could sell?</h2>
            @if ($ideaFinder)
                <p>Answer a few questions about your time, budget and what you enjoy, and see small businesses that fit you.</p>
                <p><a class="ix-btn" href="{{ route('earn.finder') }}">Find an idea that fits you</a></p>
            @else
                <p>Read what other people ask about starting out, by topic.</p>
                <p><a class="ix-btn" href="{{ route('topics') }}">Browse questions by topic</a></p>
            @endif
        </section>
    </article>
</x-public-layout>
