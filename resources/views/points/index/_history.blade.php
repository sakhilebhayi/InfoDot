        <section class="ix-pts__section" aria-labelledby="pts-history">
            <h2 id="pts-history">Your redemptions</h2>
            @if ($historyDown)
                <p class="ix-pts__muted">Your redemptions are unavailable right now. A request you have made is not lost; it will show here when the points service is back.</p>
            @elseif ($history === [])
                <p class="ix-pts__muted">You have not redeemed anything yet.</p>
            @else
                <div class="ix-tablewrap">
                    <table class="ix-table ix-pts__table">
                        <caption class="ix-sr">Your redemptions, newest first</caption>
                        <thead>
                            <tr>
                                <th scope="col">Requested</th>
                                <th scope="col">Reward</th>
                                <th scope="col">Points</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($history as $row)
                                <tr>
                                    <td data-label="Requested">{{ $row->requestedAt->format('j M Y') }}</td>
                                    <td data-label="Reward"><div>{{ $row->rewardName }}@if ($row->rewardKind)<small class="ix-pts__muted"> {{ \App\Services\Points\Reward::kindLabel($row->rewardKind) }}</small>@endif</div></td>
                                    <td data-label="Points">{{ number_format($row->pointsSpent) }}</td>
                                    <td data-label="Status"><div>
                                        <span class="ix-pts__status ix-pts__status--{{ $row->status }}">{{ \App\Services\Points\RedemptionRecord::statusLabel($row->status) }}</span>
                                        @if ($row->resolvedAt)<small class="ix-pts__muted"> {{ $row->resolvedAt->format('j M Y') }}</small>@endif
                                        @if ($row->message)<small class="ix-pts__note">{{ $row->message }}</small>@endif
                                    </div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
