{{-- The Business Growth Digest archive (owner brief 2026-12-15): every published edition, newest first. --}}
<x-public-layout title="Business Growth Digest" band="DIGEST" crumb="Business Growth Digest" description="Every edition of the InfoDot Business Growth Digest: planning for the week, practical answers, what is new on InfoDot and the next opportunity for your business.">
    @push('meta')
        <link rel="alternate" type="application/atom+xml" title="InfoDot Business Growth Digest" href="{{ route('digest.feed') }}">
    @endpush
    <article class="ix-prose ix-prose--ledger pg-prose pl-page dg-page">
        <span class="pg-plate">Digest</span>
        <h1 class="ix-h1 pg-title">Business Growth Digest</h1>
        <p class="ix-lede">Four editions a week: the week ahead on Monday, a business problem solved on Wednesday, what is new on Friday and the next opportunity on Sunday.</p>

        @if ($editions->isEmpty())
            <p>The first edition has not been published yet.</p>
        @else
            <ol class="pl-list dg-list" role="list">
                @foreach ($editions as $edition)
                    <li>
                        <a class="pl-list__title" href="{{ route('digest.show', $edition) }}">{{ $edition->title }}</a>
                        <span class="pl-list__area">{{ $edition->themeName() }}, <time datetime="{{ $edition->send_at->toAtomString() }}">{{ $edition->send_at->timezone(config('app.display_timezone'))->format('j F Y') }}</time></span>
                    </li>
                @endforeach
            </ol>
            {{ $editions->links() }}
        @endif

        <section class="dg-feeds" aria-labelledby="feeds-h">
            <h2 id="feeds-h">Follow it in a feed reader</h2>
            <ul role="list">
                <li><a href="{{ route('digest.feed') }}">Every edition</a></li>
                @foreach ($themes as $key => $theme)
                    <li><a href="{{ route('digest.feed.theme', $key) }}">{{ $theme['name'] }}</a> <span class="muted">{{ $theme['day'] }}</span></li>
                @endforeach
            </ul>
        </section>
    </article>
</x-public-layout>
