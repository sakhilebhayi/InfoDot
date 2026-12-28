<x-app-layout title="Post a gig">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Post a gig for {{ $team->name }}</h1>
            <p class="ix-lede">Describe one small piece of work, what you will pay for it and when you need it. You pay only when you choose someone.</p>
        </div>
    </div>

    @if ($why)
        <p class="ix-alert" role="note">{{ $why }}</p>
        @if (! $team->isVerified())<p><a class="ix-btn" href="{{ route('business.edit', $team) }}">Go to the business page</a></p>@endif
    @else
        @error('gig')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
        <form class="ix-form ix-settings__body" method="post" action="{{ route('gigs.store', $team) }}">
            @csrf
            <section class="ix-settings__sec" aria-labelledby="what-h">
                <h2 id="what-h">The work</h2>
                <div class="ix-field">
                    <label class="ix-label" for="title">Title</label>
                    <input class="ix-input" id="title" name="title" maxlength="120" value="{{ old('title') }}" placeholder="Design a one-page price list for our salon" required>
                    @error('title')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="ix-field">
                    <label class="ix-label" for="category">Kind of work</label>
                    <select class="ix-select" id="category" name="category" required>
                        @foreach (config('gigs.categories') as $key => $words)<option value="{{ $key }}" @selected(old('category') === $key)>{{ $words }}</option>@endforeach
                    </select>
                </div>
                <div class="ix-field">
                    <label class="ix-label" for="brief">What exactly you need</label>
                    <textarea class="ix-textarea" id="brief" name="brief" rows="7" maxlength="3000" required>{{ old('brief') }}</textarea>
                    <p class="ix-hint">What to deliver, in what format, and what you will provide. A clear brief means fewer changes later.</p>
                    @error('brief')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                </div>
            </section>
            <section class="ix-settings__sec" aria-labelledby="pay-h" x-data="{ price: {{ (float) old('price', 0) }} }">
                <h2 id="pay-h">Pay and date</h2>
                <div class="ix-field">
                    <label class="ix-label" for="price">Price for the finished work, in rand</label>
                    <input class="ix-input" id="price" name="price" type="number" inputmode="decimal" step="1" min="{{ config('gigs.min_price_cents') / 100 }}" max="{{ config('gigs.max_price_cents') / 100 }}" value="{{ old('price') }}" x-model.number="price" required>
                    <p class="ix-hint">The earner receives this in full. InfoDot adds a {{ config('gigs.fee_percent') }}% fee on top<span x-show="price > 0" x-cloak>, so you will pay R<span x-text="(price * {{ 1 + config('gigs.fee_percent') / 100 }}).toFixed(2)"></span></span>.</p>
                    @error('price')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="ix-field">
                    <label class="ix-label" for="due_on">Needed by</label>
                    <input class="ix-input" id="due_on" name="due_on" type="date" min="{{ \App\Support\Processes\Rhythm::today()->addDay()->toDateString() }}" value="{{ old('due_on') }}" required>
                    @error('due_on')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Post the gig</button></div>
            </section>
        </form>
    @endif
</x-app-layout>
