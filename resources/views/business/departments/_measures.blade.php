{{-- Business Operating System R4: how the department is doing. Counts are written "2 of 3", never as a percentage, and a figure that is not there says so. --}}
<section aria-labelledby="measures-h">
    <h2 class="ix-procsec" id="measures-h">How it is doing</h2>
    @if (collect($measures)->every(fn (array $m) => $m['now'] === null))
        <p class="ix-hint" data-department-measures-empty>Nothing to measure yet. Figures appear here once steps come due, a goal has a figure or a connected platform reports.</p>
    @else
    <div class="ix-tablewrap">
        <table class="ix-table ix-measures" data-department-measures>
            <thead><tr><th scope="col">Measure</th><th scope="col" class="num">Now</th><th scope="col">Before</th></tr></thead>
            <tbody>
                @foreach ($measures as $m)
                    <tr>
                        <td>
                            @if ($m['url'])<a class="title" href="{{ $m['url'] }}">{{ $m['name'] }}</a>@else<span class="title">{{ $m['name'] }}</span>@endif
                            <p class="sub">{{ $m['about'] }}@if ($m['as_of']) {{ $m['quiet'] ? 'Last reported' : 'Reported' }} {{ $m['as_of']->diffForHumans() }}.@endif</p>
                        </td>
                        <td class="num" data-label="Now">@if ($m['now'] === null)<span class="ix-hint">{{ $m['missing'] }}</span>@else{{ $m['now'] }}@if ($m['amount'])<span class="ix-measures__amount">{{ $m['amount'] }}</span>@endif @endif</td>
                        <td class="muted" data-label="Before">{{ $m['before'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    @if ($worthMeasuring !== [])
        <details class="ix-disclose ix-vgap" data-department-suggested>
            <summary>Worth measuring as a goal ({{ count($worthMeasuring) }})</summary>
            <ul class="ix-prochistory">
                @foreach ($worthMeasuring as $s)
                    <li><a href="{{ route('business.goals.create', [$team, 'department' => $s['department'], 'measure' => $s['key']]) }}" aria-label="Set a goal: {{ $s['title'] }}">{{ $s['title'] }}</a><span class="ix-hint">{{ $s['how'] }}</span></li>
                @endforeach
            </ul>
        </details>
    @endif
</section>
