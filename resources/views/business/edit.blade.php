<x-app-layout>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Business profile</h1>
            <p class="ix-lede">How <b>{{ $team->name }}</b> shows up in the directory and on its own page. <a href="{{ route('business.show', $team) }}">Open the business page</a>, <a href="{{ route('business.show', [$team, 'as' => 'visitor']) }}">preview it as a visitor</a>, or see <a href="{{ route('business.insights', $team) }}">what it is doing for you</a>.</p>
        </div>
    </div>

    @if ($team->isRestricted())
        <div class="ix-previewbar" role="status"><p><b>{{ $team->name }} is out of the directory while InfoDot reviews it.</b> Your changes are saved as usual.</p><a class="ix-btn ix-btn--sm" href="{{ route('business.standing', $team) }}">Why, and how to respond</a></div>
    @endif

    @if (session('status'))
        <p class="ix-alert" role="status">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <div class="ix-error" role="alert">
            <p>{{ $errors->first() }}</p>
        </div>
    @endif

    <div class="ix-settings">
        <nav class="ix-settings__index" id="sections" aria-label="Profile sections">
            @foreach ([['directory', 'Directory listing'], ['logo', 'Logo'], ['cover', 'Cover photograph'], ['about', 'About the business'], ['facts', 'Registry facts'], ['contact', 'Contact and links'], ['services', 'Services and products'], ['portfolio', 'Portfolio'], ['locations', 'Locations'], ['announcements', 'Announcements'], ['gallery', 'Gallery'], ['brochures', 'Brochures'], ['managers', 'Who manages this'], ['changes', 'Recent changes'], ['standing', 'Standing and appeals'], ['featured', 'Featured placement']] as $i => [$id, $label])
                <a href="#{{ $id }}"><span class="ix-settings__no">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="ix-settings__body">
            @include('business.edit._directory')

            @include('business.edit._logo')

            @include('business.edit._cover')

            @include('business.edit._about')

            @include('business.edit._services')

            @include('business.edit._portfolio')

            @include('business.edit._locations')

            @include('business.edit._announcements')

            @include('business.edit._gallery')

            @include('business.edit._brochures')

            @include('business.edit._managers')

            @include('business.edit._standing')

            <section id="featured" class="ix-settings__sec">
                <h2>Featured placement</h2>
                <p class="ix-hint">A few businesses are shown at the top of the directory for up to {{ \App\Models\BusinessFeature::MAX_DAYS }} days. It is a placement, not a rating or a verification. <a href="{{ route('businesses.featured') }}">How featuring works</a>.</p>
                @if ($feature && $feature->status === 'active')
                    <p class="ix-alert" role="status">{{ $team->name }} is featured until {{ $feature->ends_at?->format('j M Y') }}.</p>
                @elseif ($feature)
                    <p class="ix-alert" role="status">You asked to be featured on {{ $feature->created_at->format('j M Y') }}. A reviewer will decide.</p>
                @else
                    @if ($lastFeature && $lastFeature->status === 'declined')<p class="ix-hint">Your last request was declined: {{ $lastFeature->decision_note }}</p>@endif
                    @if ($featureUnmet)
                        <p class="ix-hint">Before you can ask, the business needs to meet these:</p>
                        <ul class="ix-trust__checks">@foreach ($featureUnmet as $k)<li>{{ \App\Services\Directory\FeaturedPlacement::RULES[$k] }}</li>@endforeach</ul>
                    @else
                        <form method="post" action="{{ route('business.feature', $team) }}" class="ix-form">
                            @csrf
                            <div class="ix-form__row"><label class="ix-label" for="feature_reason">Anything the reviewer should know <span class="ix-hint">optional</span></label><textarea class="ix-textarea" id="feature_reason" name="reason" rows="2" maxlength="600"></textarea></div>
                            <button type="submit" class="ix-btn">Ask to be featured</button>
                        </form>
                    @endif
                @endif
            </section>

            <section id="changes" class="ix-settings__sec">
                <h2>Recent changes</h2>
                <p class="ix-hint">Every change to the business’s public presence is recorded with who made it. This record cannot be edited.</p>
                @if ($events->isEmpty())
                    <p class="ix-hint">Nothing recorded yet.</p>
                @else
                    <ol class="ix-ledger">
                        @foreach ($events as $e)
                            <li>
                                <time datetime="{{ $e->created_at->toIso8601String() }}">{{ $e->created_at->format('j M Y, H:i') }}</time>
                                <span><b>{{ $e->user?->name ?? 'Someone no longer on InfoDot' }}</b> {{ mb_strtolower($e->label()) }}@if ($e->detail): {{ $e->detail }}@endif</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
        {{-- Phones only (U-18): fourteen sections make a long page, so the way back to the index stays in reach at the foot of the screen. --}}
        <a class="ix-settings__up" href="#sections">Sections</a>
    </div>
</x-app-layout>
