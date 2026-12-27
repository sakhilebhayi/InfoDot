@php
    $fm = fn (int $minor, string $currency) => \App\Services\Licensing\SeatLedger::formatMoney($minor, $currency);
    $day = fn ($d) => $d === null ? null : \Illuminate\Support\Carbon::parse($d)->timezone(config('app.timezone'))->format('j M Y');
    $statusWords = ['active' => 'Active', 'trial' => 'Trial', 'payment_required' => 'Payment needed', 'pending' => 'Starting'];
    $sourceWords = ['free' => 'No charge', 'unpriced_free' => 'No charge', 'included' => 'Included', 'complimentary' => 'Complimentary', 'trial' => 'Trial', 'paid' => 'Paid', 'enterprise' => 'Enterprise agreement'];
    $paymentWords = ['paid' => null, 'refunded' => 'Refunded', 'partially_refunded' => 'Partly refunded'];
@endphp
<x-app-layout :title="'Billing: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Billing for {{ $team->name }}</h1>
            <p class="ix-lede">What {{ $team->name }} has, what it uses and what it has paid. This page only shows; it never takes a payment.</p>
        </div>
        <div class="ix-actions"><a class="ix-btn" href="{{ route('teams.show', $team) }}">Company settings</a></div>
    </div>

    @unless ($live)
        <p class="ix-alert" role="note" data-billing-preparation>Paid plans are not available yet. Nothing is charged: {{ $team->name }} uses its {{ $seats['included'] }} included {{ \Illuminate\Support\Str::plural('user', $seats['included']) }} and every platform it has switched on, and no card is asked for.</p>
    @endunless

    <section class="ix-vgap" aria-labelledby="bill-users-h">
        <h2 class="ix-procsec" id="bill-users-h">Users</h2>
        <x-progress.bar :label="__('Users in use')" :value="$seats['people']" :max="$seats['capacity']" :value-text="$seats['people'].' '.__('of').' '.$seats['capacity']"
            :tone="$seats['people'] >= $seats['capacity'] ? 'warn' : null" class="ix-seats__bar" />
        <dl class="ix-inboxstats" data-billing-users>
            <div><dt>Included</dt><dd>{{ $seats['included'] }}</dd></div>
            <div><dt>Paid licences</dt><dd>{{ $seats['purchased'] }}</dd></div>
            <div><dt>In use</dt><dd>{{ $seats['people'] }}</dd><dd class="ix-hint">of {{ $seats['capacity'] }}</dd></div>
            <div><dt>Available now</dt><dd>{{ $seats['available'] }}</dd>@if ($seats['reserved'] > 0)<dd class="ix-hint">{{ $seats['reserved'] }} held by invitations</dd>@endif</div>
        </dl>
        @if ($seats['grandfathered'])
            <p class="ix-hint">The people {{ $team->name }} has now stay without a licence until {{ $day($seats['grandfathered_until']) }}.</p>
        @endif
    </section>

    <section class="ix-vgap" aria-labelledby="bill-plan-h">
        <h2 class="ix-procsec" id="bill-plan-h">Paid licences</h2>
        @if ($purchases->isEmpty())
            <p class="ix-hint">None. {{ $team->name }} has no paid plan.</p>
        @else
            <div class="ix-tablewrap">
                <table class="ix-table" data-billing-purchases>
                    <thead><tr><th scope="col">Licences</th><th scope="col">Billed</th><th scope="col" class="num">Each period</th><th scope="col">Renews</th></tr></thead>
                    <tbody>
                        @foreach ($purchases as $b)
                            <tr>
                                <td>{{ $b->quantity }}</td>
                                <td>{{ $b->interval === 'year' ? 'Yearly' : 'Monthly' }}</td>
                                <td class="num">{{ $fm($b->total_minor, $b->currency) }}</td>
                                <td>@if ($b->status === \App\Models\LicenceBatch::GRACE)Payment failed; still counting until {{ $day($b->grace_until) }}@elseif ($b->cancelled_at)Ends {{ $day($b->period_end) }}, not renewing @else{{ $day($b->period_end) }}@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="ix-vgap" aria-labelledby="bill-platforms-h">
        <h2 class="ix-procsec" id="bill-platforms-h">Platform plans</h2>
        @if ($plans === [])
            <p class="ix-hint">Only the core platforms.</p>
        @else
            <div class="ix-tablewrap">
                <table class="ix-table" data-billing-plans>
                    <thead><tr><th scope="col">Platform</th><th scope="col">Plan</th><th scope="col">Status</th><th scope="col">Until</th></tr></thead>
                    <tbody>
                        @foreach ($plans as $p)
                            <tr>
                                <td>{{ $p['platform'] }}</td>
                                <td>{{ $p['plan'] ?? ($sourceWords[$p['source']] ?? 'No charge') }}</td>
                                <td>{{ $statusWords[$p['status']] ?? $p['status'] }}</td>
                                <td class="muted">{{ $p['status'] === 'trial' ? ($day($p['trial_ends']) ?? 'No end date') : ($day($p['period_ends']) ?? 'No end date') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="ix-vgap" aria-labelledby="bill-payments-h">
        <h2 class="ix-procsec" id="bill-payments-h">Payments and invoices</h2>
        @if ($finance['state'] === 'not_connected')
            <p class="ix-hint" data-billing-finance="not_connected">Payments are recorded in Dot.Finance, which is not connected to this page yet. No payments have been taken here.</p>
        @elseif ($finance['state'] === 'unavailable')
            <p class="ix-hint" data-billing-finance="unavailable">Payments could not be loaded from Dot.Finance just now. Nothing has changed; try again in a minute.</p>
        @elseif ($finance['payments'] === [])
            <p class="ix-hint" data-billing-finance="empty">No payments yet.</p>
        @else
            <div class="ix-tablewrap">
                <table class="ix-table" data-billing-payments>
                    <caption class="ix-hint">As recorded by Dot.Finance, newest first.</caption>
                    <thead><tr><th scope="col">Paid</th><th scope="col">For</th><th scope="col" class="num">Amount</th><th scope="col">Invoice</th></tr></thead>
                    <tbody>
                        @foreach ($finance['payments'] as $pay)
                            <tr>
                                <td>{{ $day($pay['paid_at']) }}</td>
                                <td>
                                    {{ $pay['quantity'] ? $pay['quantity'].' '.\Illuminate\Support\Str::plural('licence', $pay['quantity']) : 'Licences' }}@if ($pay['period_start'] && $pay['period_end']), {{ $day($pay['period_start']) }} to {{ $day($pay['period_end']) }}@endif
                                    @if ($pay['kind'] === 'renewal') <span class="ix-hint">renewal</span>@endif
                                </td>
                                <td class="num">
                                    {{ $fm($pay['amount_minor'], $pay['currency']) }}
                                    @if ($paymentWords[$pay['status']] ?? false)<span class="ix-chip">{{ $paymentWords[$pay['status']] }}@if ($pay['refunded_minor'] > 0) {{ $fm($pay['refunded_minor'], $pay['currency']) }}@endif</span>@endif
                                </td>
                                <td>{{ $pay['invoice']['number'] ?? 'Being issued' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-app-layout>
