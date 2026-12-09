<x-app-layout title="Commercial mode">
    @include('admin.platforms._tabs', ['current' => 'commercial'])

    @php
        $names = ['preparation' => 'Preparation', 'ready' => 'Commercial-ready', 'live' => 'Live'];
        $means = [
            'preparation' => 'People use what is free. No payment starts anywhere: licences, seminar tickets, gigs and platform plans all stay unpaid.',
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

    <section class="ix-panel ix-vgap" aria-labelledby="cm-history">
        <div class="ix-panel__head"><h2 id="cm-history">Changes</h2><a class="ix-hint" href="{{ route('admin.platforms.audit', ['about' => 'commercial']) }}">Full audit trail</a></div>
        <div class="ix-panel__body">@include('admin.platforms._trail', ['events' => $history])</div>
    </section>
</x-app-layout>
