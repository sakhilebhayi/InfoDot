<x-app-layout :title="$question->question">
    @php
        $ref = \App\Support\Reference::for($question);
        $solved = (int) $question->status === 1;
    @endphp

    <div class="ix-detail ix-detail--full">
        <article class="ix-detail__main" x-data="{ copied: false }">
            <div class="ix-itemhead">
                <span class="ix-ref ix-ref--lg" aria-label="Reference {{ $ref }}">{{ $ref }}</span>
                <button type="button" class="ix-copy"
                        @click="navigator.clipboard.writeText('{{ $ref }}').then(() => { copied = true; setTimeout(() => copied = false, 1800) })">
                    <span class="material-symbols-rounded" aria-hidden="true" x-text="copied ? 'check' : 'content_copy'">content_copy</span>
                    <span x-text="copied ? 'Copied' : 'Copy reference'">Copy reference</span>
                </button>
            </div>

            <p class="ix-detail__kind"><span class="ix-q__state {{ $solved ? 'is-done' : 'is-open' }}">{{ $solved ? 'Solved' : 'Waiting for an answer' }}</span> <x-demo-mark :of="$question" /></p>
            <h1 class="ix-detail__title">{{ $question->question }}</h1>
            @if ($fromStep ?? null)
                <p class="ix-hint">Asked from step {{ $fromStep->position }} of <a href="{{ route('business.processes.run', [$fromStep->run->process->team, $fromStep->run]) }}#step-{{ $fromStep->position }}">{{ $fromStep->run->process->name }}</a>. Only people in your company see this link.</p>
            @endif

            <livewire:hidden-notice kind="question" :item-id="$question->id" />
            @include('content._author-actions', ['item' => $question, 'kind' => 'question'])

            @if (filled($question->description))
                {{-- Written as plain text; nl2br keeps the author's paragraphs. --}}
                <div class="ix-statement"><p class="ix-prose">{!! nl2br(e($question->description)) !!}</p></div>
            @endif

            @include('partials.mention-chips', ['item' => $question])

            @include('attachments._list', ['attachments' => $question->attachments])

            <livewire:answers :question="$question" />

            <livewire:comments :model="$question" :question="$question" />
        </article>

        <aside class="ix-detail__rail" aria-label="About this question">
            <section class="ix-facts">
                <h2>Details</h2>
                <dl>
                    <div><dt>Asked by</dt><dd><x-ix.person :user="$question->user" /></dd></div>
                    <div><dt>Asked</dt><dd>{{ $question->created_at->diffForHumans() }}</dd></div>
                    <div><dt>Visible to</dt><dd>{{ $question->isHidden() ? 'You and moderators' : ($question->isPublic() ? 'Everyone' : 'Your company') }}</dd></div>
                    <div><dt>Status</dt><dd>{{ $solved ? 'Solved' : 'Waiting for an answer' }}</dd></div>
                </dl>
            </section>

            @include('knowledge._put-to-work', ['linked' => $linked])

            @include('topics._rail', ['item' => $question, 'choices' => $topicChoices, 'action' => route('questions.topics', ['qid' => $question->id]), 'kind' => 'question'])

            @if ($related->isNotEmpty())
                <section class="ix-related">
                    <h2>{{ $linked['questions']->isNotEmpty() ? 'Related questions' : 'More like this' }}</h2>
                    <ul>
                        @foreach ($related as $other)
                            <li>
                                <a href="{{ route('questions.view', ['qid' => $other->id]) }}">{{ $other->question }}</a>
                                <span class="ix-ref">{{ \App\Support\Reference::for($other) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Someone it is passed to meets the preview: the title, a few words and the way in. --}}
            @if ($question->isPublic() && ! $question->isHidden() && ! $question->isWithdrawn() && ! app(\App\Services\Demo\DemoRegistry::class)->has($question))
                <section class="ix-facts" aria-labelledby="share-h">
                    <h2 id="share-h">Pass it on</h2>
                    @include('partials.share', ['url' => route('questions.view', ['qid' => $question->id]), 'say' => $question->question])
                    <p class="ix-hint">They will need an account to read it in full.</p>
                </section>
            @endif

            <livewire:report-content kind="question" :item-id="$question->id" />

            <a href="{{ route('seek') }}" class="ix-btn">Ask another question</a>
        </aside>
    </div>
</x-app-layout>
