<x-app-layout title="Confirmed payments">
    @include('admin.platforms._tabs', ['current' => 'payments'])

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Confirmed payments</h1>
            <p class="ix-lede">Only what Dot.Finance has confirmed with a signed message is listed and counted here. Nothing on this page is an estimate, and nothing in InfoDot can add to it.</p>
        </div>
    </div>

    <p class="ix-hint" data-money-mode>@if ($live)InfoDot is live: payments confirmed from now on count as money received.@else InfoDot is not live, so no real checkout can start. Any payment confirmed now is a test payment: it is listed and marked, and never counted as money received.@endif</p>

    <section class="ix-panel ix-vgap" aria-labelledby="attention-h" data-money-attention>
        <div class="ix-panel__head"><h2 id="attention-h">Needs attention</h2></div>
        <div class="ix-panel__body">
            <dl class="ix-biz__facts">
                <div><dt>Licence purchases in grace now</dt><dd>{{ $inGrace->count() }}</dd></div>
                <div><dt>Companies over their licences, in grace</dt><dd>{{ $shortfalls }}</dd></div>
                <div><dt>Failed payments, last 30 days</dt><dd>{{ $lastThirty['payment_failed'] ?? 0 }}</dd></div>
                <div><dt>Refunds, last 30 days</dt><dd>{{ $lastThirty['refunded'] ?? 0 }}</dd></div>
                <div><dt>Cancellations, last 30 days</dt><dd>{{ $lastThirty['cancelled'] ?? 0 }}</dd></div>
            </dl>
            @if ($inGrace->isNotEmpty())
                <div class="ix-tablewrap ix-vgap">
                    <table class="ix-table ix-adm__table">
                        <thead><tr><th scope="col">Company</th><th scope="col">Why</th><th scope="col" class="num">Licences</th><th scope="col">Grace ends</th></tr></thead>
                        <tbody>
                            @foreach ($inGrace as $b)
                                <tr>
                                    <td class="title" data-label="Company">{{ $b->team?->name ?? 'A deleted company' }}</td>
                                    <td data-label="Why">{{ $b->status === 'refunded' ? 'Refunded' : 'Payment not received' }}</td>
                                    <td class="num" data-label="Licences">{{ $b->quantity }}</td>
                                    <td class="muted" data-label="Grace ends"><time datetime="{{ $b->grace_until?->toIso8601String() }}">{{ $b->grace_until?->format('j M Y') }}</time></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    <section class="ix-panel ix-vgap" aria-labelledby="health-h" data-money-health>
        <div class="ix-panel__head"><h2 id="health-h">Messages from Dot.Finance</h2></div>
        <div class="ix-panel__body">
            <dl class="ix-biz__facts">
                <div><dt>Last payment event received</dt><dd>@if ($health['last'])<time datetime="{{ \Illuminate\Support\Carbon::parse($health['last'])->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($health['last'])->format('j M Y, H:i') }}</time>@else None yet @endif</dd></div>
                <div><dt>Applied, last 30 days</dt><dd>{{ $health['applied'] }}</dd></div>
                <div><dt>Ignored as older or changing nothing, last 30 days</dt><dd>{{ $health['ignored'] }}</dd></div>
                <div><dt>Refused, last 30 days</dt><dd>{{ $health['refused'] }}</dd></div>
            </dl>
            @if ($refusals->isNotEmpty())
                <div class="ix-tablewrap ix-vgap">
                    <table class="ix-table ix-adm__table">
                        <thead><tr><th scope="col">When</th><th scope="col">Kind</th><th scope="col">Event</th><th scope="col">Why it was refused</th></tr></thead>
                        <tbody>
                            @foreach ($refusals as $r)
                                <tr>
                                    <td class="muted"><time datetime="{{ $r->created_at?->toIso8601String() }}">{{ $r->created_at?->format('j M Y, H:i') }}</time></td>
                                    <td data-label="Kind">{{ $r->kind === 'licence' ? 'User licences' : 'Platform plan' }}</td>
                                    <td data-label="Event">{{ $r->type ? ucfirst(str_replace('_', ' ', $r->type)) : 'Unknown' }}</td>
                                    <td data-label="Why">{{ $r->reason }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <p class="ix-hint">Reconciling licences runs in Dot.Finance (its licences:reconcile command compares its records with InfoDot's and changes nothing). Its results stay in Dot.Finance and are not shown here.</p>
        </div>
    </section>

    @if ($confirmations->isEmpty())
        <section class="ix-panel" aria-label="Confirmed payments">
            <p class="ix-hint ix-panel__body">Dot.Finance has not confirmed any payment yet. Until it sends its first signed confirmation, no platform can be paid for and this page stays empty.</p>
        </section>
    @else
        <section class="ix-panel" aria-labelledby="total-h">
            <div class="ix-panel__head"><h2 id="total-h">Received, by currency</h2></div>
            <div class="ix-panel__body">
                <dl class="ix-biz__facts">
                    @forelse ($received as $line)
                        <div><dt>{{ $line->currency }}</dt><dd><strong>{{ \App\Support\Money::format((int) $line->total, $line->currency) }}</strong> in {{ $line->n }} {{ (int) $line->n === 1 ? 'payment' : 'payments' }}@if (($refunded[$line->currency] ?? 0) > 0), of which {{ \App\Support\Money::format((int) $refunded[$line->currency], $line->currency) }} was refunded @endif</dd></div>
                    @empty
                        <div><dt>Received</dt><dd>Nothing yet. The events below are test payments, failures, refunds or cancellations.</dd></div>
                    @endforelse
                    @if ($tests > 0)
                        <div><dt>Test payments</dt><dd>{{ $tests }} {{ $tests === 1 ? 'event' : 'events' }}, marked Test below and not counted</dd></div>
                    @endif
                </dl>
            </div>
        </section>

        <section class="ix-panel ix-panel--clip ix-vgap" aria-label="Confirmed events">
            <div class="ix-tablewrap">
                <table class="ix-table ix-adm__table">
                    <thead><tr><th scope="col">When</th><th scope="col">Event</th><th scope="col">Company</th><th scope="col">Platform</th><th scope="col">Plan</th><th scope="col" class="num">Amount</th><th scope="col">Paid to</th><th scope="col">Reference</th><th scope="col">Result</th></tr></thead>
                    <tbody>
                        @foreach ($confirmations as $c)
                            <tr>
                                <td class="muted"><time datetime="{{ $c->occurred_at?->toIso8601String() }}">{{ $c->occurred_at?->format('j M Y, H:i') }}</time></td>
                                <td class="title">{{ ucfirst(str_replace('_', ' ', $c->event)) }}@if ($c->test_mode) <span class="ix-chip" data-money-test>Test</span>@endif</td>
                                <td data-label="Company">@if ($c->team) @if ($c->platform_key === \App\Services\Licensing\LicenceBatchEvents::LEDGER_KEY) <span class="title">{{ $c->team->name }}</span> @else <a class="title" href="{{ route('admin.platforms.company', ['team' => $c->team, 'platform' => $c->platform_key]) }}">{{ $c->team->name }}</a> @endif @endif</td>
                                <td data-label="Platform">{{ $c->platform_key }}</td>
                                <td class="muted" data-label="Plan">{{ $c->plan?->name ?? 'None named' }}</td>
                                <td class="num" data-label="Amount">{{ $c->amount_minor === null ? '' : \App\Support\Money::format($c->amount_minor, $c->currency) }}</td>
                                <td class="muted" data-label="Paid to">{{ $c->period_ends_at?->format('j M Y') ?? '' }}</td>
                                <td data-label="Reference"><span class="ix-ref">{{ $c->reference }}</span></td>
                                <td>@if ($c->outcome === 'applied')<span class="ix-chip ix-chip--done">Applied</span>@else<span class="ix-chip">Ignored: older than one already applied, or nothing to change</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @include('partials.pager', ['pager' => $confirmations, 'label' => 'Confirmed payments'])
    @endif
</x-app-layout>
