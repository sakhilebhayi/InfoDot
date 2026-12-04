<x-public-layout :title="$a['title']" band="HELP" :crumb="$a['title']" :description="$a['summary']">
    <nav class="ix-crumbs" aria-label="Help"><a href="{{ route('help') }}">Help centre</a> <span aria-hidden="true">/</span> <span>{{ $category }}</span></nav>
    <article class="ix-helparticle">
        <h1 class="ix-h1">{{ $a['title'] }}</h1>
        <p class="ix-lede">{{ $a['summary'] }}</p>

        <ol class="ix-helpsteps">
            @foreach ($a['steps'] as $step)<li>{{ $step }}</li>@endforeach
        </ol>

        <aside class="ix-helpnote" aria-labelledby="not-fixed">
            <h2 id="not-fixed" class="ix-h3">Still stuck?</h2>
            <p>{{ $a['if_not'] }}</p>
            <p><a class="ix-btn ix-btn--primary" href="{{ route('contact', ['about' => $a['about']]) }}">Contact us about this</a></p>
        </aside>

        @if ($links !== [])
            <h2 class="ix-h3">Useful pages</h2>
            <ul class="ix-helplinks">@foreach ($links as $l)<li><a href="{{ $l['href'] }}">{{ $l['label'] }}</a></li>@endforeach</ul>
        @endif

        @if ($related->isNotEmpty())
            <h2 class="ix-h3">Related answers</h2>
            <ul class="ix-helplinks">@foreach ($related as $rs => $r)<li><a href="{{ route('help.article', $rs) }}">{{ $r['title'] }}</a></li>@endforeach</ul>
        @endif
    </article>
</x-public-layout>
