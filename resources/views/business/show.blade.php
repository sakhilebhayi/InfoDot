<x-app-layout :title="$team->name">
    @php
        $profile ??= null;
        $links = $profile?->shows('links') ? array_filter($profile->links ?? []) : [];
        $facts = array_filter([
            'Type' => \App\Models\TeamProfile::BUSINESS_TYPES[$profile?->business_type] ?? null,
            'Industry' => $profile?->industry,
            'Category' => $profile?->category,
            'Location' => $profile?->location,
            'Service areas' => $profile?->regions,
            'Established' => $profile?->established_on?->format('Y'),
            'Size' => $profile?->size,
            // Members see it whole; everyone else sees enough to recognise it, not to reuse it (R-29 §26).
            'Registration no.' => $profile?->registration_number
                ? ($isMember ? $profile->registration_number : str_repeat('•', max(0, mb_strlen($profile->registration_number) - 3)).mb_substr($profile->registration_number, -3))
                : null,
            'Registered in' => $profile?->registration_country,
        ]);
        // Contact actions use only what the business itself chose to publish (R-33 §5B, §11).
        $phone = $profile?->contact_phone && $profile->shows('phone') ? $profile->contact_phone : null;
        $tel = $phone ? preg_replace('/[^0-9+]/', '', $phone) : null;
        $email = $profile?->contact_email && $profile->shows('email') ? $profile->contact_email : null;
        $website = $profile?->website && $profile->shows('website') ? $profile->website : null;
        $where = $profile?->location;
        $addressed = $team->locations->first(fn ($l) => $l->show_address && $l->address);
        $mapUrl = $addressed?->mapUrl($team->name)
            ?? ($where ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($team->name.', '.$where) : null);
        $hidden = $canEdit ? collect(\App\Models\TeamProfile::CONTACT_FIELDS)->filter(fn ($label, $key) => ! $profile?->shows($key))->values() : collect();
        $public = $profile?->visibility === \App\Models\TeamProfile::PUBLIC;
        $sectionNo = 0;
        $no = function () use (&$sectionNo) { return str_pad((string) ++$sectionNo, 2, '0', STR_PAD_LEFT); };
        $products = $team->services->where('kind', 'product');
        $services = $team->services->where('kind', '!=', 'product');
        $standing = $team->standing;
        // A demonstration business (R-49) is shown to people, never offered to a search engine.
        $demo = app(\App\Services\Demo\DemoRegistry::class)->has($team);
    @endphp

    @push('meta')
        @if ($profile?->description)<meta name="description" content="{{ \Illuminate\Support\Str::limit($profile->description, 155) }}">@endif
        @if ($public && ! $preview && ! $demo)
            <link rel="canonical" href="{{ route('business.show', $team) }}">
            {{-- What a chat or a feed shows when the page is passed on: the name, what the business does, its logo. --}}
            <meta property="og:site_name" content="InfoDot">
            <meta property="og:type" content="website">
            <meta property="og:title" content="{{ $team->name }}">
            @if ($profile?->description)<meta property="og:description" content="{{ \Illuminate\Support\Str::limit($profile->description, 155) }}">@endif
            <meta property="og:url" content="{{ route('business.show', $team) }}">
            @if ($logo)<meta property="og:image" content="{{ route('attachments.show', $logo) }}">@endif
            <meta name="twitter:card" content="summary">
        @else
            {{-- Only real businesses listed for everyone may be indexed. --}}
            <meta name="robots" content="noindex">
        @endif
    @endpush

    @if ($preview)
        <div class="ix-previewbar" role="status">
            <p><b>Preview: this is the page as someone outside {{ $team->name }} sees it.</b>
                @if ($profile?->visibility === \App\Models\TeamProfile::PRIVATE) Right now the business is set to “only this business”, so nobody outside it can open the page at all.
                @elseif ($profile?->visibility === \App\Models\TeamProfile::MEMBERS) Right now only people signed in to InfoDot can open it.
                @else Anyone can open it, signed in or not. @endif
            </p>
            <a class="ix-btn ix-btn--sm" href="{{ route('business.show', $team) }}">Leave the preview</a>
        </div>
    @endif

    @if ($isMember && $team->isRestricted())
        <div class="ix-previewbar" role="status">
            <p><b>{{ $team->name }} is out of the directory while InfoDot reviews it.</b> Only people in your company can open this page for now.</p>
            @if ($canEdit)<a class="ix-btn ix-btn--sm" href="{{ route('business.standing', $team) }}">Why, and how to respond</a>@endif
        </div>
    @endif

    <div class="ix-biz">
        <figure class="ix-biz__yard">
            @if ($cover)
                <img class="ix-biz__cover" src="{{ route('attachments.show', $cover) }}" alt="{{ $team->name }} — cover photograph" width="{{ $cover->meta['width'] ?? 1600 }}" height="{{ $cover->meta['height'] ?? 500 }}">
            @else
                <div class="ix-biz__field" aria-hidden="true"><span>{{ $team->code ?: 'IDNT' }}</span></div>
            @endif
            <figcaption class="ix-biz__plate">
                <span class="ix-biz__logo" @if(!$logo) aria-hidden="true" @endif>
                    @if ($logo)
                        <img src="{{ route('attachments.show', $logo) }}" alt="{{ $team->name }} logo" width="96" height="96">
                    @else
                        {{ mb_substr(trim($team->name), 0, 1) }}
                    @endif
                </span>
                <div class="ix-biz__who">
                    <div class="ix-biz__name">
                        <h1 class="ix-h1">{{ $team->name }}</h1>
                        <x-business-badge :team="$team" />
                        <x-demo-mark :of="$team" />
                    </div>
                    <p class="ix-biz__meta">
                        @if ($team->code)<span class="ix-ref">{{ $team->code }}</span>@endif
                        @if ($profile?->trading_name && $profile->trading_name !== $team->name)<span>trading as {{ $profile->trading_name }}</span>@endif
                        @if ($profile?->industry)<span>{{ $profile->industry }}</span>@endif
                        @if ($where)<span>{{ $where }}</span>@endif
                    </p>
                    @if ($team->categories->isNotEmpty())
                        <ul class="ix-bizcard__tags" aria-label="Categories">
                            @foreach ($team->categories as $c)<li class="is-cat"><a href="{{ route('businesses.index', ['category' => $c->slug]) }}">{{ $c->name }}</a></li>@endforeach
                        </ul>
                    @endif
                </div>
                @include('business.show._actions')
            </figcaption>
        </figure>

        <div class="ix-biz__cols">
            <div class="ix-biz__main">
                @include('business.show._announcements')

                @include('business.show._about')

                @include('business.show._offer')

                @include('business.show._projects')

                @include('business.show._locations')

                @include('business.show._gallery')

                @include('business.show._brochures')

                @include('business.show._knowledge')

                @include('business.show._similar')

                @if ($sectionNo === 0)
                    <div class="ix-empty">
                        <h2>{{ $team->name }} has not filled in its profile yet</h2>
                        <p>@if ($canEdit)Say what the business does, where it operates and what it looks like — that is what people here see first.@else This business has not said anything about itself yet.@endif</p>
                        @if ($canEdit)<a href="{{ route('business.edit', $team) }}" class="ix-btn ix-btn--primary">Fill in the profile</a>@endif
                    </div>
                @endif
            </div>

            <aside class="ix-biz__rail" aria-label="Business facts">
                @include('business.show._facts')

                @include('business.show._contact')

                @include('business.show._share')

                @include('business.show._trust')

                @include('business.show._enquire')
            </aside>
        </div>

        @guest
            @if ($public && ! $demo)
                <p class="ix-madeon">{{ $team->name }} made this page on InfoDot. <a href="{{ route('register') }}">Make one for your business, free</a></p>
            @endif
        @endguest
    </div>
</x-app-layout>
