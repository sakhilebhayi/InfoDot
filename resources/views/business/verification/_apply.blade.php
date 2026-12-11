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
