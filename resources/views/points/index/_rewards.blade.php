        <section class="ix-pts__section" aria-labelledby="pts-rewards">
            <h2 id="pts-rewards">Rewards</h2>
            @if ($catalogueDown)
                <p class="ix-pts__muted">The reward catalogue is unavailable right now. Try again in a few minutes.</p>
            @elseif ($catalogue === [])
                <p class="ix-pts__muted">There is nothing to redeem yet. Rewards appear here when they are set up.</p>
            @else
                @foreach ($catalogue as $kind => $entries)
                    <div class="ix-pts__kind" role="group" aria-labelledby="pts-kind-{{ $kind }}">
                        <h3 id="pts-kind-{{ $kind }}">{{ \App\Services\Points\Reward::kindLabel($kind) }}</h3>
                        <ul class="ix-pts__list">
                            @foreach ($entries as $entry)
                                @php($reward = $entry['reward'])
                                <li class="ix-pts__item">
                                    <div class="ix-pts__what">
                                        <h4>{{ $reward->name }}</h4>
                                        @if ($reward->description)
                                            <p>{{ $reward->description }}</p>
                                        @endif
                                        <p class="ix-pts__meta">
                                            <span class="ix-pts__cost">{{ number_format($reward->costPoints) }} points</span>
                                            @if (! $reward->available)
                                                <span class="ix-pts__tag">Unavailable right now</span>
                                            @elseif ($balance !== null && $balance < $reward->costPoints)
                                                <span class="ix-pts__tag">You need {{ number_format($reward->costPoints - $balance) }} more</span>
                                            @else
                                                <span class="ix-pts__tag ix-pts__tag--ok">Available</span>
                                            @endif
                                        </p>
                                    </div>

                                    @if ($entry['token'])
                                        <details class="ix-pts__redeem">
                                            <summary class="ix-btn ix-btn--primary">Redeem<span class="ix-sr"> {{ $reward->name }}</span></summary>
                                            <form method="POST" action="{{ route('points.redeem') }}" class="ix-pts__confirm" x-data="{ busy: false }" x-on:submit="busy = true">
                                                @csrf
                                                <input type="hidden" name="ticket" value="{{ $entry['token'] }}">
                                                <h5>Confirm this redemption</h5>
                                                <dl>
                                                    <div><dt>You spend</dt><dd>{{ number_format($reward->costPoints) }} points</dd></div>
                                                    @if ($balance !== null)
                                                        <div><dt>Balance after</dt><dd>{{ number_format($balance - $reward->costPoints) }} points</dd></div>
                                                    @endif
                                                    <div><dt>You get</dt><dd>{{ $reward->name }}. {{ \App\Services\Points\Reward::kindOutcome($reward->kind) }}</dd></div>
                                                </dl>
                                                <p>An operator fulfils it, so it may take time. If it fails or is cancelled, the points come back.</p>
                                                @if ($entry['unconfirmed'])
                                                    <p class="ix-pts__warn">An earlier request for this reward could not be confirmed. Check Your redemptions first. If you confirm again, nothing is spent twice.</p>
                                                @endif
                                                <button type="submit" class="ix-btn ix-btn--primary" x-bind:disabled="busy">Confirm: spend {{ number_format($reward->costPoints) }} points</button>
                                            </form>
                                        </details>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            @endif
        </section>
