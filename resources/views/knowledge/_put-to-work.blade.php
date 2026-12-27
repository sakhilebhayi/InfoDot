{{--
    Business navigation N1: what to do with an answer or a guide. $linked is LinkedContent's answer for this item. Shown only when the
    library names something, so a page never carries an empty box.
--}}
@php
    $processes = $linked['processes'] ?? collect();
    $guides = $linked['solutions'] ?? collect();
    $platforms = \App\Support\Knowledge\LinkedContent::platformLinks($linked['platforms'] ?? [], auth()->user());
@endphp
@if ($processes->isNotEmpty() || $guides->isNotEmpty() || $platforms !== [])
    <section class="ix-related" aria-labelledby="work-h">
        <h2 id="work-h">Put it to work</h2>
        <ul>
            @foreach ($guides as $guide)
                <li><a href="{{ route('solutions.view', ['id' => $guide->id]) }}">{{ $guide->solution_title }}</a><span class="ix-hint">Step by step guide</span></li>
            @endforeach
            @foreach ($processes as $process)
                <li><a href="{{ \App\Support\Knowledge\LinkedContent::processUrl($process, auth()->user()) }}">{{ $process->title }}</a><span class="ix-hint">Business process</span></li>
            @endforeach
            @foreach ($platforms as $platform)
                <li><a href="{{ $platform['url'] }}">{{ $platform['name'] }}</a><span class="ix-hint">{{ $platform['held'] ? 'Open it for your business' : 'See what it does' }}</span></li>
            @endforeach
        </ul>
    </section>
@endif
