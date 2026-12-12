            <section id="directory" class="ix-settings__sec">
                <h2>Directory listing</h2>
                <p class="ix-hint">Who can find {{ $team->name }} in the <a href="{{ route('businesses.index') }}">Business Network</a> and open its page. People in your company always can.</p>
                @php
                    $listing = $team->listing();
                @endphp
                @if ($listing['listed'])
                    <p class="ix-alert" role="note"><b>Listed.</b> {{ $listing['audience'] === \App\Models\TeamProfile::PUBLIC ? 'Anyone can find '.$team->name.' in the Business Network, signed in or not.' : 'People signed in to InfoDot can find '.$team->name.' in the Business Network.' }}</p>
                @else
                    <div class="ix-alert" role="note">
                        <p><b>Not listed yet.</b> To put {{ $team->name }} in the Business Network:</p>
                        <ul class="list-disc pl-5">
                            @if (in_array('visibility', $listing['missing'], true))<li>Choose Anyone or InfoDot users below. At the moment only people in your company can see it.</li>@endif
                            @if (in_array('description', $listing['missing'], true))<li>Say what the business does, in the box below.</li>@endif
                            @if (in_array('restricted', $listing['missing'], true))<li>InfoDot is reviewing the business. <a href="{{ route('business.standing', $team) }}">Why, and how to respond</a>.</li>@endif
                        </ul>
                    </div>
                @endif
                <form method="post" action="{{ route('business.directory', $team) }}" class="ix-form">
                    @csrf
                    <fieldset class="ix-choice">
                        <legend class="ix-label">Who can see the business</legend>
                        @foreach (\App\Models\TeamProfile::VISIBILITY as $value => $label)
                            <label class="ix-choice__opt">
                                <input type="radio" name="visibility" value="{{ $value }}" @checked(old('visibility', $profile->visibility ?? \App\Models\TeamProfile::PRIVATE) === $value)>
                                <span><b>{{ \Illuminate\Support\Str::before($label, ' — ') }}</b><span class="ix-hint">{{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::after($label, ' — ')) }}</span></span>
                            </label>
                        @endforeach
                    </fieldset>
                    <p class="ix-hint">Whatever you choose, InfoDot never shows your people’s own accounts, personal numbers or staff contact details. People reach the business through the details you publish below.</p>

                    <div class="ix-form__row"><label class="ix-label" for="description">What the business does <span class="ix-hint">a business is listed once it says this</span></label><textarea class="ix-textarea" id="description" name="description" rows="5" maxlength="2000">{{ old('description', $profile->description) }}</textarea></div>

                    <div class="ix-form__row">
                        <label class="ix-label" for="business_type">Type of business</label>
                        <select class="ix-select" id="business_type" name="business_type">
                            <option value="">Not stated</option>
                            @foreach (\App\Models\TeamProfile::BUSINESS_TYPES as $value => $label)
                                <option value="{{ $value }}" @selected(old('business_type', $profile->business_type) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <fieldset class="ix-choice">
                        <legend class="ix-label">Categories <span class="ix-hint">up to three — where a customer would look first</span></legend>
                        <div class="ix-choice__grid">
                            @foreach ($categories as $c)
                                <label class="ix-choice__chk"><input type="checkbox" name="categories[]" value="{{ $c->id }}" @checked(in_array($c->id, old('categories', $chosen)))> {{ $c->name }}</label>
                            @endforeach
                        </div>
                    </fieldset>

                    <input type="hidden" name="accepts_enquiries" value="0">
                    <label class="ix-choice__chk"><input type="checkbox" name="accepts_enquiries" value="1" @checked(old('accepts_enquiries', $profile->accepts_enquiries ?? true))> Let people message the business through InfoDot (<a href="{{ route('business.inbox', $team) }}">the inbox</a>)</label>

                    <button type="submit" class="ix-btn ix-btn--primary">Save the listing</button>
                </form>
            </section>
