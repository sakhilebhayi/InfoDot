{{-- One edition of the Business Growth Digest (owner brief 2026-12-15). The same view is the administrators' preview of a draft. --}}
@php($date = $edition->send_at->timezone(config('app.display_timezone')))
<x-public-layout :title="$edition->title" band="DIGEST" crumb="Business Growth Digest" :description="\Illuminate\Support\Str::limit((string) ($edition->opening ?: $edition->section('main')?->body), 155)">
    @push('meta')
        <link rel="alternate" type="application/atom+xml" title="InfoDot Business Growth Digest" href="{{ route('digest.feed') }}">
        @if ($preview)<meta name="robots" content="noindex">@endif
    @endpush
    <article class="ix-prose ix-prose--ledger pg-prose pl-page dg-page dg-one">
        @if ($preview)
            <p class="dg-preview" role="status">Preview. {{ $edition->state() === 'approved' ? 'Approved, and published on '.$date->format('l j F \a\t H:i').'.' : 'Not approved yet, so it is not published.' }} <a href="{{ route('admin.growth.digest.edit', $edition) }}">Back to the editor</a></p>
        @else
            <a class="ix-back" href="{{ route('digest.index') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All editions</a>
        @endif
        <p class="ix-procstate"><span class="ix-chip">{{ $edition->themeName() }}</span> <time datetime="{{ $edition->send_at->toAtomString() }}">{{ $date->format('l j F Y') }}</time></p>
        <h1 class="ix-h1 pg-title">{{ $edition->title }}</h1>
        @if (filled($edition->opening))
            <p class="ix-lede">{{ $edition->opening }}</p>
        @endif

        @foreach (array_keys(\App\Models\DigestEdition::SECTIONS) as $kind)
            @php($section = $edition->section($kind))
            @continue($section === null)
            <section class="dg-section dg-section--{{ $kind }}" @if (filled($section->heading)) aria-labelledby="dg-{{ $kind }}" @endif>
                @if (filled($section->heading))<h2 id="dg-{{ $kind }}">{{ $section->heading }}</h2>@endif
                @if (filled($section->body))
                    @foreach (preg_split('/\R{2,}/', (string) $section->body) as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                @endif
                @if (filled($section->link_url))
                    <p><a @class(['ix-btn ix-btn--primary' => $kind === 'action']) href="{{ $section->trackedUrl('web', $edition->slug) }}">{{ $section->link_label ?: 'Read more on InfoDot' }}</a></p>
                @endif
                @if (filled($section->source_url))
                    <p class="dg-source">Source: <a href="{{ $section->source_url }}" rel="noopener">{{ $section->source_name ?: parse_url($section->source_url, PHP_URL_HOST) }}</a></p>
                @endif
            </section>
        @endforeach
    </article>
</x-public-layout>
