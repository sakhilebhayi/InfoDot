@php
    $money = fn (int $c) => \App\Models\Gig::money($c);
    $percent = (int) config('earn.partners.commission_percent');
    $months = (int) config('earn.partners.months');
    $hold = (int) config('earn.partners.hold_days');
    $how = [
        ['Share your link', 'Share your partner link with a business owner, or help them sign up and give them your partner code.'],
        ['Help them set up', 'Their business page, verification, and the InfoDot licences and Dot platforms they need.'],
        ['Earn when they pay', 'When the business pays for licences, you earn '.$percent.'% of each payment for '.$months.' months from its first payment.'],
        ['Wait out the hold', 'Each share is held for '.$hold.' days in case of a refund, then you can be paid.'],
        ['Only paid licences count', 'You earn only on real, paid licences. Nothing for sign-ups, and nothing for bringing in other partners.'],
        ['Never take money from a business', 'It is free. Never ask a business to pay you directly, or to pay to be set up. You are responsible for declaring what you earn to SARS.'],
    ];
    $user = auth()->user();
    $claimable = $user ? $user->ownedTeams()->where('personal_team', false)->get()->filter(fn ($t) => app(\App\Services\Earn\PartnerProgramme::class)->whyNotClaim($user, $t) === null) : collect();
    $states = fn ($c) => ['held' => $c->isPayable() ? 'Ready to pay' : 'Held until '.$c->hold_until->format('j M Y'), 'paying' => 'On its way', 'paid' => 'Paid', 'reversed' => 'Refunded, so not paid'][$c->status] ?? $c->status;
@endphp
<x-app-layout title="Become a Dot partner">
    <header class="ix-yard ix-yard--pack ix-yard--partner">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All the ways to earn</a></p>
            @if ($profile)
                <h1 class="ix-yard__h">You are a Dot partner</h1>
                <p class="ix-lede">Help a business set up on InfoDot, and earn {{ $percent }}% of what it pays for InfoDot licences for its first {{ $months }} months.</p>
            @else
                <h1 class="ix-yard__h">Get businesses in your area online and earn {{ $percent }}% of their licence payments</h1>
                <p class="ix-lede">Be the person in your area who gets businesses online. Help a business set up on InfoDot, and earn {{ $percent }}% of what it pays for InfoDot licences for its first {{ $months }} months.</p>
            @endif
        </div>
        <div class="ix-yard__go">
            @if ($profile)
                <a class="ix-btn ix-btn--primary" href="#link"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span>Get my partner link</a>
                <a class="ix-btn" href="#how"><span class="material-symbols-rounded" aria-hidden="true">checklist</span>How it works</a>
            @else
                @auth
                    <a class="ix-btn ix-btn--primary" href="#join"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Become a partner</a>
                @else
                    <a class="ix-btn ix-btn--primary" href="{{ route('login') }}"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Sign in to join</a>
                @endauth
                <a class="ix-btn" href="#how"><span class="material-symbols-rounded" aria-hidden="true">checklist</span>See how it works</a>
            @endif
        </div>
    </header>

    @if ($profile)
        <dl class="ix-packfacts">
            <div><dt>Held for {{ $hold }} days</dt><dd>{{ $money($totals['held']) }}</dd></div>
            <div @class(['is-free' => $totals['payable'] > 0])><dt>Ready to pay</dt><dd>{{ $money($totals['payable']) }}</dd></div>
            <div><dt>On its way</dt><dd>{{ $money($totals['paying']) }}</dd></div>
            <div><dt>Paid to you</dt><dd>{{ $money($totals['paid']) }}</dd></div>
            <div><dt>Businesses set up</dt><dd><b>{{ $businesses->count() }}</b></dd></div>
        </dl>
    @else
        <dl class="ix-packfacts">
            <div><dt>Your share</dt><dd><b>{{ $percent }}</b>% of each licence payment</dd></div>
            <div><dt>For each business</dt><dd><b>{{ $months }}</b> months</dd></div>
            <div><dt>Held before payout</dt><dd><b>{{ $hold }}</b> days</dd></div>
            <div class="is-free"><dt>Cost</dt><dd>Free to join</dd></div>
        </dl>
    @endif
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    @if ($profile)
        <section class="ix-join ix-join--link" id="link" aria-labelledby="link-h">
            <div class="ix-join__say">
                <h2 class="ix-join__h" id="link-h">Your partner link</h2>
                <p>Send it to a business owner. Or give them your code, <b>{{ $profile->code }}</b>, to enter within {{ config('earn.partners.claim_days') }} days of creating their business.</p>
            </div>
            <div class="ix-join__form" data-copy-link>
                <code class="ix-partnerlink" id="partner-link">{{ route('earn.partner.link', $profile->code) }}</code>
                <button class="ix-btn ix-btn--primary" type="button" data-copy-from="partner-link" hidden><span class="material-symbols-rounded" aria-hidden="true">content_copy</span><span data-copy-label>Copy my link</span></button>
            </div>
        </section>

        <section class="ix-chap" aria-labelledby="money-h">
            <h2 class="ix-chap__h" id="money-h"><span class="material-symbols-rounded" aria-hidden="true">payments</span>Commission</h2>
            @if ($totals['payable'] > 0 && $profile->payout_recipient_id)
                <form class="ix-partnerpay" method="post" action="{{ route('earn.partners.payout') }}">@csrf<button class="ix-btn ix-btn--primary" type="submit">Pay {{ $money($totals['payable']) }} to my account ending {{ $profile->payout_last4 }}</button></form>
            @endif
            @if ($commissions->isEmpty())
                <p class="ix-chap__intro">Nothing yet. A line appears here each time a business you set up pays for a licence.</p>
            @else
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Business</th><th scope="col" class="num">Payment</th><th scope="col" class="num">Your share</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            @foreach ($commissions as $c)
                                <tr>
                                    <td data-label="Business">{{ $c->team?->name ?? 'A business that has closed' }}</td>
                                    <td class="num" data-label="Payment">{{ $money($c->payment_minor) }}</td>
                                    <td class="num" data-label="Your share">{{ $money($c->commission_minor) }}</td>
                                    <td data-label="Status">{{ $states($c) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="ix-chap" aria-labelledby="biz-h">
            <h2 class="ix-chap__h" id="biz-h"><span class="material-symbols-rounded" aria-hidden="true">storefront</span>Businesses you set up ({{ $businesses->count() }})</h2>
            @if ($businesses->isEmpty())
                <p class="ix-chap__intro">None yet. Share your link with a business owner you know.</p>
            @else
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

        <section class="ix-chap" aria-labelledby="pay-h">
            <h2 class="ix-chap__h" id="pay-h"><span class="material-symbols-rounded" aria-hidden="true">key</span>Where you are paid</h2>
            @if ($profile->payout_recipient_id)<p class="ix-chap__intro"><span class="ix-chip ix-chip--done">Saved</span> Ending {{ $profile->payout_last4 }}.</p>@endif
            @if (! $paymentsReady)
                <p class="ix-alert" role="note">Payouts are not connected yet. Your commission is kept and you can add your account once they are.</p>
            @else
                <form class="ix-form ix-fq ix-partnerbank" method="post" action="{{ route('earn.partners.payout-account') }}" autocomplete="off">
                    @csrf
                    <div class="ix-field"><label class="ix-label" for="name">Name on the account</label><input class="ix-input" id="name" name="name" maxlength="100" value="{{ $user->name }}" required></div>
                    <div class="ix-field"><label class="ix-label" for="bank_code">Bank</label><select class="ix-select" id="bank_code" name="bank_code" required><option value="">Choose your bank</option>@foreach ($banks as $b)<option value="{{ $b['code'] }}">{{ $b['name'] }}</option>@endforeach</select></div>
                    <div class="ix-field"><label class="ix-label" for="account_number">Account number</label><input class="ix-input" id="account_number" name="account_number" inputmode="numeric" maxlength="20" autocomplete="off" required><p class="ix-hint">This goes straight to our payment partner. InfoDot keeps only the last four digits.</p></div>
                    <div class="ix-actions"><button class="ix-btn" type="submit">Save payout account</button></div>
                </form>
            @endif
        </section>
    @endif

    <section class="ix-chap" id="how" aria-labelledby="how-h">
        <h2 class="ix-chap__h" id="how-h"><span class="material-symbols-rounded" aria-hidden="true">format_list_numbered</span>How it works</h2>
        <ol class="ix-legs ix-legs--days">
            @foreach ($how as [$title, $text])
                <li class="ix-leg">
                    <span class="ix-leg__no" aria-hidden="true"><span class="ix-leg__n">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span></span>
                    <div class="ix-leg__body">
                        <h3 class="ix-leg__t">{{ $title }}</h3>
                        <p class="ix-leg__lead">{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    @if (! $profile)
        <section class="ix-join" id="join" aria-labelledby="join-h">
            <div class="ix-join__say">
                <h2 class="ix-join__h" id="join-h">Join as a partner</h2>
                <p>You get a link and a code to give to business owners as soon as you join.</p>
            </div>
            @auth
                <form class="ix-join__form" method="post" action="{{ route('earn.partners.join') }}">
                    @csrf
                    <x-form.checkbox name="adult" label="I am 18 or over" />
                    <x-form.checkbox name="terms" label="I have read how the partner programme works and agree" />
                    <button class="ix-btn ix-btn--primary" type="submit"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Become a partner</button>
                </form>
            @else
                <div class="ix-join__form">
                    <p>You need an InfoDot account so your commission has somewhere to go.</p>
                    <div class="ix-join__btns">
                        <a class="ix-btn ix-btn--primary" href="{{ route('login') }}">Sign in to join</a>
                        <a class="ix-btn" href="{{ route('register') }}">Create an account</a>
                    </div>
                </div>
            @endauth
        </section>
    @endif

    @if ($claimable->isNotEmpty())
        <section class="ix-join ix-join--claim" aria-labelledby="claim-h">
            <div class="ix-join__say">
                <h2 class="ix-join__h" id="claim-h">Did a partner help you set up?</h2>
                <p>Enter their code so they are credited. It costs you nothing: the partner's share comes out of what InfoDot earns.</p>
            </div>
            <div class="ix-join__form">
                @foreach ($claimable as $team)
                    <form class="ix-claim" method="post" action="{{ route('earn.partners.claim', $team) }}">
                        @csrf
                        <label class="ix-label" for="code-{{ $team->id }}">Partner code for {{ $team->name }}</label>
                        <div class="ix-claim__row"><input class="ix-input" id="code-{{ $team->id }}" name="code" maxlength="16" required><button class="ix-btn" type="submit">Save</button></div>
                    </form>
                @endforeach
            </div>
        </section>
    @endif
</x-app-layout>
