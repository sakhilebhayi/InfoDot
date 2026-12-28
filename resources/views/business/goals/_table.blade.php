{{-- Goals in a table: the target, the latest figure entered and how far it has moved towards the target. --}}
<div class="ix-tablewrap">
    <table class="ix-table">
        <thead><tr><th scope="col">Goal</th><th scope="col">Owner</th><th scope="col" class="num">Started at</th><th scope="col" class="num">Latest</th><th scope="col" class="num">Target</th><th scope="col">Due</th></tr></thead>
        <tbody>
            @foreach ($goals as $g)
                @php($latest = $g->latest())
                <tr>
                    <td>
                        <a class="title" href="{{ route('business.goals.show', [$team, $g]) }}">{{ $g->title }}</a>
                        <p class="sub">
                            {{ $g->unit }}
                            @if ($g->status === \App\Models\BusinessGoal::ACHIEVED) <span class="ix-chip ix-chip--done">Reached</span>
                            @elseif ($g->status === \App\Models\BusinessGoal::CLOSED) <span class="ix-chip">Closed</span>
                            @elseif ($g->due_on->lt(\App\Support\Processes\Rhythm::today())) <span class="ix-chip ix-chip--open">Past its date</span>
                            @endif
                        </p>
                    </td>
                    <td class="muted" data-label="Owner">{{ $g->owner?->name ?? 'Nobody yet' }}</td>
                    <td class="num" data-label="Started at">{{ \App\Models\BusinessGoal::figure($g->start_value) }}</td>
                    <td class="num" data-label="Latest">{{ $latest ? \App\Models\BusinessGoal::figure($latest->value) : 'None yet' }}</td>
                    <td class="num" data-label="Target">{{ \App\Models\BusinessGoal::figure($g->target_value) }}</td>
                    <td class="muted" data-label="Due">{{ $g->due_on->format('j M Y') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
