        <section class="ix-panel" aria-label="Overview">
            <div class="ix-panel__body">
                <dl class="ix-biz__facts">
                    <div><dt>Accounts</dt><dd><strong>{{ number_format($overview['accounts']) }}</strong> in all, {{ number_format($overview['new_accounts']) }} in the range shown</dd></div>
                    <div><dt>Email confirmed</dt><dd><strong>{{ number_format($overview['verified']) }}</strong></dd></div>
                    <div><dt>Businesses</dt><dd><strong>{{ number_format($overview['businesses']) }}</strong> in all, {{ number_format($overview['new_businesses']) }} in the range shown</dd></div>
                    <div><dt>People who opened a platform</dt><dd><strong>{{ number_format($overview['platform_openers']) }}</strong></dd></div>
                </dl>
            </div>
        </section>
        <section class="ix-panel ix-vgap" aria-label="Not yet measured">
            <div class="ix-panel__head"><h2>Not yet measured</h2></div>
            <div class="ix-panel__body">
                <dl class="ix-biz__facts">
                    @foreach ($unmeasured as $name => $why)
                        <div><dt>{{ $name }}</dt><dd>Not yet measured. {{ $why }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </section>
