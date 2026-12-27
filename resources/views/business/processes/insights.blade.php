<x-app-layout :title="'How processes run: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">How {{ $team->name }}’s processes run</h1>
            <p class="ix-lede">Worked out only from the runs your business has recorded: how long they take, which steps run late, get held up or are set aside. A process needs {{ $minimum }} finished runs before it shows any figures; the last {{ $window }} are counted.</p>
        </div>
    </div>

    @include('business.processes._tabs', ['here' => 'insights'])

    @if ($items === [])
        <div class="ix-empty ix-vgap">
            <h2>No approved processes yet</h2>
            <p>Once a process is approved and its runs are finished, how it runs shows here.</p>
        </div>
    @else
        @foreach ($items as $i)
            @php($p = $i['process'])
            <section class="ix-panel ix-vgap" aria-labelledby="ins-{{ $p->id }}-h" data-insights="{{ $p->uuid }}">
                <div class="ix-panel__head">
                    <h2 id="ins-{{ $p->id }}-h"><a href="{{ route('business.processes.show', [$team, $p]) }}">{{ $p->name }}</a></h2>
                </div>
                <div class="ix-panel__body">
                    @if (! $i['enough'])
                        <p class="ix-hint" data-not-enough>{{ $i['finished'] }} of {{ $minimum }} finished runs needed before there is enough to go on.@if ($i['open'] > 0) {{ $i['open'] }} {{ \Illuminate\Support\Str::plural('run', $i['open']) }} open now.@endif</p>
                    @else
                        <dl class="ix-inboxstats" aria-label="The last {{ $i['counted'] }} finished runs">
                            <div><dt>A run usually takes</dt><dd>{{ $insights->dayWords($i['median_days']) }}</dd>@if ($i['planned_days'] !== null)<dd class="ix-hint">{{ $insights->dayWords($i['planned_days']) }} planned in its step dates</dd>@endif</div>
                            <div><dt>Every step on time</dt><dd>{{ $i['on_time'] }} of {{ $i['counted'] }}</dd><dd class="ix-hint">finished runs counted</dd></div>
                            <div><dt>Cancelled</dt><dd>{{ $i['cancelled'] }}</dd><dd class="ix-hint">in the same period</dd></div>
                            <div @class(['is-alert' => $i['late_now'] > 0])><dt>Open now</dt><dd>{{ $i['open'] }}</dd>@if ($i['late_now'] > 0)<dd class="ix-hint">{{ $i['late_now'] }} {{ \Illuminate\Support\Str::plural('step', $i['late_now']) }} late</dd>@endif</div>
                        </dl>

                        @if ($i['suggestions'] !== [])
                            <h3 class="ix-jprog__sub">Worth a look</h3>
                            <ul class="ix-ws-list" data-suggestions>
                                @foreach ($i['suggestions'] as $s)
                                    <li>
                                        <span class="ix-ws-list__name">{{ $s['text'] }}</span>
                                        <span class="ix-ws-list__why">From
                                            @foreach ($s['runs'] as $r)
                                                <a href="{{ route('business.processes.run', [$team, $r]) }}">{{ $r->label ?: 'the run of '.$r->created_at->format('j M') }}</a>@if (! $loop->last), @endif
                                            @endforeach
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="ix-hint">Nothing stands out: no step is late, held up or set aside often enough to suggest a change.</p>
                        @endif

                        <div class="ix-tablewrap ix-vgap">
                            <table class="ix-table" data-step-table>
                                <caption class="ix-hint">Each step in the last {{ $i['counted'] }} finished runs.</caption>
                                <thead><tr><th scope="col">Step</th><th scope="col" class="num">Late</th><th scope="col" class="num">Held up</th><th scope="col" class="num">Set aside</th></tr></thead>
                                <tbody>
                                    @foreach ($i['steps'] as $s)
                                        <tr>
                                            <td>{{ $s['position'] }}. {{ $s['title'] }}</td>
                                            <td class="num">{{ $s['late'] }}</td>
                                            <td class="num">{{ $s['held'] }}</td>
                                            <td class="num">{{ $s['set_aside'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </section>
        @endforeach
    @endif
</x-app-layout>
