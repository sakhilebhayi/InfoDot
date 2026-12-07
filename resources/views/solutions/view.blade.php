<x-app-layout :title="$solution->solution_title">
    @php
        $ref = \App\Support\Reference::for($solution);
        $tags = collect(explode(',', (string) $solution->tags))->map(fn ($t) => trim($t))->filter()->values();
        $count = $steps->count();
        $reader = auth()->user();
        // What anyone may read, signed in or not. A demonstration solution (R-49) is shown to people, never offered to a search engine or passed on.
        $open = $solution->isPublic() && ! $solution->isHidden() && ! $solution->isWithdrawn();
        $demo = app(\App\Services\Demo\DemoRegistry::class)->has($solution);
        $here = route('solutions.view', ['id' => $solution->id]);
    @endphp

    @push('meta')
        @if ($open && ! $demo)
            <meta name="description" content="{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', (string) $solution->solution_description)), 155) }}">
            <link rel="canonical" href="{{ $here }}">
            <meta property="og:site_name" content="InfoDot">
            <meta property="og:type" content="article">
            <meta property="og:title" content="{{ $solution->solution_title }}">
            <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', (string) $solution->solution_description)), 155) }}">
            <meta property="og:url" content="{{ $here }}">
            <meta name="twitter:card" content="summary">
        @else
            {{-- A company's own solution, a hidden one and a demonstration are never offered to a search engine. --}}
            <meta name="robots" content="noindex">
        @endif
    @endpush

    <div class="ix-readbar" aria-hidden="true"></div>

    <div class="ix-detail">
        <article class="ix-detail__main" x-data="{ copied: false }">
            <div class="ix-itemhead">
                <span class="ix-ref ix-ref--lg" aria-label="Reference {{ $ref }}">{{ $ref }}</span>
                <button type="button" class="ix-copy"
                        @click="navigator.clipboard.writeText('{{ $ref }}').then(() => { copied = true; setTimeout(() => copied = false, 1800) })">
                    <span class="material-symbols-rounded" aria-hidden="true" x-text="copied ? 'check' : 'content_copy'">content_copy</span>
                    <span x-text="copied ? 'Copied' : 'Copy reference'">Copy reference</span>
                </button>
            </div>

            <p class="ix-detail__kind" x-data="{ chip: @js($solution->isVerified() ? 'Verified by moderator' : '') }" @solution-verification.window="chip = $event.detail.label">
                <span class="ix-q__state is-open" style="background:#1b2124;color:var(--ix-stencil)">Solution</span>
                <span class="ix-q__state is-done" x-show="chip" x-text="chip" @unless ($solution->isVerified()) x-cloak @endunless>@if ($solution->isVerified()) Verified by moderator @endif</span>
                <x-demo-mark :of="$solution" />
            </p>
            <h1 class="ix-detail__title">{{ $solution->solution_title }}</h1>
            @auth
                @php($savedRow = \App\Models\SavedSolution::where(['user_id' => auth()->id(), 'solution_id' => $solution->id])->first())
                <form method="POST" action="{{ route('solutions.save', $solution->id) }}" class="ix-detail__save" data-save-solution>
                    @csrf
                    <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm" aria-pressed="{{ $savedRow ? 'true' : 'false' }}">{{ $savedRow ? 'Saved: remove from my list' : 'Save for later' }}</button>
                </form>
            @endauth

            @auth
                <livewire:hidden-notice kind="solution" :item-id="$solution->id" />
                @include('content._author-actions', ['item' => $solution, 'kind' => 'solution'])
            @endauth
            {{-- Written as plain text; nl2br keeps the author's paragraphs (official library entries rely on it). --}}
            <div class="ix-statement"><p class="ix-prose">{!! nl2br(e($solution->solution_description)) !!}</p></div>

            @include('attachments._list', ['attachments' => $solution->attachments])

            @if ($tags->isNotEmpty())
                <ul class="ix-tags" aria-label="Tags">@foreach ($tags as $tag)<li>{{ $tag }}</li>@endforeach</ul>
            @endif

            <section class="ix-proc" aria-labelledby="proc-h"
                     x-data="{ n: {{ $count }}, done: [], key: 'ix-proc-{{ $solution->id }}',
                        init() { try { this.done = JSON.parse(localStorage.getItem(this.key) || '[]') } catch (e) { this.done = [] } },
                        toggle(i) { this.done = this.done.includes(i) ? this.done.filter(x => x !== i) : [...this.done, i]; try { localStorage.setItem(this.key, JSON.stringify(this.done)) } catch (e) {} },
                        reset() { this.done = []; try { localStorage.removeItem(this.key) } catch (e) {} } }">
                <div class="ix-proc__head">
                    <h2 id="proc-h"><span class="ix-stencil-num">{{ str_pad((string) $count, 2, '0', STR_PAD_LEFT) }}</span> {{ Str::plural('step', $count) }}</h2>
                    @if ($count > 0)
                        <p class="ix-proc__progress" aria-live="polite">
                            <span x-text="done.length + ' of ' + n + ' done'">0 of {{ $count }} done</span>
                            <button type="button" class="ix-copy" x-show="done.length > 0" x-cloak @click="reset()">Start again</button>
                        </p>
                    @endif
                </div>
                @if ($count > 0)
                    <div class="ix-proc__bar" aria-hidden="true"><span :style="'transform:scaleX(' + (n ? done.length / n : 0) + ')'"></span></div>
                @endif

                <ol class="ix-proc__list">
                    @forelse ($steps as $step)
                        <li class="ix-pstep" :class="{ 'is-done': done.includes({{ $loop->index }}) }">
                            <button type="button" class="ix-pstep__n" role="checkbox" :aria-checked="done.includes({{ $loop->index }})" @click="toggle({{ $loop->index }})"
                                    aria-label="Mark step {{ $loop->iteration }} done">
                                <span class="ix-stencil-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="material-symbols-rounded" aria-hidden="true">check</span>
                            </button>
                            <div>
                                <h3>{{ $step->solution_heading }}</h3>
                                <p>{!! nl2br(e($step->solution_body)) !!}</p>
                                @include('attachments._list', ['attachments' => $step->attachments, 'compact' => true])
                            </div>
                        </li>
                    @empty
                        <li class="ix-pstep ix-pstep--empty"><p class="ix-hint" style="margin:0">This solution has no written steps yet.</p></li>
                    @endforelse
                </ol>
            </section>

            @auth
                <livewire:solution-confirmations :solution-id="$solution->id" />

                <livewire:solution-improvements :solution-id="$solution->id" />

                <livewire:comments :model="$solution" :solution="$solution" />
            @else
                {{-- A signed-out reader gets the solution itself. Taking part (and reading what others said) starts with an account. --}}
                <section class="ix-joinread" aria-labelledby="joinread-h">
                    <h2 id="joinread-h">Tried it?</h2>
                    <p>With an account you can say whether it worked for you, suggest an improvement, and ask your own business question. Creating an account is free.</p>
                    <p class="ix-actions">
                        <a class="ix-btn ix-btn--primary" href="{{ route('register') }}">Create account</a>
                        <a class="ix-btn" href="{{ route('login') }}">Sign in</a>
                    </p>
                </section>
            @endauth
        </article>

        <aside class="ix-detail__rail" aria-label="About this solution">
            <section class="ix-facts">
                <h2>Details</h2>
                <dl>
                    <div><dt>Written by</dt><dd><x-ix.person :user="$solution->user" />@if ($solution->user->isOfficialAccount()) <span class="ix-chip ix-chip--info">Official</span>@endif</dd></div>
                    @if (($improvers ?? collect())->isNotEmpty())
                        <div><dt>Improved by</dt><dd>@foreach ($improvers as $improver)<x-ix.person :user="$improver" />@if (! $loop->last), @endif @endforeach</dd></div>
                    @endif
                    <div><dt>Added</dt><dd>{{ $solution->created_at->diffForHumans() }}</dd></div>
                    <div><dt>Time it takes</dt><dd>@if ($solution->duration_type === 'infinite') Unknown @else {{ $solution->duration }} {{ Str::plural(rtrim($solution->duration_type, 's'), $solution->duration) }} @endif</dd></div>
                    <div><dt>Visible to</dt><dd>{{ $solution->isHidden() ? 'You and moderators' : ($solution->isPublic() ? 'Everyone' : 'Your company') }}</dd></div>
                </dl>
            </section>

            @auth
                @include('topics._rail', ['item' => $solution, 'choices' => $topicChoices, 'action' => route('solutions.topics', ['id' => $solution->id]), 'kind' => 'solution'])

                <livewire:verify-solution :solution-id="$solution->id" />
            @else
                {{-- Topic pages are for signed-in people, so a visitor is shown the topics as words, not as links to a sign-in page. --}}
                @if ($solution->topics->isNotEmpty())
                    <section class="ix-facts ix-topicsec" aria-labelledby="topics-h">
                        <h2 id="topics-h">Topics</h2>
                        <ul class="ix-topics" aria-label="Topics">
                            @foreach ($solution->topics->sortBy(['sort_order', 'id']) as $filedTopic)<li><span class="ix-topic">{{ $filedTopic->name }}</span></li>@endforeach
                        </ul>
                    </section>
                @endif
            @endauth

            @if ($open && ! $demo)
                <section class="ix-facts" aria-labelledby="share-h">
                    <h2 id="share-h">Pass it on</h2>
                    @include('partials.share', ['url' => $here, 'say' => $solution->solution_title.':'])
                </section>
            @endif

            @if ($related->isNotEmpty())
                <section class="ix-related">
                    <h2>More like this</h2>
                    <ul>
                        @foreach ($related as $other)
                            <li>
                                <a href="{{ route('solutions.view', ['id' => $other->id]) }}">{{ $other->solution_title }}</a>
                                <span class="ix-ref">{{ \App\Support\Reference::for($other) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @auth
                <livewire:report-content kind="solution" :item-id="$solution->id" />

                <a href="{{ route('add') }}" class="ix-btn">Write another solution</a>
            @endauth
        </aside>
    </div>
</x-app-layout>
