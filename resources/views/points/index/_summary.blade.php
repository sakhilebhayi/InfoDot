        <div class="ix-pts__top">
            <section class="ix-pts__box" aria-labelledby="pts-balance">
                <h2 id="pts-balance">Your balance</h2>
                @if ($summaryDown)
                    <p class="ix-pts__muted">Your balance is unavailable right now. It is not lost.</p>
                @else
                    <p class="ix-pts__balance"><span class="ix-stencil-num">{{ number_format($summary['balance']) }}</span> <span>points you can redeem</span></p>
                    @isset($summary['total_earned'])
                        <p class="ix-pts__muted">{{ number_format($summary['total_earned']) }} earned in total.</p>
                    @endisset
                @endif
            </section>

            <section class="ix-pts__box" aria-labelledby="pts-expiry">
                <h2 id="pts-expiry">About to lapse</h2>
                @if ($summaryDown)
                    <p class="ix-pts__muted">Expiry dates are unavailable right now.</p>
                @else
                    @php($soon = $summary['expiring_soon'] ?? null)
                    @if (! empty($soon['points']))
                        <p class="ix-pts__warn"><strong>{{ number_format($soon['points']) }} points</strong> lapse within 30 days{{ ! empty($soon['first_at']) ? ', the first of them on '.$date($soon['first_at']) : '' }}.</p>
                    @endif
                    @if (! empty($summary['next_expiry']))
                        <p>
                            @if (! empty($summary['next_expiry_points']))
                                Next to lapse: <strong>{{ number_format($summary['next_expiry_points']) }} points</strong> on {{ $date($summary['next_expiry']) }}.
                            @else
                                Next points lapse on {{ $date($summary['next_expiry']) }}.
                            @endif
                        </p>
                    @elseif (empty($soon['points']))
                        <p class="ix-pts__muted">You hold no points that can lapse.</p>
                    @endif
                    <p class="ix-pts__muted">Points are spent oldest first, so the ones closest to lapsing go first.</p>
                @endif
            </section>
        </div>
