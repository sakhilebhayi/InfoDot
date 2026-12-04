<x-public-layout title="Message received" band="CONTACT" crumb="Message received" bleed toasts description="Your message to InfoDot was received." >
    @php
        $img = fn (string $n) => \Illuminate\Support\Facades\Vite::asset('resources/img/pages/'.$n.'.jpg');
        $others = collect($tools)->reject(fn ($t) => $t['key'] === $enquiry->platform)->take(6);
    @endphp

    <div class="ix-cs ix-cs--thanks">
        <section class="ix-cs__main" aria-labelledby="thanks-h">
            <h1 id="thanks-h" class="ix-cs__title">Thank you for reaching out.</h1>
            <p class="ix-cs__lede">Your message has been received. We have recorded your enquiry and will make sure it reaches the right team.</p>

            <div class="ix-ref-card">
                <p class="ix-ref-card__label">Your reference</p>
                <p class="ix-ref-card__code" id="ref-code">{{ $enquiry->reference }}</p>
                <button type="button" class="ix-btn ix-btn--sm" x-data="{ done: false }" hidden x-init="$el.hidden = !navigator.clipboard"
                        x-on:click="navigator.clipboard.writeText(@js($enquiry->reference)).then(() => { done = true; setTimeout(() => done = false, 2200) })">
                    <span class="material-symbols-rounded" aria-hidden="true">content_copy</span><span x-text="done ? 'Copied' : 'Copy reference'">Copy reference</span>
                </button>
                <p class="ix-hint">Quote it if you write to us again about this.</p>
            </div>

            <dl class="ix-cs__facts">
                <div><dt>Sent to</dt><dd>{{ $enquiry->teamLabel() }}@if ($enquiry->teamLabel() !== $enquiry->departmentLabel()) ({{ $enquiry->departmentLabel() }})@endif</dd></div>
                <div><dt>Subject</dt><dd>{{ $enquiry->title() }}</dd></div>
                @if ($enquiry->platformLabel())<div><dt>About</dt><dd>{{ $enquiry->platformLabel() }}</dd></div>@endif
                <div><dt>Received</dt><dd>{{ $enquiry->created_at->timezone(config('app.display_timezone'))->format('j F Y, H:i') }} (South African time)</dd></div>
            </dl>

            <h2 class="ix-cs__h2">What happens next</h2>
            <ol class="ix-cs__next">
                <li>Your enquiry is saved and has been passed to {{ $enquiry->teamLabel() }}.</li>
                <li>
                    @if ($enquiry->confirmation_mail === 'sent')
                        We emailed a confirmation, with this reference, to {{ $enquiry->email }}. If it does not arrive, look in your spam folder.
                    @else
                        We could not send the confirmation email just now. Your enquiry is safe: keep the reference above.
                    @endif
                </li>
                @if ($mailbox)
                    <li>If you need to add something, reply on your enquiries page or write to <a href="mailto:{{ $mailbox }}">{{ $mailbox }}</a> and quote {{ $enquiry->reference }}.</li>
                @endif
                <li>
                    @if ($response !== '')
                        {{ $response }}
                    @else
                        We read every message and answer as soon as we can. We cannot promise a time, so we will not pretend to.
                    @endif
                </li>
                @auth
                    <li>You can follow this enquiry and reply to us on <a href="{{ route('support.index') }}">your enquiries page</a>.</li>
                @else
                    <li>If you have an InfoDot account, <a href="{{ route('login') }}">sign in</a> to see our replies on your enquiries page.</li>
                @endauth
            </ol>

            <p class="ix-cs__links-row"><a class="ix-btn" href="{{ route('help') }}">Browse the help centre</a> <a class="ix-btn ix-btn--ghost" href="{{ url('/') }}">Back to InfoDot</a></p>
        </section>

        <aside class="ix-cs__side ix-cs__side--explore" aria-labelledby="explore-h">
            <img class="ix-cs__img ix-cs__img--short" src="{{ $img('market-burger-800') }}" alt="A market stall in Johannesburg with food being served" width="800" height="533" decoding="async">
            <div class="ix-cs__scrim" aria-hidden="true"></div>
            <div class="ix-cs__sidecopy">
                <h2 id="explore-h" class="ix-cs__sidetitle">While we are working on your enquiry, there is more you can explore.</h2>
                <p>The Dot ecosystem is a set of connected platforms that help businesses start, manage and grow. They share one sign-in, so you can carry on working.</p>
            </div>
            @if ($others->isNotEmpty())
                <ul class="ix-cs__tools" aria-label="Platforms you can open">
                    @foreach ($others as $t)
                        <li>
                            <a href="{{ $t['url'] }}">
                                <img src="{{ $t['logo'] }}" alt="" width="40" height="40" loading="lazy" decoding="async">
                                <span><strong>{{ $t['name'] }}</strong>{{ $t['tagline'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            <div class="ix-cs__cta">
                <p class="ix-cs__ctahead">Discover what else your business can do with Dot.</p>
                <p>One connected ecosystem. Multiple ways to move your business forward.</p>
                <a class="ix-btn ix-btn--primary" href="{{ route('business-tools') }}">Explore the Dot ecosystem</a>
            </div>
        </aside>
    </div>
</x-public-layout>
