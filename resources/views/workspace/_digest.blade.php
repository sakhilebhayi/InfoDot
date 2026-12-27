@if ($digestInvite ?? false)
    {{-- Business Growth Digest D2 (owner, 2026-12-15): the one time InfoDot asks an existing member. Either answer hides it. --}}
    <section class="ix-yd-box" aria-labelledby="yd-digest-h" data-digest-invite>
        <div class="ix-yd-box__head"><h2 id="yd-digest-h">Business Growth Digest</h2></div>
        <p class="ix-yd-box__note">Four short editions a week: planning for the week, a business problem solved, what is new on InfoDot and the next opportunity. By email and here. Stop it any time.</p>
        <form method="POST" action="{{ route('digest.answer') }}" class="ix-yd-digest">
            @csrf
            <button class="ix-btn ix-btn--primary" name="answer" value="yes">Yes, send it to me</button>
            <button class="ix-btn ix-btn--ghost" name="answer" value="no">No thanks</button>
        </form>
        <a class="ix-yd-box__more" href="{{ route('digest.index') }}">Read an edition first</a>
    </section>
@endif
