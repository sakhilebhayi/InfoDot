{{-- Digital office, B28: the In tray, a room beside the first department. Everything waiting for this person across every platform, most
     pressing first; each line opens the exact record on its platform, signed in and in this company. --}}
<section @class(['ix-yd-room', 'ix-yd-tray', 'is-'.$trayTone]) aria-labelledby="yd-tray-h" data-office-attention>
    <header class="ix-yd-plate ix-yd-plate--plat">
        <h2 id="yd-tray-h">In tray</h2>
        <span>{{ $office['attention_total'] === 0 ? 'Empty' : $office['attention_total'].', most pressing first' }}</span>
    </header>
    <div class="ix-yd-room__body">
        @if ($office['attention'] === [])
            <p class="ix-yd-none">Nothing urgent and nothing due. Overdue work, approvals and replies owed show here, from every Dot platform the business uses.</p>
        @else
            @foreach (array_chunk($office['attention'], \App\Services\Workspace\Office::ATTENTION) as $n => $chunk)
                @if ($n === 1)<details class="ix-yd-more"><summary>Show {{ count($office['attention']) - \App\Services\Workspace\Office::ATTENTION }} more</summary>@endif
                @if ($n <= 1)
                    <ol class="ix-yd-tray__list">
                        @foreach ($n === 0 ? $chunk : array_slice($office['attention'], \App\Services\Workspace\Office::ATTENTION) as $item)
                            <li @class(['is-critical' => $item['priority'] === 'critical', 'is-over' => $item['overdue']]) data-office-line="{{ $item['platform'] }}">
                                @include('office._logo', ['logo' => $item['logo'], 'class' => 'ix-yd-tray__logo'])
                                <div>
                                    <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                                    <span>{{ $item['what'] }}, in {{ $item['name'] }}</span>
                                    @include('office._when')
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
                @if ($n === 1)</details>@endif
            @endforeach
        @endif
        @if (app(\App\Services\Decisions\DecisionsFeature::class)->available())
            <p class="ix-yd-tray__all"><a href="{{ route('business.decisions', $team) }}">See the decisions waiting for you</a></p>
        @endif
    </div>
</section>
