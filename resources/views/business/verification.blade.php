<x-app-layout>
    @php
        $focus = $open ?? $standing ?? $latest;
        $state = $focus?->status;
        [$mark, $tone, $headline, $explain] = match (true) {
            $standing?->isCurrent() && ! $open => ['Verified', 'ok', 'InfoDot verified '.$team->name, 'The approval plate is on the business page. Review is due by '.$standing->expires_at->format('j F Y').'; renewal opens a month before.'],
            $state === \App\Models\BusinessVerification::PENDING => ['Submitted', 'wait', 'Your application is with InfoDot', 'A reviewer who is not part of your business will look at it. You can still add documents or confirm an official email meanwhile.'],
            $state === \App\Models\BusinessVerification::UNDER_REVIEW && $focus->verified_at === null => ['In review', 'wait', 'A reviewer is looking at your application', 'You can still add documents. You will hear in your notices when there is a decision.'],
            $state === \App\Models\BusinessVerification::UNDER_REVIEW => ['In review', 'wait', 'Your verified details changed', 'The business changed its name, registration details or website after it was verified, so the plate is off until a reviewer confirms the new details. Nothing is needed from you unless InfoDot asks.'],
            $state === \App\Models\BusinessVerification::INFO_REQUIRED => ['More info', 'wait', 'InfoDot needs more from you', 'Read the note below, add what is asked for, then send the application back.'],
            $state === \App\Models\BusinessVerification::SUSPENDED => ['Suspended', 'stop', 'Verification is suspended', 'The plate is off while InfoDot looks into something. The reason is below.'],
            $state === \App\Models\BusinessVerification::REVOKED => ['Revoked', 'stop', 'Verification was withdrawn', 'The reason is below. You can apply again with fresh evidence.'],
            $state === \App\Models\BusinessVerification::REJECTED => ['Not approved', 'stop', 'The last application was not approved', 'The reason is below. You can apply again with what was missing.'],
            $state === \App\Models\BusinessVerification::EXPIRED => ['Lapsed', 'muted', 'Verification has lapsed', 'Verification lasts a year so it stays true. Apply again to renew it.'],
            default => ['Unverified', 'muted', $team->name.' is not verified yet', 'Verification shows people on InfoDot that this account really is the business it says it is.'],
        };
        $toneClass = ['ok' => 'ix-vstate__mark--ok', 'wait' => 'ix-vstate__mark--wait', 'stop' => 'ix-vstate__mark--stop', 'muted' => ''][$tone];
        $sections = array_values(array_filter([
            $open ? ['application', 'Your application'] : null,
            $open ? ['email', 'Official email'] : null,
            $canApply ? ['meaning', 'What verification means'] : null,
            $canApply ? ['apply', ($standing ? 'Apply again' : 'Apply')] : null,
            ['linked', 'Linked businesses'],
            ($alerts->isNotEmpty() || $standing?->isCurrent()) ? ['identity', 'Identity alerts'] : null,
            ['history', 'History'],
        ]));
    @endphp

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Verification</h1>
            <p class="ix-lede">Evidence-based verification of <b>{{ $team->name }}</b> by InfoDot. <a href="{{ route('business.show', $team) }}">Open the business page</a>.</p>
        </div>
    </div>

    @if (session('status'))
        <p class="ix-alert" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="ix-error" role="alert"><p>{{ $errors->first() }}</p></div>
    @endif

    <section class="ix-vstate" aria-labelledby="vstate-h">
        <span class="ix-vstate__mark {{ $toneClass }}" aria-hidden="true">{{ $mark }}</span>
        <div>
            <h2 id="vstate-h">{{ $headline }}</h2>
            <p>{{ $explain }}</p>
        </div>
        @if ($extraCheck)
            <p class="ix-vstate__msg"><b>An extra check applies</b>Details on this account match another business that InfoDot has verified. That is often innocent — a branch, a franchise, a shared group brand. If you are related, ask that business to confirm the link under Linked businesses; otherwise a reviewer looks at both before this business can be verified.</p>
        @endif
        @if ($focus?->message_to_applicant && in_array($state, [\App\Models\BusinessVerification::INFO_REQUIRED, \App\Models\BusinessVerification::REJECTED, \App\Models\BusinessVerification::SUSPENDED, \App\Models\BusinessVerification::REVOKED], true))
            <p class="ix-vstate__msg"><b>From the InfoDot reviewer</b>{{ $focus->message_to_applicant }}</p>
        @endif
    </section>

    <div class="ix-settings">
        <nav class="ix-settings__index" aria-label="Verification sections">
            @foreach ($sections as $i => [$id, $label])
                <a href="#{{ $id }}"><span class="ix-settings__no">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="ix-settings__body">
            @if ($open)
                <section id="application" class="ix-settings__sec">
                    <h2>Your application</h2>
                    <dl class="ix-biz__facts">
                        <div><dt>Registered name</dt><dd>{{ $open->registered_name }}</dd></div>
                        @if ($open->trading_name)<div><dt>Trading as</dt><dd>{{ $open->trading_name }}</dd></div>@endif
                        <div><dt>Kind</dt><dd>{{ \App\Models\BusinessVerification::CATEGORIES[$open->category] ?? $open->category }}</dd></div>
                        @if ($open->registration_number)<div><dt>Registration no.</dt><dd>{{ $open->registration_number }}</dd></div>@endif
                        <div><dt>Registered in</dt><dd>{{ $open->registration_country }}</dd></div>
                        @if ($open->website)<div><dt>Website</dt><dd>{{ $open->website }}</dd></div>@endif
                        <div><dt>Applied by</dt><dd>{{ $open->applicant?->name ?? '—' }}, {{ $open->applicant_role }}</dd></div>
                        <div><dt>Submitted</dt><dd>{{ $open->created_at->format('j F Y') }}</dd></div>
                    </dl>

                    <h3 class="ix-vsub">Documents</h3>
                    <ul class="ix-evidence">
                        @foreach ($open->evidence as $doc)
                            <li>
                                <span class="material-symbols-rounded" aria-hidden="true">{{ $doc->kind === 'pdf' ? 'description' : 'image' }}</span>
                                <span class="ix-evidence__name">{{ $doc->name }}<small>{{ $doc->caption }}</small></span>
                                <a href="{{ route('attachments.show', $doc) }}" class="ix-btn ix-btn--ghost ix-btn--sm" target="_blank" rel="noopener">Open</a>
                            </li>
                        @endforeach
                    </ul>

                    @if ($open->evidence->count() < config('verification.max_evidence_files'))
                        <form method="post" action="{{ route('business.verification.evidence', $team) }}" enctype="multipart/form-data" class="ix-form ix-vgap">
                            @csrf
                            <div class="ix-evrow">
                                <div class="ix-field">
                                    <label class="ix-label" for="add-label">What it is</label>
                                    <select id="add-label" name="evidence[0][label]" class="ix-select">
                                        @foreach ($labels as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="ix-field">
                                    <label class="ix-label" for="add-file">Document (PDF or image)</label>
                                    <input id="add-file" type="file" name="evidence[0][file]" accept="application/pdf,image/jpeg,image/png,image/webp" required class="ix-input">
                                </div>
                            </div>
                            <div><button type="submit" class="ix-btn">Add the document</button></div>
                        </form>
                    @endif

                    <div class="ix-vbtns">
                        @if ($open->status === \App\Models\BusinessVerification::INFO_REQUIRED)
                            <form method="post" action="{{ route('business.verification.resubmit', $team) }}">@csrf<button type="submit" class="ix-btn ix-btn--primary">Send it back to InfoDot</button></form>
                        @endif
                        <form method="post" action="{{ route('business.verification.withdraw', $team) }}" data-confirm="Withdraw this application? You can apply again later.">@csrf<button type="submit" class="ix-btn ix-btn--ghost">Withdraw the application</button></form>
                    </div>
                </section>

                <section id="email" class="ix-settings__sec">
                    <h2>Official email</h2>
                    @if ($open->official_email_confirmed_at)
                        <p><span class="ix-chip ix-chip--done">Confirmed</span> The business controls <b>{{ $open->official_email }}</b> (confirmed {{ $open->official_email_confirmed_at->format('j M Y') }}).</p>
                    @else
                        <p class="ix-hint">Optional, and one of the checks a reviewer can count. We send a code to an address at the business’s own website domain{{ $open->websiteHost() ? ' ('.$open->websiteHost().')' : '' }}. Gmail, Outlook and other free mailboxes cannot show that.</p>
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
            @endif

            @if ($canApply)
                <section id="meaning" class="ix-settings__sec">
                    <h2>What verification means</h2>
                    <p class="ix-biz__prose ix-vflush">A person at InfoDot who is not part of your business reviews what you send. Approval needs at least two confirmed checks, and one of them is always a review of registration or founding documents:</p>
                    <ul class="ix-trust__checks">
                        @foreach (\App\Models\BusinessVerification::CHECKS as $label)<li>{{ $label }}</li>@endforeach
                    </ul>
                    <p class="ix-hint ix-vgap">InfoDot does not check company registries or telephone numbers automatically — nothing like that is connected, so the plate never claims it. Verification lasts a year. Changing the business’s name, registration details or website sends it back for a quick review.</p>
                    <p class="ix-hint">Who sees your documents: only your business’s owner and administrators, and InfoDot reviewers. They are never public, and are deleted a year after an application is closed. Please do not send ID documents unless a reviewer asks.</p>
                </section>

                <section id="apply" class="ix-settings__sec">
                    <h2>{{ $standing ? 'Apply again' : 'Apply' }}</h2>
                    <form method="post" action="{{ route('business.verification.store', $team) }}" enctype="multipart/form-data" class="ix-form">
                        @csrf
                        <div class="ix-form__row">
                            <div class="ix-field">
                                <label class="ix-label" for="category">What kind of business</label>
                                <select id="category" name="category" class="ix-select" required>
                                    @foreach (\App\Models\BusinessVerification::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>@endforeach
                                </select>
                            </div>
                            <div class="ix-field">
                                <label class="ix-label" for="registration_country">Registered in</label>
                                @include('partials.country-select', ['id' => 'registration_country', 'name' => 'registration_country', 'required' => true, 'fresh' => true, 'value' => old('registration_country', $profile?->registration_country ?? \App\Support\Capture\Country::name(\App\Support\Capture\Country::HOME))])
                            </div>
                        </div>
                        <div class="ix-form__row">
                            <div class="ix-field">
                                <label class="ix-label" for="registered_name">Registered name</label>
                                <input id="registered_name" name="registered_name" class="ix-input" maxlength="160" required value="{{ old('registered_name', $team->name) }}">
                            </div>
                            <div class="ix-field">
                                <label class="ix-label" for="trading_name">Trading name, if different</label>
                                <input id="trading_name" name="trading_name" class="ix-input" maxlength="160" value="{{ old('trading_name', $profile?->trading_name) }}">
                            </div>
                        </div>
                        <div class="ix-form__row">
                            <div class="ix-field">
                                <label class="ix-label" for="registration_number">Registration number</label>
                                <input id="registration_number" name="registration_number" class="ix-input" maxlength="60" value="{{ old('registration_number', $profile?->registration_number) }}" placeholder="e.g. 2019/123456/07" autocomplete="off" spellcheck="false" aria-describedby="registration_number-hint" data-capture="registration" data-capture-url="{{ route('capture.preview') }}" @error('registration_number') aria-invalid="true" @enderror>
                                @include('partials.capture-hint', ['field' => 'registration_number', 'id' => 'registration_number', 'words' => 'Needed for a registered company: in South Africa it looks like 2019/123456/07, from your CIPC certificate. Sole proprietors and informal businesses can leave it empty.'])
                            </div>
                            <div class="ix-field">
                                <label class="ix-label" for="website">Website</label>
                                <input id="website" type="text" inputmode="url" autocomplete="url" autocapitalize="none" spellcheck="false" name="website" class="ix-input" maxlength="255" value="{{ old('website', $profile?->website) }}" aria-describedby="website-hint" data-capture="web" data-capture-url="{{ route('capture.preview') }}" @error('website') aria-invalid="true" @enderror>
                                @include('partials.capture-hint', ['field' => 'website', 'id' => 'website', 'words' => \App\Support\Capture\WebAddress::HINT])
                            </div>
                        </div>
                        <div class="ix-form__row">
                            <div class="ix-field">
                                <label class="ix-label" for="phone">Business telephone</label>
                                <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" class="ix-input" maxlength="40" value="{{ old('phone', $profile?->contact_phone) }}" aria-describedby="phone-hint" data-capture="phone:{{ $profile?->phoneCountry() ?? \App\Support\Capture\Country::HOME }}" data-capture-url="{{ route('capture.preview') }}" @error('phone') aria-invalid="true" @enderror>
                                @include('partials.capture-hint', ['field' => 'phone', 'id' => 'phone', 'words' => \App\Support\Capture\Phone::hint($profile?->phoneCountry())])
                            </div>
                            <div class="ix-field">
                                <label class="ix-label" for="address">Operating address</label>
                                <input id="address" name="address" class="ix-input" maxlength="500" value="{{ old('address', $profile?->location) }}">
                            </div>
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="applicant_role">Your role at the business</label>
                            <input id="applicant_role" name="applicant_role" class="ix-input" maxlength="80" required value="{{ old('applicant_role') }}" placeholder="Director, owner, company secretary…">
                        </div>

                        <fieldset class="ix-field ix-vfieldset">
                            <legend class="ix-label">Documents (PDF or image, up to {{ config('verification.max_evidence_files') }})</legend>
                            <div class="ix-evrows">
                                @foreach ([['registration', true], ['authority', false], ['address', false]] as $i => [$label, $required])
                                    <div class="ix-evrow">
                                        <select name="evidence[{{ $i }}][label]" class="ix-select" aria-label="Document {{ $i + 1 }}: what it is">
                                            @foreach ($labels as $key => $text)<option value="{{ $key }}" @selected($key === $label)>{{ $text }}</option>@endforeach
                                        </select>
                                        <input type="file" name="evidence[{{ $i }}][file]" accept="application/pdf,image/jpeg,image/png,image/webp" class="ix-input" aria-label="Document {{ $i + 1 }}: file" @required($required)>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>

                        <label class="ix-vdeclare">
                            <input type="checkbox" name="declaration" value="1" required>
                            <span>I am authorised to act for {{ $team->name }}, and what I send is true and belongs to this business.</span>
                        </label>

                        <div><button type="submit" class="ix-btn ix-btn--primary">Send the application</button></div>
                    </form>
                </section>
            @endif

            <section id="linked" class="ix-settings__sec">
                <h2>Linked businesses</h2>
                <p class="ix-hint">Branches, subsidiaries, franchises, distributors and staff accounts of a verified business share its name or branding legitimately. A link is confirmed by the verified business — then sharing is expected, not suspicious.</p>
                @if ($outgoing->isEmpty() && $incoming->isEmpty())
                    <p class="ix-hint">No links yet.</p>
                @else
                    <ul class="ix-evidence">
                        @foreach ($outgoing as $link)
                            <li>
                                <span class="material-symbols-rounded" aria-hidden="true">north_east</span>
                                <span class="ix-evidence__name">{{ $team->name }} is a {{ strtolower($kinds[$link->kind] ?? $link->kind) }} of <a href="{{ route('business.show', $link->parent) }}">{{ $link->parent->name }}</a><small>{{ $link->status === 'confirmed' ? 'Confirmed by '.$link->parent->name.' on '.$link->decided_at?->format('j M Y') : 'Waiting for '.$link->parent->name.' to confirm' }}</small></span>
                                <form method="post" action="{{ route('business.relationships.end', [$team, $link]) }}" data-confirm="{{ $link->status === 'pending' ? 'Withdraw this request? The other business is told.' : 'End this link? The other business is told.' }}" data-confirm-label="{{ $link->status === 'pending' ? 'Withdraw' : 'End link' }}">@csrf @method('DELETE')<button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">{{ $link->status === 'pending' ? 'Withdraw' : 'End link' }}</button></form>
                            </li>
                        @endforeach
                        @foreach ($incoming as $link)
                            <li>
                                <span class="material-symbols-rounded" aria-hidden="true">south_west</span>
                                <span class="ix-evidence__name"><a href="{{ route('business.show', $link->team) }}">{{ $link->team->name }}</a> says it is a {{ strtolower($kinds[$link->kind] ?? $link->kind) }} of {{ $team->name }}<small>{{ $link->status === 'confirmed' ? 'You confirmed this on '.$link->decided_at?->format('j M Y') : 'Asks you to confirm'.($link->note ? ': “'.$link->note.'”' : '') }}</small></span>
                                @if ($link->status === 'pending')
                                    <span class="ix-vbtns ix-vbtns--flush">
                                        <form method="post" action="{{ route('business.relationships.decide', [$team, $link, 'confirm']) }}">@csrf<button type="submit" class="ix-btn ix-btn--primary ix-btn--sm">Confirm</button></form>
                                        <form method="post" action="{{ route('business.relationships.decide', [$team, $link, 'decline']) }}">@csrf<button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Decline</button></form>
                                    </span>
                                @else
                                    <form method="post" action="{{ route('business.relationships.end', [$team, $link]) }}" data-confirm="{{ $link->status === 'pending' ? 'Withdraw this request? The other business is told.' : 'End this link? The other business is told.' }}" data-confirm-label="{{ $link->status === 'pending' ? 'Withdraw' : 'End link' }}">@csrf @method('DELETE')<button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">End link</button></form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                <h3 class="ix-vsub">Link this business to a verified one</h3>
                <form method="post" action="{{ route('business.relationships.claim', $team) }}" class="ix-form ix-vgap">
                    @csrf
                    <div class="ix-form__row">
                        <div class="ix-field">
                            <label class="ix-label" for="link-code">Its owner code</label>
                            <input id="link-code" name="code" class="ix-input ix-vcode__digits" maxlength="4" required value="{{ old('code') }}" placeholder="ACME" autocapitalize="characters">
                            <p class="ix-hint">The four letters on its business page.</p>
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="link-kind">{{ $team->name }} is its…</label>
                            <select id="link-kind" name="kind" class="ix-select">
                                @foreach ($kinds as $key => $label)<option value="{{ $key }}" @selected(old('kind') === $key)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="link-note">A note for them (optional)</label>
                        <input id="link-note" name="note" class="ix-input" maxlength="500" value="{{ old('note') }}" placeholder="e.g. Our Rustenburg branch, opened 2024">
                    </div>
                    <div><button type="submit" class="ix-btn">Ask them to confirm</button></div>
                </form>
            </section>

            @if ($alerts->isNotEmpty() || $standing?->isCurrent())
                <section id="identity" class="ix-settings__sec">
                    <h2>Identity alerts</h2>
                    <p class="ix-hint">Because {{ $team->name }} is verified, InfoDot compares every new or changed business account with it — names, registration number, website and branding. When an account matches closely, a reviewer looks at it, and you hear about it here. A match is not proof of anything: it is often a branch or a business with a similar name.</p>
                    @forelse ($alerts as $alert)
                        <div class="ix-vstate ix-vgap">
                            <span class="ix-vstate__mark {{ in_array($alert->level, ['high', 'critical'], true) ? 'ix-vstate__mark--stop' : 'ix-vstate__mark--wait' }}" aria-hidden="true">{{ $alert->level }}</span>
                            <div>
                                <h3 class="ix-vstate__h">“{{ $alert->subject->name }}” shares details with {{ $team->name }}</h3>
                                <p>Matching: {{ collect($alert->signals)->pluck('type')->map(fn ($t) => ['registration_number' => 'registration number', 'name_exact' => 'name', 'name_lookalike' => 'a look-alike name', 'name_similar' => 'a similar name', 'website' => 'website', 'contact_domain' => 'email domain', 'logo' => 'logo', 'cover' => 'cover photograph', 'same_country' => 'country'][$t] ?? $t)->implode(', ') }}. Found {{ $alert->created_at->format('j M Y') }}. {{ $alert->status === 'escalated' ? 'InfoDot is investigating.' : 'A reviewer is looking at it.' }}</p>
                                <p class="ix-hint">If it is your branch, franchise or staff account, ask it to send you a link request and confirm it above.</p>
                            </div>
                        </div>
                    @empty
                        <p class="ix-hint">No account matches {{ $team->name }} closely right now.</p>
                    @endforelse
                </section>
            @endif

            <section id="history" class="ix-settings__sec">
                <h2>History</h2>
                @php($events = $history->flatMap->events->sortByDesc('id')->take(30))
                @if ($events->isEmpty())
                    <p class="ix-hint">Nothing yet.</p>
                @else
                    <ol class="ix-vhist">
                        @foreach ($events as $e)
                            <li>
                                <time datetime="{{ $e->created_at->toIso8601String() }}">{{ $e->created_at->format('j M Y, H:i') }}</time>
                                <span>{{ [
                                    'submitted' => 'Application sent', 'evidence_added' => 'Document added', 'info_provided' => 'Sent back with more information',
                                    'withdrawn' => 'Withdrawn', 'email_code_sent' => 'Code sent to the official email', 'email_confirmed' => 'Official email confirmed',
                                    'review_started' => 'A reviewer started', 'info_requested' => 'InfoDot asked for more information', 'approved' => 'Verified',
                                    'rejected' => 'Not approved', 'reconfirmed' => 'New details confirmed', 'suspended' => 'Suspended', 'reinstated' => 'Reinstated',
                                    'revoked' => 'Revoked', 'identity_changed' => 'Verified details changed — back for review', 'expired' => 'Lapsed',
                                    'superseded' => 'Replaced by a renewal', 'evidence_purged' => 'Documents deleted after the retention period',
                                ][$e->event] ?? $e->event }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
