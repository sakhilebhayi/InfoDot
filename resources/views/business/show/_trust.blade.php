                <section class="ix-biz__card" aria-labelledby="trust-h">
                    <h2 id="trust-h">InfoDot verification</h2>
                    @if ($standing?->isCurrent())
                        <div class="ix-trust__state"><span class="ix-chip ix-chip--done">Verified</span><span class="ix-hint">since {{ $standing->verified_at?->format('j M Y') }}, review due {{ $standing->expires_at?->format('M Y') }}</span></div>
                        <ul class="ix-trust__checks">
                            @foreach ($standing->checks ?? [] as $check)<li>{{ \App\Models\BusinessVerification::CHECKS[$check] ?? $check }}</li>@endforeach
                        </ul>
                        <p class="ix-trust__line">Everything else on this page is the business’s own description of itself.</p>
                    @elseif (in_array($standing?->status, [\App\Models\BusinessVerification::UNDER_REVIEW, \App\Models\BusinessVerification::SUSPENDED], true))
                        <div class="ix-trust__state"><span class="ix-chip ix-chip--open">Under review</span></div>
                        <p class="ix-trust__line">InfoDot is reviewing this business’s verification. Until that is done it is not shown as verified.</p>
                    @else
                        <div class="ix-trust__state"><span class="ix-chip">Not verified</span></div>
                        <p class="ix-trust__line">InfoDot has not verified this business. What it says here is its own description of itself.</p>
                    @endif
                    @if ($canEdit)
                        <p class="ix-trust__line"><a href="{{ route('business.verification', $team) }}">{{ $standing?->isCurrent() ? 'Verification details' : 'Verify this business' }}</a></p>
                        <p class="ix-trust__line"><a href="{{ route('business.standing', $team) }}">Standing and appeals</a></p>
                    @endif
                </section>
