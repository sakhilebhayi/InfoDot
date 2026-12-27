<x-app-layout>
@php
    // Phase C4: asked from a process step ("I'm stuck"), the form starts from the process and the step and is public by default.
    $draftQuestion = old('question', request('question', $stuckDraft['question'] ?? ''));
    $draftDetails = old('description', $stuckDraft['description'] ?? '');
    $publishDefault = old('publish', $stuckStep ? '1' : null);
@endphp

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Ask a question</h1>
            <p class="ix-lede">One clear question gets a faster answer. Say what you tried and what happened.</p>
        </div>
    </div>

    {{-- Navigation N3: what the library already answers about the step comes before asking anyone. --}}
    @if ($stuckWritten->isNotEmpty())
        <section class="ix-vgap ix-u-mb-24" aria-labelledby="written-h">
            <h2 class="ix-procsec" id="written-h">Already answered</h2>
            <p class="ix-hint">Written answers that may help with this step. If they do not, ask below.</p>
            <ul class="ix-proctpl__sources">
                @foreach ($stuckWritten as $answered)
                    <li><a href="{{ route('questions.view', ['qid' => $answered->id]) }}">{{ $answered->question }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="ix-ask-grid">
    <form class="ix-form" x-data="{ q: @js($draftQuestion) }" method="POST" action="{{ route('questions.add') }}" @keydown.enter="if ($event.target.tagName !== 'TEXTAREA') $event.preventDefault()">
        @csrf
        @if ($stuckStep)
            <input type="hidden" name="step" value="{{ $stuckStep->id }}">
            <div class="ix-jstuck" role="note">
                <p><strong>Asking other businesses about step {{ $stuckStep->position }} of {{ $stuckStep->run->process->name }}.</strong></p>
                <p>What you see below is exactly what will be posted, and you can change all of it. Your company's name is not added. Answers come from other businesses' experience, not professional advice.</p>
            </div>
        @endif
        <div class="ix-field">
            <label class="ix-label" for="question">Question</label>
            <input class="ix-input" name="question" id="question" type="text" x-model="q" value="{{ $draftQuestion }}" placeholder="{{ $industry['ask_title'] }}" maxlength="255" required @error('question') aria-invalid="true" aria-describedby="question-error" @enderror>
            @error('question')<p class="ix-error" id="question-error">{{ $message }}</p>@enderror
        </div>

        {{-- Topics are compulsory, so they come straight after the question, not below the attachments (U-13). --}}
        <div class="ix-field">
            @include('topics._picker', ['choices' => $topicChoices, 'selected' => old('topics', $preselectedTopic ? [$preselectedTopic] : []), 'idPrefix' => 'ask-topic'])
            @error('topics')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
            @error('topics.*')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
        </div>

        <div class="ix-field">
            <label class="ix-label" for="description">Details</label>
            <x-mention-box name="mentions">
                <textarea class="ix-textarea" name="description" id="description" rows="7" placeholder="{{ $industry['ask_details'] }}" required @error('description') aria-invalid="true" aria-describedby="description-error" @enderror>{{ $draftDetails }}</textarea>
            </x-mention-box>
            <p class="ix-hint">What are you trying to achieve, what happened, since when, and what have you tried? Attach the evidence below: a report, photos of the problem, a short video.</p>
            @error('description')<p class="ix-error" id="description-error">{{ $message }}</p>@enderror
            @error('mentions')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
        </div>

        @include('partials.similar-panel', ['kind' => 'question', 'fields' => ['question', 'description']])

        @include('attachments._uploader', ['idPrefix' => 'ask', 'old' => old('attachments')])
        @error('attachments')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
        @error('attachments.*.uuid')<p class="ix-error" role="alert">{{ $message }}</p>@enderror


        <div class="ix-field">
            @if ($stuckStep)
                <x-form.checkbox name="publish" label="Publish to the public community" :checked="(bool) $publishDefault" hint="On for a question from a process step, so other businesses can see it and answer. A published question and its answers can be read by anyone, including through search engines such as Google. Turn it off to keep it to your company. Do not publish anything confidential." />
            @else
                <x-form.checkbox name="publish" label="Publish to the public community" :checked="(bool) old('publish')" hint="Off by default: only your company can see this. Turn it on and anyone can read the question and its answers, including through search engines such as Google. Do not publish anything confidential." />
            @endif
        </div>

        <div class="ix-actions">
            <button class="ix-btn ix-btn--primary" type="submit">Post question</button>
            <a class="ix-btn ix-btn--ghost" href="{{ route('questions') }}">Cancel</a>
        </div>
    </form>

    <aside class="ix-ideas" aria-label="Question ideas">
        <h2 class="ix-ideas__head">Ideas for {{ $industry['label'] }}</h2>
        <p class="ix-ideas__sub">Tap one to start from it, then make it yours.</p>
        <ul>
            @foreach ($industry['questions'] as $idea)
                <li><button type="button" class="ix-idea" x-data @click="const f = document.getElementById('question'); f.value = $el.dataset.q; f.dispatchEvent(new Event('input')); f.focus()" data-q="{{ $idea }}">{{ $idea }}</button></li>
            @endforeach
        </ul>
    </aside>
    </div>
</x-app-layout>
