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
        'tasks' => ['Dot.Tasks', 'A task for your team'],
        'hr' => ['Dot.HR', 'An onboarding checklist'],
        'finance' => ['Dot.Finance', 'An invoice, expense claim or supplier bill'],
        'forms' => ['Dot.Forms', 'A form that starts a process'],
    ])->filter(fn (array $platform, string $key): bool => $shown($key));
    // Owner, 2026-12-12: real businesses from the Business Network, the named ones first, then the most complete profiles the viewer may see.
    $network = \App\Support\NetworkShowcase::for(auth()->user());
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

    {{-- The page (owner, 2026-12-12): what InfoDot is and the four things it gives a business come first, then one ordinary day, then how
         it works in those four points with real examples from the site. Who it is for (with trying it and joining), the aim and trust follow. --}}

    @include('partials.home-hero')

    {{-- What gets in the way: one ordinary day, told by the clock. Examples of a day, not claims about anyone. --}}
    <section class="hs-day hs-day--lead" id="reality" aria-labelledby="day-title" data-hp-reach="day">
        <div class="hs-day__body">
            <h2 id="day-title" data-reveal>Most days look more like this.</h2>
            <ol class="hs-day__list" role="list" data-journey data-vertical>
                <li data-stage><time datetime="07:40">07:40</time><span>A supplier lets you down.</span></li>
                <li data-stage><time datetime="11:15">11:15</time><span>A customer asks for a tax clearance certificate.</span></li>
                <li data-stage><time datetime="16:00">16:00</time><span>Last week's quote still has no reply.</span></li>
                <li data-stage><time datetime="21:30">21:30</time><span>The kids are asleep. You're still doing the books at the kitchen table.</span></li>
            </ol>
            <p class="hs-day__close" data-reveal>That's an ordinary Tuesday for a lot of owners. You're good at the work itself, and the rest keeps landing on you anyway.</p>
        </div>
        <figure class="lp-photo hs-day__photo" data-reveal>
            <div class="lp-photo__frame" data-parallax>
                <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/market-vegetables-1200.jpg') }}" width="1200" height="800" alt="A vegetable stall at a Cape Town market: tomatoes, avocados, fennel, radishes and herbs in boxes" loading="lazy" decoding="async">
            </div>
        </figure>
    </section>

    {{-- How InfoDot works: the four points, each said in the owner's words, then shown with what is on the site today. --}}
    <section class="hs-how" id="how" aria-labelledby="how-title" data-hp-reach="how">
        <div class="hs-how__inner">
            <h2 id="how-title" class="hs-how__title" data-reveal>How InfoDot works</h2>


            <div class="hs-how__row hs-how__row--ask" id="how-ask" data-reveal>
                <div class="hs-how__head"><span class="hs-how__n" aria-hidden="true">01</span><h3>Every business owner has questions the books don't answer.</h3></div>
                <div class="hs-how__body">
                    <p>How to register, how to hire your first employee, how to get paid on time. On InfoDot you ask those questions and get answers from other business owners who have dealt with the same thing. Our library holds practical solutions, each checked against its source.</p>
                    @if ($library->isNotEmpty())
                        <div class="hs-how__ex">
                            <p class="hs-how__label">From the library</p>
                            <ul class="hs-how__list" role="list">
                                @foreach ($library as $entry)
                                    <li><a href="{{ route('solutions.view', $entry->id) }}">{{ \Illuminate\Support\Str::before($entry->solution_title, ': ') }}</a></li>
                                @endforeach
                            </ul>
                            @guest
                                {{-- R-72 (F-05): a visitor is told before following a link that reading asks them to sign in. --}}
                                <p class="hs-how__note">Reading one asks you to sign in first.</p>
                            @endguest
                        </div>
                    @endif
                    {{-- The homepage is its own search (R-52): the header search is left off this page, so the field lives here. --}}
                    <form class="lp-search" action="{{ route('solution_search_results') }}" method="GET" role="search">
                        <label for="lp-q" class="ix-sr">Search practical business solutions</label>
                        <span class="material-symbols-rounded lp-search__icon" aria-hidden="true">search</span>
                        <input id="lp-q" class="lp-search__input" type="search" name="search" placeholder="How do I register a business?" autocomplete="off" data-examples="{{ json_encode($examples) }}">
                        <button type="submit" class="lp-search__go" aria-label="Search"><x-ix.arrow /></button>
                    </form>
                    <a class="hp-textlink" href="{{ route('solution_search_results') }}">Browse the questions</a>
                </div>
            </div>

            <div class="hs-how__row hs-how__row--do" id="how-do" data-reveal>
                <div class="hs-how__head"><span class="hs-how__n" aria-hidden="true">02</span><h3>When you know what to do, InfoDot helps you do it.</h3></div>
                <div class="hs-how__body">
                    <p>Choose from {{ $templateCount > 0 ? $templateCount.' ' : '' }}ready-to-use business process templates, grouped by where your business is: starting, managing or growing. Adopt one and it becomes your own process, with clear steps and a place to name who is responsible for each.</p>
                    @if ($templates->isNotEmpty())
                        <div class="hs-how__ex">
                            <p class="hs-how__label">From the template library</p>
                            <ul class="hs-how__list" role="list">
                                @foreach ($templates as $title)
                                    <li>{{ $title }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <a class="hp-textlink" href="{{ route('process-library') }}">See the process templates</a>
                </div>
            </div>

            <div class="hs-how__row hs-how__row--work" id="how-work" data-reveal>
                <div class="hs-how__head"><span class="hs-how__n" aria-hidden="true">03</span><h3>The work happens where it belongs.</h3></div>
                <div class="hs-how__body">
                    <p>The steps in your process connect to the Dot ecosystem platforms. A step can become a task for your team, an onboarding checklist in HR, or an invoice, expense claim or supplier bill in Finance. A completed online form can start a process for you. You move between the platforms without signing in again, and every step is recorded.</p>
                    @if ($platforms->isNotEmpty())
                        <div class="hs-how__ex">
                            <p class="hs-how__label">Where the steps go</p>
                            <ul class="hs-how__plats" role="list">
                                @foreach ($platforms as $key => [$name, $what])
                                    <li><img src="{{ $logo($key) }}" alt="" width="60" height="40" loading="lazy" decoding="async"><span><strong>{{ $name }}</strong>{{ $what }}</span></li>
                                @endforeach
                            </ul>
                            {{-- R-75: nothing implies every platform comes with every account. --}}
                            <p class="hs-how__note">Which platforms your business can open depends on how access is arranged. To ask what yours can open, <a href="{{ route('contact') }}">use the contact form</a>.</p>
                        </div>
                    @endif
                    <a class="hp-textlink" href="{{ route('business-tools') }}">Explore the Dot ecosystem</a>
                </div>
            </div>

            <div class="hs-how__row hs-how__row--found" id="how-found" data-reveal>
                <div class="hs-how__head"><span class="hs-how__n" aria-hidden="true">04</span><h3>Your business can have a profile in the InfoDot Business Network.</h3></div>
                <div class="hs-how__body">
                    <p>List it when you are ready, and customers can find you and book you online.</p>
                    @if ($network->isNotEmpty())
                        <div class="hs-how__ex">
                            <p class="hs-how__label">On the Business Network</p>
                            <ul class="hs-how__bizlist">
                                @foreach ($network as $biz)
                                    <li>
                                        <a class="hs-how__biz" href="{{ route('business.show', $biz) }}">
                                            @if ($biz->logo?->onDisk())
                                                <img class="hs-how__logo" src="{{ route('attachments.show', $biz->logo) }}" alt="" width="48" height="48" loading="lazy" decoding="async">
                                            @else
                                                <span class="hs-how__mono" aria-hidden="true">{{ $biz->code ?: mb_substr(trim($biz->name), 0, 1) }}</span>
                                            @endif
                                            <span><strong>{{ $biz->name }}</strong>@if ($biz->profile?->location)<span>{{ $biz->profile->location }}</span>@endif</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <a class="hp-textlink" href="{{ route('businesses.index') }}">Visit the Business Network</a>
                </div>
            </div>
        </div>
    </section>



    {{-- Who it is for: nobody needs a registered company or a big operation to begin. Every row is a real public page. --}}
    <section class="hs-who" id="for" aria-labelledby="who-title" data-hp-reach="who">
        <h2 id="who-title" data-reveal>Is this for a business like mine?</h2>
        <figure class="hs-who__photo" data-reveal>
            <picture>
                <source type="image/webp" srcset="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/houtbay-street-800.webp') }}">
                <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/houtbay-street-800.jpg') }}" width="800" height="530" alt="A street of small businesses at Hout Bay harbour, with the mountain behind" loading="lazy" decoding="async">
            </picture>
        </figure>
        <ul class="hs-who__list" role="list">
            <li data-reveal><a href="{{ $ideaFinder ? route('earn.finder') : route('solution_search_results', ['topic' => 'starting-a-business']) }}"><strong>Still an idea</strong><span class="hs-who__text">Read the first steps.@if ($ideaFinder) If you haven't settled on an idea, try the idea finder.@endif</span><x-ix.arrow /></a></li>
            <li data-reveal><a href="{{ route('solution_search_results') }}"><strong>Just you</strong><span class="hs-who__text">Ask questions and use the tools on your own. A company here can be one person.</span><x-ix.arrow /></a></li>
            <li data-reveal><a href="{{ $tools }}"><strong>A small team</strong><span class="hs-who__text">Invite the people you work with and keep the work in one place.</span><x-ix.arrow /></a></li>
            <li data-reveal><a href="{{ $tools }}"><strong>Established</strong><span class="hs-who__text">Move the parts still running on spreadsheets, one at a time.</span><x-ix.arrow /></a></li>
        </ul>

        {{-- Owner, 2026-12-12: trying it first and what joining involves sit with "who it is for", so the page asks the question once. --}}
        <div class="hs-start">
            <div class="hs-start__part" data-hp-reach="try">
                <h3 id="try-title" data-reveal>Try it before you join.</h3>
                <ul class="hs-start__links" role="list">
                    @if ($ideaFinder)
                        <li data-reveal><a href="{{ route('earn.finder') }}"><strong>Find a business idea that fits you</strong><span>Six questions about your skills, time and budget. No account needed.</span></a></li>
                    @endif
                    <li data-reveal><a href="{{ route('solution_search_results') }}"><strong>Search the answers</strong><span>Type the thing you're stuck on and see what's already written down.</span></a></li>
                    <li data-reveal><a href="{{ route('process-library') }}"><strong>Look through the process templates</strong><span>See the steps for registering, hiring, invoicing and more.</span></a></li>
                    <li data-reveal><a href="{{ route('businesses.index') }}"><strong>Browse the Business Network</strong><span>See who's already here, and what your own business profile would look like.</span></a></li>
                </ul>
            </div>
            <div class="hs-start__part" id="how-it-works" data-hp-reach="steps">
                <h3 id="steps-title" data-reveal>What happens when I join?</h3>
                <ol class="hs-start__steps" role="list">
                    <li data-reveal><span aria-hidden="true">1</span><p>Create your account.</p></li>
                    <li data-reveal><span aria-hidden="true">2</span><p>Add your business, or just yourself for now.</p></li>
                    <li data-reveal><span aria-hidden="true">3</span><p>Ask a question, adopt a process or open a tool, whichever you need first.</p></li>
                    <li data-reveal><span aria-hidden="true">4</span><p>Come back when the next thing comes up.</p></li>
                </ol>
                <p class="hs-start__note" data-reveal>You don't have to learn the whole ecosystem first.</p>
            </div>
        </div>
    </section>


    {{-- The aim (R-70): where InfoDot is going, in the owner's words. --}}
    @include('partials.aim', ['id' => 'aim'])

    {{-- Trust: what is true today, in plain words. Detail lives on the pages linked below. --}}
    <section class="ix-pubsec ix-pubsec--tint hp-trust" aria-labelledby="trust-title" data-hp-reach="trust">
        <h2 id="trust-title" data-reveal>Can I trust it?</h2>
        <p class="ix-pubsec__lede hs-trust__lede" data-reveal>Every solution shows whether it is a community answer, an accepted solution or one a moderator has checked. Nothing is marked verified unless someone other than the writer checked it. Your company's information stays with your company unless you choose to make it public.</p>
        <dl class="ix-pubfacts" data-trust>
            <div data-reveal><dt>Company first, public by choice</dt><dd>A question is visible to your company by default. It becomes public only when someone explicitly chooses that, and another company can never open it.</dd></div>
            <div data-reveal><dt>Every answer shows how it earned its place</dt><dd>Accepted by the person who asked, or verified by a moderator who did not write it. Nobody approves their own work.</dd></div>
            <div data-reveal><dt>Your name stays on what you write</dt><dd>The people who help are credited for it.</dd></div>
            <div data-reveal><dt>Guidance, not advice</dt><dd>Legal, tax and financial questions get answers from people's experience. Check them with a professional before you rely on them.</dd></div>
        </dl>
        <ul class="hp-trust__links" data-reveal>
            <li><a href="{{ route('policy') }}">How we handle your information</a></li>
            <li><a href="{{ route('terms') }}">Terms of use</a></li>
            <li><a href="{{ route('about') }}">About InfoDot</a></li>
            <li><a href="{{ route('faqs') }}">Questions people ask</a></li>
        </ul>
    </section>

    {{-- The close, in the owner's words (About us, 2026-12-11). Each join link says which part of the page it came from (?from=), counted
         with the sign-up. --}}
    <section class="ix-pubcta hp-cta hs-close" id="join" aria-labelledby="cta-title" data-hp-reach="close">
        <div class="ix-pubcta__inner hs-close__inner">
            <h2 id="cta-title" data-cta-title>There's a place for your business here.</h2>
            <p class="hs-close__line" data-reveal>Bring your questions, set up your first process, and run your business with clearer steps.</p>
            <div class="ix-pubhero__actions" data-reveal>
                @auth
                    <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary">Ask a question</a>
                    <a href="#how" class="ix-btn">See how it works</a>
                @else
                    <a href="{{ route('register', ['from' => 'close']) }}" class="ix-btn ix-btn--primary" data-hp-event="close_cta">Join InfoDot</a>
                    <a href="#how" class="ix-btn" data-hp-event="close_explore">See how it works</a>
                @endauth
            </div>
            @guest
                <p class="hp-cta__support" data-reveal>Everything is free for now, and paid plans are on the way. <a href="{{ route('register', ['from' => 'close']) }}">Set your business up while it costs nothing</a>. Already have an account? <a href="{{ route('login') }}">Sign in</a>.</p>
            @endguest
                <dl class="hs-doubts">
                    @guest
                        <div data-reveal><dt>Will it cost me anything?</dt><dd>Not right now. Paid plans are on the way, so this is the time to get your business set up.</dd></div>
                    @endguest
                    <div data-reveal><dt>Do I need a registered company?</dt><dd>No. A company here can be just you.</dd></div>
                    <div data-reveal><dt>Who sees what I ask?</dt><dd>Only your company, unless you choose to make it public.</dd></div>
                    <div data-reveal><dt>What if I only want answers?</dt><dd>Then only use the answers. The tools are there when you need them.</dd></div>
                </dl>
        </div>
    </section>

    {{-- On a phone, the join button stays in reach between the hero and the close (landing.js shows and hides it). --}}
        @guest
            <div class="hs-bar" data-hs-bar hidden>
                <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn ix-btn--primary">Set up your business</a>
                <span>Free for now</span>
            </div>
        @endguest

</x-public-layout>
