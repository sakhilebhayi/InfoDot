            <section id="about" class="ix-settings__sec">
                <h2>About the business</h2>
                <form method="post" action="{{ route('business.update', $team) }}" class="ix-form">
                    @csrf
                    <div class="ix-form__row"><label class="ix-label" for="trading_name">Trading name</label><input class="ix-input" id="trading_name" name="trading_name" maxlength="160" value="{{ old('trading_name', $profile->trading_name) }}"></div>
                    <div class="ix-form__row"><label class="ix-label" for="industry">Industry</label><select class="ix-select" id="industry" name="industry">
                            <option value="">Not given</option>
                            @php $industryNow = old('industry', $profile->industry); @endphp
                            @if (filled($industryNow) && ! in_array($industryNow, $industries, true))<option value="{{ $industryNow }}" selected>{{ $industryNow }} (as given before)</option>@endif
                            @foreach ($industries as $name)<option value="{{ $name }}" @selected($industryNow === $name)>{{ $name }}</option>@endforeach
                        </select></div>
                    <div class="ix-form__row"><label class="ix-label" for="category">Category</label><select class="ix-select" id="category" name="category">
                            <option value="">Not given</option>
                            @php $categoryNow = old('category', $profile->category); @endphp
                            @if (filled($categoryNow) && ! $categories->contains('name', $categoryNow))<option value="{{ $categoryNow }}" selected>{{ $categoryNow }} (as given before)</option>@endif
                            @foreach ($categories as $c)<option value="{{ $c->name }}" @selected($categoryNow === $c->name)>{{ $c->name }}</option>@endforeach
                        </select></div>
                    <div class="ix-form__row"><label class="ix-label" for="industries_served">Industries served <span class="ix-hint">who your customers are</span></label><input class="ix-input" id="industries_served" name="industries_served" maxlength="300" value="{{ old('industries_served', $profile->industries_served) }}" placeholder="For example: Mining, agriculture, local government"></div>
                    <div class="ix-form__row"><label class="ix-label" for="products_services">More about what you offer <span class="ix-hint">optional; list each offering under Services and products</span></label><textarea class="ix-textarea" id="products_services" name="products_services" rows="3" maxlength="2000">{{ old('products_services', $profile->products_services) }}</textarea></div>

                    <h2 id="facts">Registry facts</h2>
                    <div class="ix-form__row"><label class="ix-label" for="location">Location</label><input class="ix-input" id="location" name="location" maxlength="160" value="{{ old('location', $profile->location) }}" placeholder="Town or city, province"></div>
                    <div class="ix-form__row"><label class="ix-label" for="regions">Service areas</label><input class="ix-input" id="regions" name="regions" maxlength="160" value="{{ old('regions', $profile->regions) }}" placeholder="Where you take work: provinces, towns or regions"></div>
                    <div class="ix-form__row"><label class="ix-label" for="billing_country">Billing country</label><div>@include('partials.country-select', ['id' => 'billing_country', 'name' => 'billing_country', 'value' => old('billing_country', $profile->billing_country)])<p class="ix-hint">Where invoices are issued to. Used only for invoices; it is never shown on the business page.</p></div></div>
                    <div class="ix-form__row"><label class="ix-label" for="vat_number">VAT number</label>@php $numbersCountry = \App\Support\Capture\Country::code($profile->registration_country); @endphp<div><input class="ix-input" id="vat_number" name="vat_number" maxlength="30" value="{{ old('vat_number', $profile->vat_number) }}" placeholder="Where applicable" autocomplete="off" spellcheck="false" aria-describedby="vat_number-hint" data-capture="vat{{ $numbersCountry ? ':'.$numbersCountry : '' }}" data-capture-url="{{ route('capture.preview') }}" @error('vat_number') aria-invalid="true" @enderror>@include('partials.capture-hint', ['field' => 'vat_number', 'id' => 'vat_number', 'words' => \App\Support\Capture\Identifier::vatHint($numbersCountry).' Used only for invoices; never shown on the business page.'])</div></div>
                    <div class="ix-form__row"><label class="ix-label" for="registration_number">Business registration number</label><div><input class="ix-input" id="registration_number" name="registration_number" maxlength="60" value="{{ old('registration_number', $profile->registration_number) }}" placeholder="Where applicable" autocomplete="off" spellcheck="false" aria-describedby="registration_number-hint" data-capture="registration" data-capture-url="{{ route('capture.preview') }}" @error('registration_number') aria-invalid="true" @enderror>@include('partials.capture-hint', ['field' => 'registration_number', 'id' => 'registration_number', 'words' => \App\Support\Capture\Identifier::registrationHint($numbersCountry)])</div></div>
                    <div class="ix-form__row"><label class="ix-label" for="registration_country">Country of registration</label>@include('partials.country-select', ['id' => 'registration_country', 'name' => 'registration_country', 'value' => old('registration_country', $profile->registration_country)])</div>
                    <div class="ix-form__row"><label class="ix-label" for="established_on">Established</label><input class="ix-input" type="date" id="established_on" name="established_on" max="{{ \App\Support\Processes\Rhythm::today()->toDateString() }}" value="{{ old('established_on', $profile->established_on?->toDateString()) }}"></div>
                    <div class="ix-form__row">
                        <label class="ix-label" for="size">Business size</label>
                        <select class="ix-select" id="size" name="size">
                            <option value="">Not given</option>
                            @if (filled($profile->size) && ! in_array($profile->size, \App\Models\TeamProfile::SIZE_BANDS, true))
                                <option value="{{ $profile->size }}" @selected(old('size', $profile->size) === $profile->size)>{{ $profile->size }} (as given before)</option>
                            @endif
                            @foreach (\App\Models\TeamProfile::SIZE_BANDS as $band)
                                <option value="{{ $band }}" @selected(old('size', $profile->size) === $band)>{{ $band }}</option>
                            @endforeach
                        </select>
                        <p class="ix-hint">People who work for the business, including you. The directory lets visitors filter by it.</p>
                    </div>

                    <h2 id="contact">Contact and links</h2>
                    <p class="ix-hint">Only the business’s own details belong here, never a person’s private number. Untick a detail to keep it on record but off the business page.</p>
                    @foreach ([['website', 'website', 'Website', 'text'], ['email', 'contact_email', 'Business email', 'email'], ['phone', 'contact_phone', 'Business phone', 'tel']] as [$key, $field, $label, $type])
                        <div class="ix-form__row">
                            <label class="ix-label" for="{{ $field }}">{{ $label }}</label>
                            <div>
                            <div class="ix-contactrow">
                                <input class="ix-input" type="{{ $type }}" id="{{ $field }}" name="{{ $field }}" maxlength="{{ $key === 'phone' ? 40 : 255 }}" value="{{ old($field, $profile->{$field}) }}" @if($key === 'website') inputmode="url" autocomplete="url" autocapitalize="none" spellcheck="false" aria-describedby="website-hint" data-capture="web" data-capture-url="{{ route('capture.preview') }}" @error('website') aria-invalid="true" @enderror @endif @if($key === 'phone') inputmode="tel" autocomplete="tel" aria-describedby="contact_phone-hint" data-capture="phone:{{ $profile->phoneCountry() }}" data-capture-url="{{ route('capture.preview') }}" @error('contact_phone') aria-invalid="true" @enderror @endif>
                                <input type="hidden" name="public_contact[{{ $key }}]" value="0">
                                <label class="ix-choice__chk"><input type="checkbox" name="public_contact[{{ $key }}]" value="1" @checked(old('public_contact.'.$key, $profile->shows($key)))> Show on the page</label>
                            </div>
                            @if ($key === 'website')
                                @include('partials.capture-hint', ['field' => 'website', 'id' => 'website', 'words' => \App\Support\Capture\WebAddress::HINT])
                            @elseif ($key === 'phone')
                                @include('partials.capture-hint', ['field' => 'contact_phone', 'id' => 'contact_phone', 'words' => \App\Support\Capture\Phone::hint($profile->phoneCountry())])
                            @endif
                            </div>
                        </div>
                    @endforeach
                    @foreach (\App\Models\TeamProfile::LINK_KEYS as $key)
                        <div class="ix-form__row">
                            <label class="ix-label" for="links_{{ $key }}">{{ \App\Support\Capture\SocialProfile::label($key) }}</label>
                            <div>
                            <input class="ix-input" type="text" inputmode="url" autocapitalize="none" spellcheck="false" id="links_{{ $key }}" name="links[{{ $key }}]" maxlength="255" value="{{ old('links.'.$key, $profile->links[$key] ?? '') }}" aria-describedby="links_{{ $key }}-hint" data-capture="social:{{ $key }}" data-capture-url="{{ route('capture.preview') }}" @error('links.'.$key) aria-invalid="true" @enderror>
                            @include('partials.capture-hint', ['field' => 'links.'.$key, 'id' => 'links_'.$key, 'words' => \App\Support\Capture\SocialProfile::hint($key)])
                            </div>
                        </div>
                    @endforeach
                    <input type="hidden" name="public_contact[links]" value="0">
                    <label class="ix-choice__chk"><input type="checkbox" name="public_contact[links]" value="1" @checked(old('public_contact.links', $profile->shows('links')))> Show these links on the page</label>

                    <button type="submit" class="ix-btn ix-btn--primary">Save the profile</button>
                </form>
            </section>
