{{-- Topics as a visitor who is not signed in meets them (owner, 2026-12-15): every topic with something shared with everyone, the
     busiest first, each a link to its page. Only public work is counted (App\Support\Knowledge\PublicTopics). --}}
@php
    $description = 'Practical answers for South African businesses, filed by subject: registering, tax, staff, money, customers, pricing and more.';
    $trail = [['InfoDot', url('/')], ['Topics', route('topics')]];
@endphp
<x-public-layout title="Business questions by topic" band="KNOWLEDGE" crumb="Topics" :description="$description">
    @push('meta')
        <script type="application/ld+json">{!! \App\Support\Knowledge\TopicMarkup::collection('Business questions by topic', $description, route('topics'), $rows->map(fn ($row) => [$row['topic']->name, $row['topic']->url()])->all(), $trail) !!}</script>
    @endpush

    <article class="tp-page">
        <header class="tp-head">
            <h1 class="ix-h1">Business questions by topic</h1>
            <p class="ix-lede">
                @if ($questionTotal > 0)
                    {{ number_format($questionTotal) }} questions about starting, running and growing a business in South Africa, each with an answer you can read in full. Pick a subject to see everything filed under it.
                @else
                    Questions about starting, running and growing a business in South Africa, filed by subject.
                @endif
            </p>
        </header>

        @if ($rows->isEmpty())
            <p class="tp-empty">Nothing has been shared under a topic yet.</p>
        @else
            <ul class="tp-topics" role="list">
                @foreach ($rows as $row)
                    <li>
                        <a class="tp-topics__name" href="{{ $row['topic']->url() }}">{{ $row['topic']->name }}</a>
                        <p class="tp-topics__about">{{ \App\Support\Knowledge\PublicTopics::summary($row['topic']) }}</p>
                        <p class="tp-topics__count">{{ collect([
                            $row['questions'] > 0 ? number_format($row['questions']).' '.Str::plural('question', $row['questions']) : null,
                            $row['solutions'] > 0 ? $row['solutions'].' '.Str::plural('solution', $row['solutions']) : null,
                        ])->filter()->implode(', ') }}</p>
                    </li>
                @endforeach
            </ul>
        @endif

        @include('topics._public-join')
    </article>
</x-public-layout>
