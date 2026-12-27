@props(['title' => 'InfoDot', 'band' => null, 'crumb' => null, 'trail' => [], 'canonical' => null, 'description' => null, 'landing' => false, 'motion' => null, 'reveal' => false, 'bleed' => false, 'toasts' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dot-roboto">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">
    @php($fullTitle = $title === 'InfoDot' ? 'InfoDot: business answers, processes and connected platforms' : $title.' · InfoDot')
    @php($metaDescription = $description ?? 'InfoDot brings together practical business knowledge, people who share what works, and digital tools that help you start, manage and grow your business.')
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    {{-- One address per page (R-17 §13): the canonical strips query strings so filters and trackers never split the page's identity.
         A page that is one of a numbered series (page 2 of a topic) names its own address instead ($canonical). --}}
    @php($canonicalUrl = $canonical ?? url()->current())
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta property="og:site_name" content="InfoDot">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta name="twitter:card" content="summary">
    @stack('meta')
    @include('partials.head-icons')
    @include('partials.head-dot-ui', ['part' => 'css', 'preload' => ! $landing])
    @include('partials.head-fonts', ['fonts' => ['icons']])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.head-dot-ui', ['part' => 'script'])
    @if ($landing || $motion || $reveal)
        {{-- Motion is added on top of a page that is complete without it: the flag is set before first paint only when the visitor has not asked for reduced motion. --}}
        {{-- Items that animate in start hidden. The timer here, not the motion script, brings them back: if that script is slow, blocked
             or broken, the page shows complete after 1.2 seconds instead of staying blank until it arrives. --}}
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) { document.documentElement.classList.add('has-motion'); window.__motionFailsafe = window.setTimeout(function () { document.documentElement.classList.add('motion-failsafe'); }, 1200); }</script>
        {!! \App\Support\OptionalVite::tags($motion ? 'resources/js/'.$motion.'.js' : ($reveal ? 'resources/js/pages.js' : 'resources/js/landing.js')) !!}
    @endif
    @livewireStyles
</head>
{{-- The shell for pages a visitor who is not signed in may open: the same top bar, band and footer as the app, without the company and the app tabs. --}}
<body class="ix" data-area="{{ $landing ? 'home' : ($motion ? 'platforms' : 'knowledge') }}" @if ($homeSeen = request()->attributes->get(\App\Support\HomepageVersions::SEEN)) data-home-shown="{{ $homeSeen }}" data-home-track="{{ url('/home/track') }}" @endif>
    <a href="#main" class="ix-skip">Skip to content</a>

    <div class="ix-shell">
        <x-ix.top-public :landing="$landing" />
        @include('partials.cookie-banner')

        @if ($band)
            <div class="ix-band">
                <div class="ix-band__inner">
                    <span class="ix-band__code">{{ $band }}</span>
                    <nav class="ix-crumbs" aria-label="Breadcrumb">
                        <a href="{{ url('/') }}">InfoDot</a>
                        <span class="material-symbols-rounded sep" aria-hidden="true">chevron_right</span>
                        {{-- The steps between home and this page, each [label, address] ($trail). --}}
                        @foreach ($trail as [$trailLabel, $trailUrl])
                            <a href="{{ $trailUrl }}">{{ $trailLabel }}</a>
                            <span class="material-symbols-rounded sep" aria-hidden="true">chevron_right</span>
                        @endforeach
                        <span class="here" aria-current="page">{{ $crumb ?? $title }}</span>
                    </nav>
                </div>
            </div>
        @endif

        <main id="main" @class(['ix-page' => ! $landing && ! $motion && ! $bleed, 'ix-bleed' => $bleed])>{{ $slot }}</main>

        @if ($toasts && auth()->check())
            <x-ix.toasts :flash="\App\Support\Toast::fromSession()" :url="route('notices.arrivals')" :last="app(\App\Services\Knowledge\InAppNotices::class)->bellSummary(auth()->user())['latest']" />
        @endif

        {{-- A signed-in person reading a public page still has the Business Guide. --}}
        @auth
            @if (app(\App\Services\Guide\GuideFeature::class)->available())
                <x-ix.guide />
            @endif
        @endauth
        @include('layouts.app-footer')
    </div>

    @livewireScripts
</body>
</html>
