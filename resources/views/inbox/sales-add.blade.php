{{-- Business Operating System R7, behind its switch: someone who asked in another way than through InfoDot. --}}
<x-app-layout title="Add someone to sales">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Add someone to sales</h1>
            <p class="ix-lede">For a person who asked {{ $team->name }} about buying something, by phone, in person or another way. InfoDot does not contact them.</p>
        </div>
        <a href="{{ route('business.inbox.sales', $team) }}" class="ix-btn ix-btn--ghost">Back to sales</a>
    </div>

    @if ($errors->any())<div class="ix-error" role="alert"><p>{{ $errors->first() }}</p></div>@endif

    <form method="post" action="{{ route('business.inbox.sales.store', $team) }}" class="ix-form ix-compose">
        @csrf
        <div class="ix-form__row"><label class="ix-label" for="name">Their name</label><input class="ix-input" id="name" name="name" minlength="2" maxlength="120" required autocomplete="off" value="{{ old('name') }}"></div>
        <div class="ix-form__row"><label class="ix-label" for="phone">Phone number <span class="ix-hint">this, or an email address</span></label><input class="ix-input" type="tel" id="phone" name="phone" maxlength="40" autocomplete="off" value="{{ old('phone') }}"></div>
        <div class="ix-form__row">
            <label class="ix-label" for="email">Email address <span class="ix-hint">this, or a phone number</span></label><input class="ix-input" type="email" id="email" name="email" maxlength="190" autocomplete="off" value="{{ old('email') }}">
        </div>
        <div class="ix-form__row">
            <label class="ix-label" for="source">How they asked</label>
            <select class="ix-select" id="source" name="source" required>
                <option value="">Choose one</option>
                @foreach (\App\Models\Enquiry::LEAD_SOURCES as $key => $label)<option value="{{ $key }}" @selected(old('source') === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="ix-form__row"><label class="ix-label" for="subject">What they want</label><input class="ix-input" id="subject" name="subject" minlength="3" maxlength="160" required value="{{ old('subject') }}" placeholder="For example: Two wardrobes for a flat"></div>
        <div class="ix-form__row">
            <label class="ix-label" for="category">What it is about</label>
            <select class="ix-select" id="category" name="category" required>
                @foreach (\App\Services\Enquiries\SalesPipeline::KINDS as $key)<option value="{{ $key }}" @selected(old('category', 'quote') === $key)>{{ config('enquiries.categories.'.$key) }}</option>@endforeach
            </select>
        </div>
        @include('inbox._sale-figures', ['value' => null, 'month' => null, 'way' => null, 'row' => 'ix-form__row'])
        <div class="ix-form__row"><label class="ix-label" for="note">Note <span class="ix-hint">optional</span></label><textarea class="ix-textarea" id="note" name="note" rows="4" maxlength="{{ config('enquiries.max_length') }}">{{ old('note') }}</textarea></div>
        <p class="ix-hint">Add only people who asked you themselves, and tell them you are keeping their details to answer them. Do not write ID numbers, card numbers or health details. Only you, the owner, administrators and anyone it is given to can see this. InfoDot removes the person's details {{ config('enquiries.lead_months') }} months after the last change.</p>
        <div><button type="submit" class="ix-btn ix-btn--primary">Add to sales</button></div>
    </form>
</x-app-layout>
