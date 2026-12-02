<x-app-layout title="Earn with gigs">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Earn with gigs</h1>
            <p class="ix-lede">Two things before you apply: confirm your age and agree how gigs work. Taking part is free and always will be.</p>
        </div>
    </div>

    <div class="ix-settings__body">
        <section class="ix-settings__sec" aria-labelledby="terms-h">
            <h2 id="terms-h">How gigs work</h2>
            <ol class="ix-gig__terms">
                <li>Verified businesses post a task, a price and a due date. You apply with a short note.</li>
                <li>If you are chosen, the business pays first. The money is held by InfoDot's payment partner, not by the business and not by you.</li>
                <li>You do the work and hand it in on InfoDot. The business accepts it or asks for changes, at most {{ config('gigs.max_change_requests') }} times.</li>
                <li>When the work is accepted you are paid the whole posted price. If the business does not answer within {{ config('gigs.auto_release_days') }} days, you are paid anyway.</li>
                <li>If you disagree, a moderator on neither side decides how the held money is shared.</li>
                <li>You never pay to take part. InfoDot charges the business a {{ config('gigs.fee_percent') }}% fee on top of the price, never you.</li>
                <li>Never pay anyone, or accept payment, outside InfoDot for a gig found here. Report anyone who asks.</li>
                <li>Gigs are not a promise of work or income. You are responsible for declaring what you earn to SARS.</li>
            </ol>
        </section>

        <section class="ix-settings__sec" aria-labelledby="confirm-h">
            <h2 id="confirm-h">Confirm</h2>
            @if ($profile && $profile->acceptedCurrentTerms())
                <p><span class="ix-chip ix-chip--done">You are set up</span> You confirmed on {{ $profile->terms_accepted_at->format('j M Y') }}.</p>
                <p><a class="ix-btn ix-btn--primary" href="{{ route('gigs.index') }}">Find a gig</a> <a class="ix-btn ix-btn--ghost" href="{{ route('gigs.payout') }}">{{ $profile->canBePaid() ? 'Change where you are paid' : 'Add where you are paid' }}</a></p>
            @else
                <form class="ix-form" method="post" action="{{ route('gigs.earner.store') }}">
                    @csrf
                    <x-form.checkbox name="adult" label="I am {{ config('gigs.minimum_age') }} or over" hint="The gig board is for adults. We do not ask for your ID; we rely on your word." />
                    @error('adult')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                    <x-form.checkbox name="terms" label="I have read how gigs work and agree" />
                    @error('terms')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                    <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Start earning</button></div>
                </form>
            @endif
            <p class="ix-hint">We keep only the date you confirmed and which version of these terms you agreed to. <a href="{{ route('gigs.export') }}">Download your gig data</a>.</p>
        </section>
    </div>
</x-app-layout>
