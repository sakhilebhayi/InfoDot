<x-app-layout>
    @php($flash = session('seminar_notice'))
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Get paid for seminars</h1>
            <p class="ix-lede">You set the price of each seminar. InfoDot keeps {{ $percent }}% of every ticket and the payment processing fee comes out of your share. Payments are handled by Dot.Finance, which pays the rest to the bank account you give here.</p>
        </div>
    </div>
    @if ($flash)<p class="ix-pts__muted" role="status">{{ $flash }}</p>@endif

    <div class="ix-settings__body">
    <section class="ix-settings__sec" aria-labelledby="account-h">
    <h2 id="account-h">Where you are paid</h2>
    @if ($account)
        <p><span class="ix-chip ix-chip--done">Payout account saved</span> Ending {{ $account->account_last4 }}. Enter new details below to replace it.</p>
    @endif

    <form class="ix-form" method="POST" action="{{ route('seminars.payouts.store') }}" autocomplete="off">
        @csrf
        <div class="ix-field">
            <label class="ix-label" for="business_name">Name on the account</label>
            <input class="ix-input" id="business_name" name="business_name" type="text" maxlength="100" value="{{ old('business_name') }}" required>
            @error('business_name')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="ix-field">
            <label class="ix-label" for="settlement_bank">Bank</label>
            <select class="ix-select" id="settlement_bank" name="settlement_bank" required>
                <option value="">Choose your bank</option>
                @foreach ($banks as $b)
                    <option value="{{ $b['code'] }}" @selected(old('settlement_bank') === $b['code'])>{{ $b['name'] }}</option>
                @endforeach
            </select>
            @if (empty($banks))<p class="ix-hint">The bank list could not be loaded just now. Try again in a minute.</p>@endif
            @error('settlement_bank')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="ix-field">
            <label class="ix-label" for="account_number">Account number</label>
            <input class="ix-input" id="account_number" name="account_number" type="text" inputmode="numeric" pattern="\d{6,20}" maxlength="20" autocomplete="off" required>
            <p class="ix-hint">This goes straight to our payment partner. InfoDot keeps only the last four digits.</p>
            @error('account_number')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="ix-actions">
            <button class="ix-btn ix-btn--primary" type="submit">Save payout account</button>
            <a class="ix-btn ix-btn--ghost" href="{{ route('seminars') }}">Back to seminars</a>
        </div>
    </form>
    </section>

    <section class="ix-settings__sec" aria-labelledby="seller-h">
        <h2 id="seller-h">Who is selling the ticket</h2>
        <p class="ix-hint">You are the seller; InfoDot collects the payment and keeps {{ $percent }}% as its commission. This is what the attendee's receipt says. Add a VAT number only if you are registered for VAT.</p>
        <form class="ix-form" method="POST" action="{{ route('seminars.payouts.seller') }}">
            @csrf
            <div class="ix-field">
                <label class="ix-label" for="trading_name">Name to show as the seller</label>
                <input class="ix-input" id="trading_name" name="trading_name" type="text" maxlength="100" value="{{ old('trading_name', $seller?->trading_name ?? auth()->user()->name) }}" required>
                @error('trading_name')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="ix-field">
                <label class="ix-label" for="vat_number">VAT number (optional)</label>
                <input class="ix-input" id="vat_number" name="vat_number" type="text" inputmode="numeric" maxlength="16" autocomplete="off" value="{{ old('vat_number', $seller?->vat_number) }}" aria-describedby="vat_number-hint" data-capture="vat:ZA" data-capture-url="{{ route('capture.preview') }}" @error('vat_number') aria-invalid="true" @enderror>
                @include('partials.capture-hint', ['field' => 'vat_number', 'id' => 'vat_number', 'words' => \App\Support\Capture\Identifier::vatHint('ZA').' Leave it empty if you are not registered for VAT.'])
            </div>
            <div class="ix-field">
                <label class="ix-choice__chk">
                    <input type="checkbox" name="authorises_receipts" value="1" @checked(old('authorises_receipts', $seller?->authorises_receipts))>
                    <span>I authorise InfoDot to issue receipts to my attendees in my name.</span>
                </label>
            </div>
            <div class="ix-actions">
                <button class="ix-btn ix-btn--primary" type="submit">Save seller details</button>
                <a class="ix-btn ix-btn--ghost" href="{{ route('seminars.invoices') }}">My commission invoices</a>
            </div>
        </form>
    </section>

    <section class="ix-settings__sec" aria-labelledby="agreement-h">
        <h2 id="agreement-h">Host agreement</h2>
        @if (! $agreementApproved)
            <p class="ix-hint">Paid seminars open once InfoDot has finished and approved the host agreement. You can set up where you are paid now; we will tell you when you can start charging.</p>
        @elseif ($accepted)
            <p><span class="ix-chip ix-chip--done">Accepted</span> You accepted version {{ $agreementVersion }} on {{ $accepted->accepted_at->format('j M Y') }}.</p>
            <details class="ix-disclose"><summary>Read it again</summary><div class="ix-prose">{!! $agreementText !!}</div></details>
        @else
            <div class="ix-prose">{!! $agreementText !!}</div>
            <form class="ix-form" method="POST" action="{{ route('seminars.payouts.agreement') }}">
                @csrf
                <label class="ix-choice__chk">
                    <input type="checkbox" name="accept" value="1">
                    <span>I have read and accept this agreement (version {{ $agreementVersion }}).</span>
                </label>
                @error('accept')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                <button class="ix-btn ix-btn--primary" type="submit">Accept the agreement</button>
            </form>
        @endif
    </section>

    @if ($debts->isNotEmpty())
        <section class="ix-settings__sec" aria-labelledby="debts-h">
            <h2 id="debts-h">What you owe InfoDot</h2>
            <p class="ix-hint">When a chargeback on one of your tickets is lost, the amount InfoDot lost is owed back. It is taken only from your share of future tickets, never more than half of your share of any ticket. You never have to pay it separately.</p>
            <table class="ix-table">
                <thead><tr><th scope="col">Opened</th><th scope="col">Owed</th><th scope="col">Taken so far</th><th scope="col">Still owed</th><th scope="col">State</th></tr></thead>
                <tbody>
                    @foreach ($debts as $d)
                        <tr>
                            <td>{{ $d->opened_at?->format('j M Y') ?? 'Not yet' }}</td>
                            <td>{{ \App\Models\Seminar::money($d->amount_cents, $d->currency) }}</td>
                            <td>{{ \App\Models\Seminar::money($d->recovered_cents, $d->currency) }}</td>
                            <td>{{ \App\Models\Seminar::money($d->remaining_cents, $d->currency) }}</td>
                            <td>{{ ['open' => 'Open', 'cleared' => 'Paid off', 'written_off' => 'Written off'][$d->status] ?? $d->status }}@if ($d->note)<br><span class="ix-hint">{{ $d->note }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
    </div>
</x-app-layout>
