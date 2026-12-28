@if ($termsNotice ?? null)
    {{-- New terms (owner, 2026-12-29): shown only after the person was emailed about them, until they close it. --}}
    <section class="ix-hs-told" aria-label="New terms" data-terms-notice>
        <p>We have updated our terms. They now say clearly that InfoDot gives general guidance, not professional advice. They apply to you from {{ $termsNotice->applies_on->format('j F Y') }}.</p>
        <div>
            <a class="ix-btn ix-btn--primary" href="{{ route('terms') }}">Read the new terms</a>
            <form method="POST" action="{{ route('terms.notice.close') }}">
                @csrf
                <button type="submit" class="ix-btn ix-btn--ghost">Close</button>
            </form>
        </div>
    </section>
@endif
