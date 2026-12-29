{{-- Business Operating System R5: what waits for this person's decision, from InfoDot and the Dot platforms. Each row opens the page that decides. --}}
<x-app-layout :title="'Decisions: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Decisions</h1>
            <p class="ix-procstate">What is waiting for your answer. Open a row to read it and decide there.</p>
        </div>
    </div>

    <div class="ix-procpage ix-deptpage">
        <div class="ix-procpage__main ix-depts">
            <section aria-labelledby="waiting-h">
                <h2 class="ix-procsec" id="waiting-h">Waiting for you <span class="ix-count">{{ $waiting->count() }}</span></h2>
                @if ($waiting->isEmpty())
                    <p class="ix-hint">Nothing listed here is waiting for your decision.</p>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table" data-decisions>
                            <thead><tr><th scope="col">What</th><th scope="col">Where</th><th scope="col">Asked</th><th scope="col">Date</th></tr></thead>
                            <tbody>
                                @foreach ($waiting as $row)
                                    <tr>
                                        <td><a class="title" href="{{ $row['url'] }}">{{ $row['title'] }}</a><p class="sub">{{ $row['what'] }}</p></td>
                                        <td class="muted" data-label="Where">{{ $row['name'] }}</td>
                                        <td class="muted" data-label="Asked">{{ $row['since']?->format('j M Y') ?? 'Its turn has come' }}</td>
                                        <td data-label="Date">
                                            @if ($row['by'] === null)<span class="muted">None</span>
                                            @elseif ($row['by']->lt(\App\Support\Processes\Rhythm::today()))<span class="ix-chip ix-chip--open">{{ $row['by']->format('j M Y') }}, passed</span>
                                            @elseif ($row['by']->isSameDay(\App\Support\Processes\Rhythm::today()))<span class="ix-chip ix-chip--info">Today</span>
                                            @else{{ $row['by']->format('j M Y') }}@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($more !== [])
                    <ul class="ix-decide-more" data-decisions-more>
                        @foreach ($more as $m)
                            <li><a href="{{ $m['url'] }}">{{ $m['name'] }}</a> counts {{ $m['count'] }} waiting in the whole business. Some may be with other people.</li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($asked->isNotEmpty())
                <section aria-labelledby="asked-h">
                    <h2 class="ix-procsec" id="asked-h">You asked for <span class="ix-count">{{ $asked->count() }}</span></h2>
                    <div class="ix-tablewrap">
                        <table class="ix-table" data-decisions-asked>
                            <thead><tr><th scope="col">What</th><th scope="col">With</th><th scope="col">Asked</th></tr></thead>
                            <tbody>
                                @foreach ($asked as $row)
                                    <tr>
                                        <td><a class="title" href="{{ $row['url'] }}">{{ $row['title'] }}</a><p class="sub">{{ $row['what'] }}</p></td>
                                        <td class="muted" data-label="With">The owner or an administrator</td>
                                        <td class="muted" data-label="Asked">{{ $row['since']?->format('j M Y') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        <aside class="ix-procpage__side ix-depts" aria-label="Who decides, and where the list comes from">
            <section aria-labelledby="who-h">
                <h2 class="ix-procsec" id="who-h">Who decides what</h2>
                <ul class="ix-prochistory ix-decide-who" data-decisions-who>
                    <li><span>Processes and sign-offs</span><span class="ix-hint">{{ $deciders->map(fn ($u) => $u->id === $me->id ? $u->name.' (you)' : $u->name)->join(', ', ' or ') }}</span></li>
                    @if ($bookings)<li><span>Appointment requests</span><span class="ix-hint">The owner, administrators and managers, or the person the appointment is with</span></li>@endif
                    <li><span>Work on a Dot platform</span><span class="ix-hint">The people that platform allows</span></li>
                    @if ($limits !== null)<li><a href="{{ $limits }}">Spending limits</a><span class="ix-hint">Set and checked in Dot.Finance: who approves, and from which amount</span></li>@endif
                </ul>
            </section>

            @if ($quiet !== [] || $tasks || $forms)
                <section aria-labelledby="gaps-h">
                    <h2 class="ix-procsec" id="gaps-h">What may be missing</h2>
                    <ul class="ix-prochistory" data-decisions-gaps>
                        @foreach ($quiet as $q)
                            <li><span>{{ $q['name'] }}</span><span class="ix-hint">Last reported {{ $q['at']->format('j M Y, H:i') }}</span></li>
                        @endforeach
                        @if ($tasks)<li><span>Dot.Tasks</span><span class="ix-hint">Approvals asked for on a task are not sent here yet. Look for them in Dot.Tasks.</span></li>@endif
                        @if ($forms)<li><span>Dot.Forms</span><span class="ix-hint">Forms waiting for your approval are in your In tray and in Dot.Forms, not in this list yet.</span></li>@endif
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</x-app-layout>
