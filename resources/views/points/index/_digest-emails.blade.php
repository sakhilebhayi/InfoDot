    <section class="ix-pts__section ix-pts__pref" id="digest-emails" aria-labelledby="pts-digest">
        <h2 id="pts-digest">Summary emails</h2>
        @if (session('digest_notice'))
            <p class="ix-pts__muted" role="status">{{ session('digest_notice') }}</p>
        @endif
        <form method="POST" action="{{ route('points.digest-emails') }}">
            @csrf
            <fieldset class="ix-pts__choices" aria-describedby="pts-digest-hint pts-digest-state">
                <legend>Would you like a short summary of the points you earn?</legend>
                <label class="ix-pts__check" for="pts-digest-off">
                    <input type="radio" id="pts-digest-off" name="points_digest" value="off" @checked($digestChoice === 'off')>
                    <span>No, do not send me summaries</span>
                </label>
                <label class="ix-pts__check" for="pts-digest-week">
                    <input type="radio" id="pts-digest-week" name="points_digest" value="week" @checked($digestChoice === 'week')>
                    <span>Yes, on Mondays, for the week before</span>
                </label>
                <label class="ix-pts__check" for="pts-digest-month">
                    <input type="radio" id="pts-digest-month" name="points_digest" value="month" @checked($digestChoice === 'month')>
                    <span>Yes, on the 1st, for the month before</span>
                </label>
            </fieldset>
            <p class="ix-hint" id="pts-digest-hint">One plain email with what you earned and what for, your balance, and any points about to lapse. It is sent only for a period in which you earned points, and never unless you choose it here.</p>
            @error('points_digest')
                <p class="ix-error" role="alert">Choose one of the three options, then save.</p>
            @enderror
            <p class="ix-pts__muted" id="pts-digest-state">Right now this is <strong>{{ ['off' => 'off', 'week' => 'weekly', 'month' => 'monthly'][$digestChoice] ?? 'off' }}</strong>.</p>
            <button type="submit" class="ix-btn">Save</button>
        </form>
    </section>
