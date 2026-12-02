<x-app-layout title="Where you are paid">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Where you are paid</h1>
            <p class="ix-lede">When a business accepts your work, the whole gig price is paid into this account by InfoDot's payment partner.</p>
        </div>
    </div>

    <div class="ix-settings__body">
        <section class="ix-settings__sec" aria-labelledby="acct-h">
            <h2 id="acct-h">Bank account</h2>
            @if ($profile->canBePaid())
                <p><span class="ix-chip ix-chip--done">Saved</span> Ending {{ $profile->payout_last4 }}. Enter new details below to replace it.</p>
            @endif
            @if (! $ready)
                <p class="ix-alert" role="note">Gig payments are not connected yet. You can apply for gigs now and add your account here once they are.</p>
            @else
                <form class="ix-form" method="post" action="{{ route('gigs.payout.store') }}" autocomplete="off">
                    @csrf
                    <div class="ix-field">
                        <label class="ix-label" for="name">Name on the account</label>
                        <input class="ix-input" id="name" name="name" maxlength="100" value="{{ old('name', auth()->user()->name) }}" required>
                        @error('name')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="bank_code">Bank</label>
                        <select class="ix-select" id="bank_code" name="bank_code" required>
                            <option value="">Choose your bank</option>
                            @foreach ($banks as $b)<option value="{{ $b['code'] }}" @selected(old('bank_code') === $b['code'])>{{ $b['name'] }}</option>@endforeach
                        </select>
                        @if (empty($banks))<p class="ix-hint">The bank list could not be loaded just now. Try again in a minute.</p>@endif
                        @error('bank_code')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="account_number">Account number</label>
                        <input class="ix-input" id="account_number" name="account_number" inputmode="numeric" pattern="\d{6,20}" maxlength="20" autocomplete="off" required>
                        <p class="ix-hint">This goes straight to our payment partner. InfoDot keeps only the last four digits.</p>
                        @error('account_number')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Save payout account</button></div>
                </form>
            @endif
        </section>
    </div>
</x-app-layout>
