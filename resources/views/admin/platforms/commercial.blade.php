<x-app-layout title="Commercial mode">
    @include('admin.platforms._tabs', ['current' => 'commercial'])

    @php
        $names = ['preparation' => 'Preparation', 'ready' => 'Commercial-ready', 'live' => 'Live'];
        $means = [
            'preparation' => 'Nothing is charged. No payment starts anywhere: licences, seminar tickets, gigs and platform plans all stay unpaid.',
            'ready' => 'Plans, prices and payment keys can be set up and checked. No payment starts and nobody is charged.',
            'live' => 'New payments may start. Paid licences, tickets, gigs and plans can be bought, renewals run and billing messages are sent.',
        ];
    @endphp

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Commercial mode</h1>
            <p class="ix-lede">Whether InfoDot takes money. The mode is checked on the server before any payment starts, here and in Dot.Finance. Only an administrator changes it, and every change is kept in the audit trail. A deploy or a server setting can never switch payments on.</p>
        </div>
        <span class="ix-chip {{ $current === 'live' ? 'ix-chip--done' : '' }}" data-commercial-mode="{{ $current }}">{{ $names[$current] }}</span>
    </div>

    @include('admin.platforms._flash')

    @if ($forcedOff)
        <p class="ix-error ix-vgap" role="alert" data-forced-off>The emergency stop is set on the server (COMMERCIAL_FORCE_OFF), so InfoDot is held in preparation mode and no payment starts, whatever is chosen here. The chosen mode is {{ $names[$chosen] }}. Remove the setting on the server to lift the stop.</p>
    @endif

    <section class="ix-panel ix-vgap" aria-labelledby="cm-now">
        <div class="ix-panel__head"><h2 id="cm-now">What each mode means</h2></div>
        <div class="ix-panel__body">
            <dl class="ix-biz__facts">
                @foreach ($means as $key => $text)
                    <div @if ($key === $chosen) aria-current="true" @endif><dt>{{ $names[$key] }}@if ($key === $chosen) (chosen)@endif</dt><dd>{{ $text }}</dd></div>
                @endforeach
            </dl>
            <p class="ix-hint">Leaving live mode stops new payments only. Licences, plans and tickets already paid for are kept, renewals and refunds already with Dot.Finance carry on, and nobody loses access.</p>
        </div>
    </section>

    <section class="ix-panel ix-vgap" aria-labelledby="cm-change">
        <div class="ix-panel__head"><h2 id="cm-change">Change the mode</h2></div>
        <div class="ix-panel__body">
            <form method="post" action="{{ route('admin.platforms.commercial.update') }}" class="ix-form" data-commercial-form>
                @csrf
                <fieldset class="ix-vchecks">
                    <legend class="ix-label">Move to</legend>
                    @foreach ($next as $key)
                        <label><input type="radio" name="mode" value="{{ $key }}" required @checked(old('mode') === $key)><span>{{ $names[$key] }}</span></label>
                    @endforeach
                </fieldset>
                @if (! in_array('live', $next, true) && $chosen !== 'live')
                    <p class="ix-hint">Live mode can be chosen only from commercial-ready mode.</p>
                @endif
                <div class="ix-field">
                    <label class="ix-label" for="cm-confirm">Type the name of the mode you are moving to: preparation, ready or live</label>
                    <input id="cm-confirm" name="confirmation" type="text" maxlength="40" class="ix-input ix-adm__code" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                </div>
                @include('admin.platforms._reason', ['id' => 'cm-reason'])
                <div><button type="submit" class="ix-btn ix-btn--primary">Change the mode</button></div>
            </form>
        </div>
    </section>

    @php
        $rand = fn (?int $cents) => $cents === null ? '' : number_format($cents / 100, 2, '.', '');
    @endphp
    <section class="ix-panel ix-vgap" aria-labelledby="cm-settings" data-commercial-settings>
        <div class="ix-panel__head"><h2 id="cm-settings">Included places and prices</h2><span class="ix-hint">{{ $savedHere ? 'Set here' : 'The server\'s values, until saved here' }}</span></div>
        <div class="ix-panel__body">
            <dl class="ix-biz__facts">
                <div><dt>Included places per company</dt><dd>{{ $settings['free_seats'] }}</dd></div>
                <div><dt>Extra licence, per user per month</dt><dd>{{ \App\Services\Licensing\SeatLedger::formatMoney($settings['monthly_price_cents'], $settings['currency']) ?? 'No price set' }}</dd></div>
                <div><dt>Extra licence, per user per year</dt><dd>{{ \App\Services\Licensing\SeatLedger::formatMoney($settings['yearly_price_cents'], $settings['currency']) ?? 'No price set' }}</dd></div>
                <div><dt>Grace after a failed payment or a shortfall</dt><dd>{{ $settings['grace_days'] }} {{ $settings['grace_days'] === 1 ? 'day' : 'days' }}</dd></div>
            </dl>
            <p class="ix-hint">A price set here sells nothing until InfoDot is in live mode. A new price applies to purchases started after the change; a purchase already started keeps the price in its quote. A company with its own grandfathered allowance keeps it until its date.</p>

            <form method="post" action="{{ route('admin.platforms.commercial.settings') }}" class="ix-form">
                @csrf
                <div class="ix-form__row">
                    <div class="ix-field">
                        <label class="ix-label" for="cs-free">Included places per company, the owner's among them</label>
                        <input id="cs-free" name="free_seats" type="number" inputmode="numeric" min="1" max="{{ (int) config('licensing.max_online_users', 100) }}" class="ix-input ix-adm__short" value="{{ old('free_seats', $settings['free_seats']) }}" required>
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="cs-grace">Grace days</label>
                        <input id="cs-grace" name="grace_days" type="number" inputmode="numeric" min="1" max="60" class="ix-input ix-adm__short" value="{{ old('grace_days', $settings['grace_days']) }}" required>
                    </div>
                </div>
                <div class="ix-form__row">
                    <div class="ix-field">
                        <label class="ix-label" for="cs-month">Monthly price per extra user, in rand (empty: no price)</label>
                        <input id="cs-month" name="monthly_price" type="text" inputmode="decimal" maxlength="10" class="ix-input ix-adm__short" value="{{ old('monthly_price', $rand($settings['monthly_price_cents'])) }}">
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="cs-year">Yearly price per extra user, in rand (empty: monthly only)</label>
                        <input id="cs-year" name="yearly_price" type="text" inputmode="decimal" maxlength="10" class="ix-input ix-adm__short" value="{{ old('yearly_price', $rand($settings['yearly_price_cents'])) }}">
                    </div>
                </div>
                <div class="ix-field">
                    <label class="ix-label" for="cs-currency">Currency</label>
                    <select id="cs-currency" name="currency" class="ix-select ix-select--auto">
                        <option value="">No currency (no price)</option>
                        @foreach ($currencies as $code)<option value="{{ $code }}" @selected(old('currency', $settings['currency']) === $code)>{{ $code }}</option>@endforeach
                    </select>
                </div>
                <div class="ix-field">
                    <label class="ix-label" for="cs-confirm">Only when lowering the included places: type "lower included places"</label>
                    <input id="cs-confirm" name="confirmation" type="text" maxlength="40" class="ix-input ix-adm__code" autocomplete="off" autocapitalize="off" spellcheck="false">
                    <p class="ix-hint">Companies with more people than the new number start their grace days. Nobody is removed.</p>
                </div>
                @include('admin.platforms._reason', ['id' => 'cs-reason'])
                <div><button type="submit" class="ix-btn ix-btn--primary">Save the settings</button></div>
            </form>
        </div>
    </section>

    <section class="ix-panel ix-vgap" aria-labelledby="cm-recipients" data-commercial-recipients>
        <div class="ix-panel__head"><h2 id="cm-recipients">Who gets billing messages before live</h2><span class="ix-hint">{{ $current === 'live' ? 'Not used in live mode' : (count($testRecipients) === 0 ? 'Nobody' : count($testRecipients).' '.(count($testRecipients) === 1 ? 'address' : 'addresses')) }}</span></div>
        <div class="ix-panel__body">
            <p class="ix-hint">Until InfoDot is live, licence and billing emails and notices go only to the addresses below. Anyone else is skipped, and the skip is logged. In live mode every owner and administrator is told and this list no longer applies.</p>
            <form method="post" action="{{ route('admin.platforms.commercial.recipients') }}" class="ix-form">
                @csrf
                <div class="ix-field">
                    <label class="ix-label" for="cr-emails">Test addresses, one per line (at most {{ \App\Services\Commercial\BillingTestRecipients::MAX }}; empty: nobody)</label>
                    <textarea id="cr-emails" name="emails" rows="4" class="ix-textarea" maxlength="2000" autocomplete="off" autocapitalize="off" spellcheck="false">{{ old('emails', implode("\n", $testRecipients)) }}</textarea>
                    <p class="ix-hint">Use addresses of people in your own test businesses, never a customer's.</p>
                </div>
                @include('admin.platforms._reason', ['id' => 'cr-reason'])
                <div><button type="submit" class="ix-btn ix-btn--primary">Save the test addresses</button></div>
            </form>
        </div>
    </section>

    <section class="ix-panel ix-vgap" aria-labelledby="cm-history">
        <div class="ix-panel__head"><h2 id="cm-history">Changes</h2><a class="ix-hint" href="{{ route('admin.platforms.audit', ['about' => 'commercial']) }}">Full audit trail</a></div>
        <div class="ix-panel__body">@include('admin.platforms._trail', ['events' => $history])</div>
    </section>
</x-app-layout>
