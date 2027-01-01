        <section class="ix-panel" aria-label="Overview">
            <div class="ix-panel__body">
                <dl class="ix-biz__facts">
                    <div><dt>Accounts</dt><dd><strong>{{ number_format($overview['accounts']) }}</strong> in all, {{ number_format($overview['new_accounts']) }} in the range shown</dd></div>
                    <div><dt>Email confirmed</dt><dd><strong>{{ number_format($overview['verified']) }}</strong></dd></div>
                    <div><dt>Businesses</dt><dd><strong>{{ number_format($overview['businesses']) }}</strong> in all, {{ number_format($overview['new_businesses']) }} in the range shown</dd></div>
                    <div><dt>People who opened a platform</dt><dd><strong>{{ number_format($overview['platform_openers']) }}</strong></dd></div>
                </dl>
            </div>
        </section>
        @if ($weekly)
            <section class="ix-panel ix-vgap" aria-labelledby="weekly-h">
                <div class="ix-panel__head"><h2 id="weekly-h">Last week, {{ $weekly['from']->format('j M') }} to {{ $weekly['to']->format('j M Y') }}</h2></div>
                <div class="ix-panel__body">
                    <p class="ix-hint">Monday to Sunday, South African time. Members only: the official InfoDot account and its own businesses are not counted, except in bookings. The same numbers are emailed to platform administrators every Monday.</p>
                    <div class="ix-tablewrap">
                        <table class="ix-table">
                            <thead><tr><th scope="col">Measure</th><th scope="col" class="num">Last week</th><th scope="col" class="num">Week before</th><th scope="col" class="num">In all</th></tr></thead>
                            <tbody>
                                @foreach ($weekly['rows'] as $row)
                                    <tr><td data-label="Measure">{{ $row['label'] }}</td><td class="num" data-label="Last week">{{ number_format($row['week']) }}</td><td class="num muted" data-label="Week before">{{ number_format($row['before']) }}</td><td class="num muted" data-label="In all">{{ number_format($row['total']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <dl class="ix-biz__facts">
                        @foreach ($weekly['retention'] as $window)
                            <div><dt>Came back {{ $window['days'] }} {{ \Illuminate\Support\Str::plural('day', $window['days']) }} or more after sign-up</dt><dd><strong>{{ $window['returned'] }}</strong> of {{ $window['cohort'] }}@if ($window['share'] !== null) ({{ $window['share'] }}%)@endif</dd></div>
                        @endforeach
                    </dl>
                </div>
            </section>
        @endif
        <section class="ix-panel ix-vgap" aria-label="Not yet measured">
            <div class="ix-panel__head"><h2>Not yet measured</h2></div>
            <div class="ix-panel__body">
                <dl class="ix-biz__facts">
                    @foreach ($unmeasured as $name => $why)
                        <div><dt>{{ $name }}</dt><dd>Not yet measured. {{ $why }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </section>
