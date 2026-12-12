                <section id="email" class="ix-settings__sec">
                    <h2>Official email</h2>
                    @if ($open->official_email_confirmed_at)
                        <p><span class="ix-chip ix-chip--done">Confirmed</span> The business controls <b>{{ $open->official_email }}</b> (confirmed {{ $open->official_email_confirmed_at->format('j M Y') }}).</p>
                    @else
                        <p class="ix-hint">Optional, and one of the checks a reviewer can count. We send a code to an address at the business’s own website domain{{ $open->websiteHost() ? ' ('.$open->websiteHost().')' : '' }}. Gmail, Outlook and other public mailboxes cannot show that.</p>
                        <form method="post" action="{{ route('business.verification.code', $team) }}" class="ix-vcode">
                            @csrf
                            <div class="ix-field">
                                <label class="ix-label" for="official_email">Address at the business’s domain</label>
                                <input id="official_email" type="email" name="official_email" class="ix-input" value="{{ old('official_email', $open->official_email) }}" placeholder="{{ $open->websiteHost() ? 'accounts@'.$open->websiteHost() : 'Add the website to your application first' }}" @disabled(! $open->websiteHost()) required>
                            </div>
                            <button type="submit" class="ix-btn" @disabled(! $open->websiteHost())>Send a code</button>
                        </form>
                        @if ($open->email_code_expires_at?->isFuture())
                            <form method="post" action="{{ route('business.verification.confirm', $team) }}" class="ix-vcode ix-vgap">
                                @csrf
                                <div class="ix-field">
                                    <label class="ix-label" for="code">Code from the email to {{ $open->official_email }}</label>
                                    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="ix-input ix-vcode__digits" required>
                                </div>
                                <button type="submit" class="ix-btn ix-btn--primary">Confirm</button>
                            </form>
                        @endif
                    @endif
                </section>
