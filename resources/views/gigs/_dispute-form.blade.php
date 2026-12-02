<details class="ix-gig__report">
    <summary>{{ $who === 'business' ? 'The work is not what was asked for' : 'The business keeps asking for more than the brief' }}</summary>
    <form class="ix-form" method="post" action="{{ route('gigs.dispute', $gig) }}">
        @csrf
        <div class="ix-field">
            <label class="ix-label" for="reason-{{ $who }}">Ask a moderator to review</label>
            <textarea class="ix-textarea" id="reason-{{ $who }}" name="reason" rows="4" maxlength="3000" required></textarea>
            <p class="ix-hint">Say what was asked for and what is wrong. The payment stays held until a moderator decides how it is shared.</p>
        </div>
        <div class="ix-actions"><button class="ix-btn" type="submit">Open a review</button></div>
    </form>
</details>
