<x-app-layout title="Become a Dot partner">
    @php($money = fn (int $c) => \App\Models\Gig::money($c))
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Become a Dot partner</h1>
            <p class="ix-lede">Be the person in your area who gets businesses online. Help a business set up on InfoDot, and earn {{ config('earn.partners.commission_percent') }}% of what it pays for InfoDot licences for its first {{ config('earn.partners.months') }} months.</p>
        </div>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    @if (! $profile)
        <div class="ix-settings__body">
            <section class="ix-settings__sec" aria-labelledby="how-h">
                <h2 id="how-h">How it works</h2>
                <ol class="ix-gig__terms">
                    <li>Share your partner link with a business owner, or help them sign up and give them your partner code.</li>
                    <li>Help them set up: their business page, verification, and the InfoDot licences and Dot platforms they need.</li>
                    <li>When the business pays for licences, you earn {{ config('earn.partners.commission_percent') }}% of each payment for {{ config('earn.partners.months') }} months from its first payment.</li>
                    <li>Each share is held for {{ config('earn.partners.hold_days') }} days in case of a refund, then you can be paid.</li>
                    <li>You earn only on real, paid licences. Nothing for sign-ups, and nothing for bringing in other partners.</li>
                    <li>It is free. Never ask a business to pay you directly, or to pay to be set up. You are responsible for declaring what you earn to SARS.</li>
                </ol>
            </section>
            <section class="ix-settings__sec" aria-labelledby="join-h">
                <h2 id="join-h">Join</h2>
                @auth
                    <form class="ix-form" method="post" action="{{ route('earn.partners.join') }}">
                        @csrf
                        <x-form.checkbox name="adult" label="I am 18 or over" />
                        <x-form.checkbox name="terms" label="I have read how the partner programme works and agree" />
                        <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Become a partner</button></div>
                    </form>
                @else
                    <p><a class="ix-btn ix-btn--primary" href="{{ route('login') }}">Sign in to join</a></p>
                @endauth
            </section>
        </div>
    @else
        <section class="ix-panel" aria-labelledby="link-h">
            <div class="ix-panel__body">
                <h2 class="ix-h2" id="link-h">Your partner link</h2>
                <p><code class="ix-ref">{{ route('earn.partner.link', $profile->code) }}</code></p>
                <p class="ix-hint">Or give a business owner your code, <b>{{ $profile->code }}</b>, to enter within {{ config('earn.partners.claim_days') }} days of creating their business.</p>
            </div>
        </section>

        <section class="ix-panel ix-panel--clip" aria-labelledby="money-h">
            <div class="ix-panel__body">
                <h2 class="ix-h2" id="money-h">Commission</h2>
                <dl class="ix-earn__tally">
                    <div><dt>Held for {{ config('earn.partners.hold_days') }} days</dt><dd>{{ $money($totals['held']) }}</dd></div>
                    <div><dt>Ready to pay</dt><dd>{{ $money($totals['payable']) }}</dd></div>
                    <div><dt>On its way</dt><dd>{{ $money($totals['paying']) }}</dd></div>
                    <div><dt>Paid to you</dt><dd>{{ $money($totals['paid']) }}</dd></div>
                </dl>
                @if ($totals['payable'] > 0 && $profile->payout_recipient_id)
                    <form method="post" action="{{ route('earn.partners.payout') }}">@csrf<button class="ix-btn ix-btn--primary" type="submit">Pay {{ $money($totals['payable']) }} to my account ending {{ $profile->payout_last4 }}</button></form>
                @endif
            </div>
            @if ($commissions->isNotEmpty())
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Business</th><th scope="col" class="num">Payment</th><th scope="col" class="num">Your share</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            @foreach ($commissions as $c)
                                <tr>
                                    <td data-label="Business">{{ $c->team?->name ?? 'A business that has closed' }}</td>
                                    <td class="num" data-label="Payment">{{ $money($c->payment_minor) }}</td>
                                    <td class="num" data-label="Your share">{{ $money($c->commission_minor) }}</td>
                                    <td data-label="Status">{{ ['held' => $c->isPayable() ? 'Ready to pay' : 'Held until '.$c->hold_until->format('j M Y'), 'paying' => 'On its way', 'paid' => 'Paid', 'reversed' => 'Refunded, so not paid'][$c->status] ?? $c->status }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="ix-panel ix-panel--clip" aria-labelledby="biz-h">
            <div class="ix-panel__body"><h2 class="ix-h2" id="biz-h">Businesses you set up ({{ $businesses->count() }})</h2>
                @if ($businesses->isEmpty())<p>None yet. Share your link with a business owner you know.</p>@endif</div>
            @if ($businesses->isNotEmpty())
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Business</th><th scope="col">Commission runs until</th></tr></thead>
                        <tbody>
                            @foreach ($businesses as $b)
                                <tr><td data-label="Business">{{ $b->team?->name }}</td><td data-label="Runs until">{{ $b->ends_at ? $b->ends_at->format('j M Y') : 'Starts with its first licence payment' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="ix-settings__body">
            <section class="ix-settings__sec" aria-labelledby="pay-h">
                <h2 id="pay-h">Where you are paid</h2>
                @if ($profile->payout_recipient_id)<p><span class="ix-chip ix-chip--done">Saved</span> Ending {{ $profile->payout_last4 }}.</p>@endif
                @if (! $paymentsReady)
                    <p class="ix-alert" role="note">Payouts are not connected yet. Your commission is kept and you can add your account once they are.</p>
                @else
                    <form class="ix-form" method="post" action="{{ route('earn.partners.payout-account') }}" autocomplete="off">
                        @csrf
                        <div class="ix-field"><label class="ix-label" for="name">Name on the account</label><input class="ix-input" id="name" name="name" maxlength="100" value="{{ auth()->user()->name }}" required></div>
                        <div class="ix-field"><label class="ix-label" for="bank_code">Bank</label><select class="ix-select" id="bank_code" name="bank_code" required><option value="">Choose your bank</option>@foreach ($banks as $b)<option value="{{ $b['code'] }}">{{ $b['name'] }}</option>@endforeach</select></div>
                        <div class="ix-field"><label class="ix-label" for="account_number">Account number</label><input class="ix-input" id="account_number" name="account_number" inputmode="numeric" maxlength="20" autocomplete="off" required><p class="ix-hint">This goes straight to our payment partner. InfoDot keeps only the last four digits.</p></div>
                        <div class="ix-actions"><button class="ix-btn" type="submit">Save payout account</button></div>
                    </form>
                @endif
            </section>
        </div>
    @endif

    @auth
        @php($claimable = auth()->user()->ownedTeams()->where('personal_team', false)->get()->filter(fn ($t) => app(\App\Services\Earn\PartnerProgramme::class)->whyNotClaim(auth()->user(), $t) === null))
        @if ($claimable->isNotEmpty())
            <section class="ix-panel" aria-labelledby="claim-h">
                <div class="ix-panel__body">
                    <h2 class="ix-h2" id="claim-h">Did a partner help you set up?</h2>
                    @foreach ($claimable as $team)
                        <form class="ix-form ix-gigs__filter" method="post" action="{{ route('earn.partners.claim', $team) }}">
                            @csrf
                            <label class="ix-label" for="code-{{ $team->id }}">Partner code for {{ $team->name }}</label>
                            <input class="ix-input" id="code-{{ $team->id }}" name="code" maxlength="16" required>
                            <button class="ix-btn ix-btn--sm" type="submit">Save</button>
                        </form>
                    @endforeach
                    <p class="ix-hint">It costs you nothing: the partner's share comes out of what InfoDot earns.</p>
                </div>
            </section>
        @endif
    @endauth
</x-app-layout>
