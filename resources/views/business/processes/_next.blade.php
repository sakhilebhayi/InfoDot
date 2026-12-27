{{-- Business navigation N3: what usually follows the process this run finished. $next is NextProcesses::after(). --}}
<section class="ix-vgap ix-u-mb-24" aria-labelledby="next-h">
    <h2 class="ix-procsec" id="next-h">What comes next</h2>
    @if ($next->isEmpty())
        <p>What usually follows this process is already in place, or set aside, in {{ $team->name }}.</p>
    @else
        <ul class="ix-proctpl__sources">
            @foreach ($next as $template)
                @php $link = $template->getRelation('link'); @endphp
                <li>
                    <a href="{{ route('business.processes.template', [$team, $template]) }}">{{ $template->title }}</a>
                    @if ($link->why)<div>{{ $link->why }}</div>@endif
                    @if ($link->requirement === \App\Models\ContentLink::LAW)
                        <div class="ix-hint">Required by law where it applies to you. <a href="{{ $link->source_url }}" rel="noopener">Read the official source</a></div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
