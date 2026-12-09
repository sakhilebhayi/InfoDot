<x-app-layout title="Billing">
    @php
        $seats = $billing['seats'];
        $day = fn ($d) => $d?->timezone(config('app.timezone'))->format('j M Y');
        $money = fn (?int $minor, ?string $currency) => $minor === null || blank($currency) ? null : \App\Support\Money::format($minor, $currency);
        $paidCount = $billing['paid_licences']->sum('quantity');
        $states = [
            'active' => ['Active', 'done'], 'trial' => ['Trial', 'info'], 'pending' => ['Waiting for payment', 'open'], 'payment_required' => ['Payment needed', 'open'],
            'suspended' => ['Suspended', 'open'], 'expired' => ['Ended', ''], 'cancelled' => ['Cancelled', ''],
        ];
        $events = ['paid' => 'Paid', 'renewed' => 'Renewed', 'payment_failed' => 'Payment failed', 'refunded' => 'Refunded', 'cancelled' => 'Cancelled'];
    @endphp

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Billing</h1>
            <p class="ix-lede">What {{ $team->name }} has and what it has paid for.</p>
        </div>
        <div class="ix-vbtns">
            <a href="{{ route('teams.show', $team->id) }}#seats" class="ix-btn ix-btn--ghost">
                <span class="material-symbols-rounded" aria-hidden="true">group</span>Licences
            </a>
        </div>
    </div>

    @unless ($billing['selling'])
        <p class="ix-alert ix-vgap" role="status" data-billing-notice>Paid plans are not on sale yet. Nothing is charged, and everything that is free stays free.</p>
    @endunless

    <section class="ix-panel ix-vgap" aria-labelledby="bill-plan">
        <div class="ix-panel__head"><h2 id="bill-plan">Plan</h2></div>
        <div class="ix-panel__body">
            <dl class="ix-biz__facts" data-billing-plan>
                <div><dt>Plan</dt><dd>{{ $paidCount > 0 ? 'Free places, with '.$paidCount.' paid '.($paidCount === 1 ? 'licence' : 'licences') : 'Free' }}</dd></div>
                <div><dt>Licences in use</dt><dd>{{ $seats['people'] }} of {{ $seats['capacity'] }}</dd></div>
                <div><dt>Free places</dt><dd>{{ $seats['included'] }}</dd></div>
                <div><dt>Paid licences</dt><dd>{{ $seats['purchased'] }}</dd></div>
                <div><dt>Next renewal</dt><dd>{{ $billing['next_renewal'] ? $day($billing['next_renewal']) : 'Nothing renews' }}</dd></div>
            </dl>
            @if ($seats['over_by'] > 0)
                <p class="ix-hint">The company has {{ $seats['over_by'] }} more {{ $seats['over_by'] === 1 ? 'person' : 'people' }} than licences. Nobody is removed; nobody new can join until there is room.</p>
            @endif
        </div>
    </section>

    @if ($billing['paid_licences']->isNotEmpty())
        <section class="ix-panel ix-panel--clip ix-vgap" aria-labelledby="bill-licences">
            <div class="ix-panel__head"><h2 id="bill-licences">Paid licences</h2></div>
            <div class="ix-tablewrap">
                <table class="ix-table">
                    <thead><tr><th scope="col">Licences</th><th scope="col">Billed</th><th scope="col" class="num">Amount</th><th scope="col">Renews or ends</th></tr></thead>
                    <tbody>
                        @foreach ($billing['paid_licences'] as $batch)
                            <tr data-billing-batch="{{ $batch->uuid }}">
                                <td class="title">{{ $batch->quantity }} {{ $batch->quantity === 1 ? 'licence' : 'licences' }}</td>
                                <td data-label="Billed">{{ $batch->interval === 'year' ? 'Yearly' : 'Monthly' }}</td>
                                <td class="num" data-label="Amount">{{ $money($batch->total_minor, $batch->currency) }}</td>
                                <td class="muted" data-label="Renews or ends">{{ $batch->cancelled_at || $batch->status === 'grace' ? 'Ends' : 'Renews' }} {{ $day($batch->status === 'grace' ? $batch->grace_until : $batch->period_end) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="ix-panel ix-panel--clip ix-vgap" aria-labelledby="bill-platforms">
        <div class="ix-panel__head"><h2 id="bill-platforms">Platforms on a plan</h2></div>
        @if ($billing['plans']->isEmpty())
            <p class="ix-hint ix-panel__body" data-billing-no-plans>No platform is on a paid plan or a trial. The platforms the company uses are free.</p>
        @else
            <div class="ix-tablewrap">
                <table class="ix-table">
                    <thead><tr><th scope="col">Platform</th><th scope="col">Plan</th><th scope="col">State</th><th scope="col">Renews or ends</th></tr></thead>
                    <tbody>
                        @foreach ($billing['plans'] as $row)
                            @php([$label, $tone] = $states[$row['status']] ?? [ucfirst(str_replace('_', ' ', $row['status'])), ''])
                            <tr>
                                <td class="title">{{ $row['name'] }}</td>
                                <td data-label="Plan">{{ $row['plan'] ?? ($row['source'] === 'complimentary' ? 'Given free' : '') }}</td>
                                <td data-label="State"><span class="ix-chip {{ $tone ? 'ix-chip--'.$tone : '' }}">{{ $label }}</span></td>
                                <td class="muted" data-label="Renews or ends">@if ($row['renews'])Renews {{ $day($row['renews']) }}@elseif ($row['ends'])Ends {{ $day($row['ends']) }}@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="ix-panel ix-panel--clip ix-vgap" aria-labelledby="bill-payments" data-billing-payments>
        <div class="ix-panel__head"><h2 id="bill-payments">Payments</h2></div>
        @if ($billing['payments']->isEmpty())
            <p class="ix-hint ix-panel__body">No payments yet. Each payment Dot.Finance confirms is listed here.</p>
        @else
            <div class="ix-tablewrap">
                <table class="ix-table">
                    <thead><tr><th scope="col">When</th><th scope="col">For</th><th scope="col">What happened</th><th scope="col" class="num">Amount</th><th scope="col">Reference</th></tr></thead>
                    <tbody>
                        @foreach ($billing['payments'] as $payment)
                            <tr>
                                <td class="muted"><time datetime="{{ $payment['at']?->toIso8601String() }}">{{ $day($payment['at']) }}</time></td>
                                <td class="title" data-label="For">{{ $payment['for'] }}</td>
                                <td data-label="What happened">{{ $events[$payment['event']] ?? ucfirst(str_replace('_', ' ', $payment['event'])) }}</td>
                                <td class="num" data-label="Amount">{{ $money($payment['amount_minor'], $payment['currency']) }}</td>
                                <td data-label="Reference">@if ($payment['reference'])<span class="ix-ref">{{ $payment['reference'] }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-app-layout>
