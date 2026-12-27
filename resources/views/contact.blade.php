<x-public-layout title="Contact" band="CONTACT" crumb="Contact" bleed toasts description="Write to InfoDot: technical help, your account, billing, security and privacy, partnerships or the executive office. Every message is saved with a reference number.">
    @php
        $img = fn (string $n) => \Illuminate\Support\Facades\Vite::asset('resources/img/pages/'.$n.'.jpg');
        $hints = collect($departments)->map(fn ($d) => $d['hint'])->all();
    @endphp

    <div class="ix-cs">
        <section class="ix-cs__main" aria-labelledby="contact-h"
                 x-data="{ dept: @js(old('department', $prefillDepartment ?? '')), hints: @js($hints), sending: false, count: {{ mb_strlen((string) old('message', '')) }} }">
            <h1 id="contact-h" class="ix-cs__title">Tell us how we can help.</h1>
            <p class="ix-cs__lede">Choose who should read your message. Every message is saved with a reference number the moment you send it, so it is never lost.</p>

            @if ($errors->any())
                <div class="ix-cs__errors" role="alert" tabindex="-1" x-init="$el.focus()">
                    <p><strong>We could not send that yet.</strong> Please check:</p>
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <form class="ix-cs__form" action="{{ route('send-contact') }}" method="POST" enctype="multipart/form-data" novalidate
                  x-on:submit="sending = true" x-on:pageshow.window="sending = false">
                @csrf
                <input type="hidden" name="submission_token" value="{{ old('submission_token', $token) }}">
                <input type="hidden" name="started" value="{{ $started }}">
                <div class="ix-sr" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                <fieldset class="ix-cs__group">
                    <legend>About you</legend>
                    <div class="ix-field">
                        <label class="ix-label" for="c-name">Full name</label>
                        <input class="ix-input" id="c-name" name="name" type="text" required maxlength="120" autocomplete="name" value="{{ old('name', $user?->name) }}" @error('name') aria-invalid="true" aria-describedby="c-name-e" @enderror>
                        @error('name')<p class="ix-error" id="c-name-e">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="c-email">Email address</label>
                        <input class="ix-input" id="c-email" name="email" type="email" required maxlength="190" autocomplete="email" inputmode="email" value="{{ old('email', $user?->email) }}" aria-describedby="c-email-h @error('email') c-email-e @enderror" @error('email') aria-invalid="true" @enderror>
                        <p class="ix-hint" id="c-email-h">We reply here, and send your reference here.</p>
                        @error('email')<p class="ix-error" id="c-email-e">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-cs__pair">
                        <div class="ix-field">
                            <label class="ix-label" for="c-business">Business name <span class="ix-hint">optional</span></label>
                            <input class="ix-input" id="c-business" name="business_name" type="text" maxlength="120" autocomplete="organization" placeholder="For example, Karoo Boreholes" value="{{ old('business_name') }}">
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="c-account">InfoDot account email <span class="ix-hint">optional</span></label>
                            <input class="ix-input" id="c-account" name="account_email" type="email" maxlength="190" autocomplete="off" inputmode="email" aria-describedby="c-account-h" value="{{ old('account_email') }}">
                            <p class="ix-hint" id="c-account-h">Only if it is different from the address above.</p>
                            @error('account_email')<p class="ix-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </fieldset>

                <fieldset class="ix-cs__group">
                    <legend>Your enquiry</legend>
                    <div class="ix-field">
                        <label class="ix-label" for="c-dept">Who would you like to contact?</label>
                        <select class="ix-select" id="c-dept" name="department" required x-model="dept" aria-describedby="c-dept-h" @error('department') aria-invalid="true" @enderror>
                            <option value="" disabled>Choose a department</option>
                            @foreach ($departments as $key => $d)
                                <option value="{{ $key }}" @selected(old('department', $prefillDepartment) === $key)>{{ $d['label'] }}</option>
                            @endforeach
                        </select>
                        <p class="ix-hint" id="c-dept-h" x-text="dept ? hints[dept] : 'Pick the department that fits best. If you are not sure, choose General enquiries.'">Pick the department that fits best. If you are not sure, choose General enquiries.</p>
                        @error('department')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="c-platform">Platform concerned <span class="ix-hint">optional</span></label>
                        <select class="ix-select" id="c-platform" name="platform">
                            <option value="">Not sure, or not about a platform</option>
                            @foreach ($platforms as $key => $name)
                                <option value="{{ $key }}" @selected(old('platform', $prefillPlatform) === $key)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('platform')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="c-subject">Subject <span class="ix-hint">optional</span></label>
                        <input class="ix-input" id="c-subject" name="subject" type="text" maxlength="150" placeholder="For example, an incorrect subscription charge" aria-describedby="c-subject-h" value="{{ old('subject') }}">
                        <p class="ix-hint" id="c-subject-h" x-text="dept === 'other' ? 'Please add a short subject: it helps us send this to the right person.' : 'A few words that describe it. You can leave this empty.'">A few words that describe it. You can leave this empty.</p>
                        @error('subject')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="c-message">Message</label>
                        <textarea class="ix-textarea" id="c-message" name="message" rows="7" required minlength="10" maxlength="5000" x-on:input="count = $event.target.value.length" aria-describedby="c-message-h @error('message') c-message-e @enderror" @error('message') aria-invalid="true" @enderror placeholder="What happened, what you expected, and the page or platform you were on.">{{ old('message') }}</textarea>
                        <p class="ix-hint" id="c-message-h"><span x-text="count">0</span> of 5,000 characters. Please do not write passwords or other secrets.</p>
                        @error('message')<p class="ix-error" id="c-message-e">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="c-files">Attach a file <span class="ix-hint">optional</span></label>
                        <input class="ix-input ix-cs__file" id="c-files" name="attachments[]" type="file" multiple accept=".png,.jpg,.jpeg,.webp,.pdf,.txt" aria-describedby="c-files-h">
                        <p class="ix-hint" id="c-files-h">A screenshot helps with technical problems. Up to {{ $maxFiles }} files of {{ $maxMb }} MB each: PNG, JPG, WebP, PDF or plain text.</p>
                        @error('attachments')<p class="ix-error">{{ $message }}</p>@enderror
                        @error('attachments.*')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                </fieldset>

                <div class="ix-cs__send">
                    <button class="ix-btn ix-btn--primary ix-btn--lg" type="submit" x-bind:disabled="sending" x-bind:aria-busy="sending">
                        <span x-show="!sending">Send message</span><span x-show="sending" x-cloak>Sending…</span>
                    </button>
                    <p class="ix-hint">Your details are used only to answer you. See the <a href="{{ route('policy') }}">privacy policy</a>.</p>
                </div>
            </form>
        </section>

        <aside class="ix-cs__side" aria-labelledby="side-h">
            <img class="ix-cs__img" src="{{ $img('camps-bay-cafe-1600') }}" srcset="{{ $img('camps-bay-cafe-800') }} 800w, {{ $img('camps-bay-cafe-1600') }} 1600w" sizes="(max-width: 900px) 100vw, 50vw" alt="People gathered at a Cape Town outdoor cafe with the mountain behind them" width="1600" height="1067" decoding="async">
            <div class="ix-cs__scrim" aria-hidden="true"></div>
            <div class="ix-cs__sidecopy">
                <h2 id="side-h" class="ix-cs__sidetitle">We are here to help you keep moving forward.</h2>
                <p>A real person reads what you send. Tell us what went wrong or what you need, and we will point it to the people who can help.</p>
                <p class="ix-cs__eco">InfoDot is the home of the Dot ecosystem: connected platforms that help a business start, manage and grow. If one of them stops you, the others stay open.</p>
                <ul class="ix-cs__links" aria-label="More help">
                    <li><a href="{{ route('help') }}">Help centre: step-by-step answers</a></li>
                    <li><a href="{{ route('faqs') }}">Questions people ask</a></li>
                    <li><a href="{{ route('status') }}">Platform status</a></li>
                    <li><a href="{{ route('business-tools') }}">Browse the Dot platforms</a></li>
                    <li><a href="{{ route('security') }}">Report a security problem</a></li>
                    @auth<li><a href="{{ route('support.index') }}">Your earlier enquiries</a></li>@endauth
                </ul>
                <div class="ix-cs__mail">
                    <h3>Prefer to write by email?</h3>
                    <p>These go to the same people, but the form gives you a reference number and lets you follow the reply.</p>
                    <dl>
                        @foreach ($mailboxes as $address => $teams)
                            <div><dt>{{ implode(', ', $teams) }}</dt><dd><a href="mailto:{{ $address }}">{{ $address }}</a></dd></div>
                        @endforeach
                    </dl>
                </div>
            </div>
        </aside>
    </div>
</x-public-layout>
