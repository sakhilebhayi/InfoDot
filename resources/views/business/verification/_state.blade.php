    <section class="ix-vstate" aria-labelledby="vstate-h">
        <span class="ix-vstate__mark {{ $toneClass }}" aria-hidden="true">{{ $mark }}</span>
        <div>
            <h2 id="vstate-h">{{ $headline }}</h2>
            <p>{{ $explain }}</p>
        </div>
        @if ($extraCheck)
            <p class="ix-vstate__msg"><b>An extra check applies</b>Details on this account match another business that InfoDot has verified. That is often innocent — a branch, a franchise, a shared group brand. If you are related, ask that business to confirm the link under Linked businesses; otherwise a reviewer looks at both before this business can be verified.</p>
        @endif
        @if ($focus?->message_to_applicant && in_array($state, [\App\Models\BusinessVerification::INFO_REQUIRED, \App\Models\BusinessVerification::REJECTED, \App\Models\BusinessVerification::SUSPENDED, \App\Models\BusinessVerification::REVOKED], true))
            <p class="ix-vstate__msg"><b>From the InfoDot reviewer</b>{{ $focus->message_to_applicant }}</p>
        @endif
    </section>
