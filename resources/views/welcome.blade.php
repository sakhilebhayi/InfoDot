@php
    // R-80: a platform is named on this page only while the registry says it is live and public.
    $shown = fn (string $key) => \App\Support\BusinessTools::shown($key);
    $logo = fn (string $key) => \Illuminate\Support\Facades\Vite::asset('resources/img/landing/platforms/'.$key.'.png');
    $ideaFinder = \App\Support\BusinessTools::featureAvailable('idea_finder');
    $tools = route('business-tools');
    $examples = ['How do I register a business?', 'How do I price my work?', 'How do I find customers?', 'How do I track my cash?', 'How do I hire my first person?'];
    $first = auth()->check() ? \Illuminate\Support\Str::of(auth()->user()->name)->before(' ')->toString() : null;

    // "How InfoDot works" (owner, 2026-12-11): each point shows real things from the site, read from the database, never written by hand.
    $templateCount = \App\Models\ProcessTemplate::published()->count();
    $templates = \App\Models\ProcessTemplate::published()
        ->whereIn('slug', ['registering-the-business', 'hiring-and-onboarding-an-employee', 'invoicing-and-following-up'])
        ->orderByRaw("case slug when 'registering-the-business' then 1 when 'hiring-and-onboarding-an-employee' then 2 else 3 end")->pluck('title');
    if ($templates->isEmpty()) {
        $templates = \App\Models\ProcessTemplate::published()->orderBy('title')->limit(3)->pluck('title');
    }
    // The researched library: public solutions published by the official InfoDot account (R-14/R-23), newest first.
    $library = \App\Models\Solutions::withoutGlobalScopes()->whereNotNull('seed_key')
        ->where('visibility', \App\Models\Solutions::VISIBILITY_PUBLIC)->whereNull('hidden_at')
        ->orderByDesc('id')->limit(3)->get(['id', 'solution_title']);
    $platforms = collect([
        'tasks' => ['Dot.Tasks', 'A task for a colleague'],
        'hr' => ['Dot.HR', 'An onboarding checklist'],
        'finance' => ['Dot.Finance', 'An invoice, expense claim or supplier bill'],
        'forms' => ['Dot.Forms', 'A form that starts a process'],
    ])->filter(fn (array $platform, string $key): bool => $shown($key));
    // InfoDot's own listing stands in for "a profile": no other business has agreed to be shown on the homepage.
    $official = \App\Models\User::query()->where('email', (string) config('knowledge.official.email'))->value('id');
    $profile = $official === null ? null : \App\Models\Team::query()->listedFor(null)->where('user_id', $official)->with('profile')->orderBy('id')->first();
@endphp
<x-public-layout landing title="InfoDot" description="InfoDot helps businesses start, run and grow: answers from other business owners, ready-made processes, and connected Dot platforms to do the work.">
    {{-- Who publishes this site, for search engines (R-17 §13.3). Facts only: name, address, contact page. --}}
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            ['@type' => 'Organization', 'name' => 'InfoDot', 'url' => route('welcome'), 'logo' => asset('icon-512.png')],
            ['@type' => 'WebSite', 'name' => 'InfoDot', 'url' => route('welcome')],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>

    {{-- The page (owner, 2026-12-11): what InfoDot is comes first, then how it works in four points taken from the owner's About us, each
         with real examples from the site. The day, the things to try, who it is for, joining, the aim and trust follow. --}}

    @include('partials.home-hero')

    {{-- How InfoDot works: the four points, each said in the owner's words, then shown with what is on the site today. --}}
    @include('partials.home.how')

    {{-- What gets in the way: one ordinary day, told by the clock. Examples of a day, not claims about anyone. --}}
    @include('partials.home.day')

    {{-- Three things a visitor can do without an account, before being asked to join. --}}
        @include('partials.home.try')

    {{-- Who it is for: nobody needs a registered company or a big operation to begin. Every row is a real public page. --}}
    @include('partials.home.who')

    {{-- What happens after joining: five steps, in order. What joining costs is said once, in the hero and at the close. --}}
    @include('partials.home.steps')

    {{-- The aim (R-70): where InfoDot is going, in the owner's words. --}}
    @include('partials.aim', ['id' => 'aim'])

    {{-- Trust: what is true today, in plain words. Detail lives on the pages linked below. --}}
    @include('partials.home.trust')

    {{-- The close, in the owner's words (About us, 2026-12-11). Each join link says which part of the page it came from (?from=), counted
         with the sign-up. --}}
    @include('partials.home.close')

    {{-- On a phone, the join button stays in reach between the hero and the close (landing.js shows and hides it). --}}
        @guest
            <div class="hs-bar" data-hs-bar hidden>
                <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn ix-btn--primary">Set up your business</a>
                <span>Free for now</span>
            </div>
        @endguest

</x-public-layout>
