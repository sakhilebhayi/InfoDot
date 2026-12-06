@php
    $examples = ['How do I register a business?', 'How do I price my work?', 'How do I find customers?', 'How do I track my cash?', 'How do I hire my first person?'];
    $search = fn (string $words) => route('solution_search_results', ['search' => $words]);
    $tools = route('business-tools');
    // R-80: a platform is named on this page only while the registry says it is live and public.
    $shown = fn (string $key) => \App\Support\BusinessTools::shown($key);
    $logo = fn (string $key) => \Illuminate\Support\Facades\Vite::asset('resources/img/landing/platforms/'.$key.'.png');
    $ideaFinder = \App\Support\BusinessTools::featureAvailable('idea_finder');
    $earn = fn (string $key) => \App\Support\BusinessTools::featureAvailable($key);
    // Said only while true: paid seminars are a switch of their own, and "copy a business" has nothing to read until a business has shared its model.
    $paidSeminars = (bool) config('seminars.paid.enabled');
    $sharedModels = $earn('copy_a_business') && \App\Models\BusinessModel::query()->where('status', 'published')->exists();
    // R-73: the journey (Start, Manage, Connect, Grow), from the same verified data as the Business Tools page.
    $journey = \App\Support\BusinessTools::journey();
    $first = auth()->check() ? \Illuminate\Support\Str::of(auth()->user()->name)->before(' ')->toString() : null;
    // The researched library: public solutions published by the official InfoDot account (R-14/R-23).
    // Real rows from the database — the section disappears entirely when none exist yet.
    $library = \App\Models\Solutions::withoutGlobalScopes()->whereNotNull('seed_key')
        ->where('visibility', \App\Models\Solutions::VISIBILITY_PUBLIC)->whereNull('hidden_at')
        ->with('topics')->orderByDesc('id')->limit(6)->get();
    $libraryCount = $library->count() < 6 ? $library->count()
        : \App\Models\Solutions::withoutGlobalScopes()->whereNotNull('seed_key')->where('visibility', \App\Models\Solutions::VISIBILITY_PUBLIC)->whereNull('hidden_at')->count();
@endphp
<x-public-layout landing title="InfoDot" description="How's business going? InfoDot connects you to the knowledge, tools and business opportunities that help you start, manage and grow your business, in one free account.">
    {{-- Who publishes this site, for search engines (R-17 §13.3). Facts only: name, address, contact page. --}}
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            ['@type' => 'Organization', 'name' => 'InfoDot', 'url' => route('welcome'), 'logo' => asset('icon-512.png')],
            ['@type' => 'WebSite', 'name' => 'InfoDot', 'url' => route('welcome')],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>

    {{-- R-80 (owner brief 2026-12-05): the page is one conversation. It sells the dream first (the hero and "picture the business"), names what
         gets in the way, turns, then answers each part of the dream with something InfoDot or a live Dot platform does today. --}}

    {{-- 1. The question. --}}
    @include('partials.home-hero')

    {{-- 2. The dream: four things an owner wants. Each one is answered, by name, in section 5. --}}
    <section class="hs-dream" id="dream" aria-labelledby="dream-title" data-hp-reach="dream">
        <div class="hs-dream__inner">
            <div class="hs-dream__head">
                <h2 id="dream-title" class="hs-dream__title" data-reveal>Picture what it's all for.</h2>
                <figure class="hs-dream__photo" data-reveal>
                    <picture>
                        <source type="image/webp" srcset="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/kalkbay-sign-800.webp') }}">
                        <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/kalkbay-sign-800.jpg') }}" width="533" height="800" alt="A hand-painted shop sign hanging over a street in Kalk Bay" loading="lazy" decoding="async">
                    </picture>
                </figure>
            </div>
            <ol class="hs-dream__list" role="list">
                <li data-reveal>Your mother telling people what you do.</li>
                <li data-reveal>School fees paid without checking the balance twice.</li>
                <li data-reveal>Paying someone their first salary.</li>
                <li data-reveal>Your name on something that outlasts this month.</li>
            </ol>
        </div>
    </section>

    {{-- 3. What gets in the way: one ordinary day, told by the clock. Examples of a day, not claims about anyone. --}}
    <section class="hs-day" id="reality" aria-labelledby="day-title" data-hp-reach="day">
        <div class="hs-day__body">
            <h2 id="day-title" data-reveal>Most days look more like this.</h2>
            <ol class="hs-day__list" role="list" data-journey data-vertical>
                <li data-stage><time datetime="07:40">07:40</time><span>A supplier lets you down.</span></li>
                <li data-stage><time datetime="11:15">11:15</time><span>A customer asks for a tax clearance certificate.</span></li>
                <li data-stage><time datetime="16:00">16:00</time><span>Last week's quote still has no reply.</span></li>
                <li data-stage><time datetime="21:30">21:30</time><span>You're searching for answers on your phone.</span></li>
            </ol>
            <p class="hs-day__close" data-reveal>That's an ordinary Tuesday for a lot of owners. You're good at the work itself, and the rest keeps landing on you anyway.</p>
        </div>
        <figure class="lp-photo hs-day__photo" data-reveal>
            <div class="lp-photo__frame" data-parallax>
                <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/market-vegetables-1200.jpg') }}" width="1200" height="800" alt="A vegetable stall at a Cape Town market: tomatoes, avocados, fennel, radishes and herbs in boxes" loading="lazy" decoding="async">
            </div>
        </figure>
    </section>

    {{-- 4. The turn: the owner's central proposition, said once. --}}
    <section class="hp-promise hs-turn" aria-labelledby="turn-title" data-hp-reach="turn">
        <div class="hp-promise__inner">
            <h2 id="turn-title" class="hp-promise__title" data-reveal>What if you didn't have to work it all out alone? <span class="hp-promise__turn">A better and connected way to build business.</span></h2>
            <p class="hp-promise__line" data-reveal>We connect you to the knowledge, tools and business opportunities to start, manage and grow. It's one account: business answers, the tools to run the work, and a directory of other businesses.</p>
        </div>
    </section>

    {{-- Three things a visitor can do without an account, before being asked to join. --}}
        <section class="hs-who hs-try" aria-labelledby="try-title">
            <h2 id="try-title" data-reveal>Try it before you join.</h2>
            <ul class="hs-who__list" role="list">
                @if ($ideaFinder)
                    <li data-reveal><a href="{{ route('earn.finder') }}"><strong>Find a business idea that fits you</strong><span class="hs-who__text">Six questions about your skills, time and budget. No account needed.</span><x-ix.arrow /></a></li>
                @endif
                <li data-reveal><a href="{{ route('solution_search_results') }}"><strong>Search the answers</strong><span class="hs-who__text">Type the thing you're stuck on and see what's already written down.</span><x-ix.arrow /></a></li>
                <li data-reveal><a href="{{ route('businesses.index') }}"><strong>Look through the directory</strong><span class="hs-who__text">See the businesses already listed, and what a page of your own could look like.</span><x-ix.arrow /></a></li>
            </ul>
        </section>

    {{-- 5. The solution: each line of the dream, answered by what InfoDot or a live Dot platform does today. A platform's row is drawn only
         while the registry says it is live (BusinessTools::shown), and its words are the catalogue's. --}}
    <section class="hs-solve" id="support" aria-labelledby="solve-title" data-hp-reach="solve">
        <div class="hs-solve__head">
            <h2 id="solve-title" data-reveal>Here's how InfoDot and the Dot platforms get you there.</h2>
        </div>
        {{-- First what gets in the way: the hero's four frustrations, each answered by something that exists today (owner, 2026-12-06). --}}
        <p class="hs-solve__group" id="solve-way" data-reveal>The things in your way</p>
        <ol class="hs-solve__list" role="list" aria-labelledby="solve-way">
            @if ($shown('finance'))
                <li class="hs-solve__row" style="--tone: var(--ix-platforms)" data-reveal>
                    <p class="hs-solve__want">Rent is due Friday. Why has the client who owes you gone quiet?</p>
                    <div class="hs-solve__does">
                        <h3><img src="{{ $logo('finance') }}" alt="" width="60" height="40" loading="lazy" decoding="async">Dot.Finance</h3>
                        <p>Send quotes and invoices from one place. Dot.Finance shows which invoices are outstanding and which are overdue, so you know who to follow up with.</p>
                        <a class="hp-textlink" href="{{ $tools }}#tool-finance">More about Dot.Finance</a>
                    </div>
                </li>
            @endif
            <li class="hs-solve__row" style="--tone: var(--ix-people)" data-reveal>
                <p class="hs-solve__want">Three days, no customers. How long can you keep the doors open?</p>
                <div class="hs-solve__does">
                    <h3>Bookings and your page's insights</h3>
                    <p>Publish your appointment types and opening hours, and customers book a time straight from your business page. Its insights show the page's views, the searches that found you and the enquiries that followed. @if ($shown('pulse')) Dot.Pulse introduces businesses whose needs match what you offer. @endif</p>
                    <a class="hp-textlink" href="{{ route('businesses.index') }}">See how businesses are listed</a>
                </div>
            </li>
            @if ($shown('engage'))
                <li class="hs-solve__row" style="--tone: var(--ix-documents)" data-reveal>
                    <p class="hs-solve__want">You shook hands and did the job. Now they say they never agreed?</p>
                    <div class="hs-solve__does">
                        <h3><img src="{{ $logo('engage') }}" alt="" width="60" height="40" loading="lazy" decoding="async">Dot.Engage</h3>
                        <p>Write the agreement up, send it to the other side and have everyone sign it in Dot.Engage. Each signed document carries a seal that anyone can check on a public verification page, so there is one version of what was agreed.</p>
                        <a class="hp-textlink" href="{{ $tools }}#tool-engage">More about Dot.Engage</a>
                    </div>
                </li>
            @endif
            @if ($shown('pulse'))
                <li class="hs-solve__row" style="--tone: var(--ix-people)" data-reveal>
                    <p class="hs-solve__want">Your supplier let you down. Now your customer thinks it was you?</p>
                    <div class="hs-solve__does">
                        <h3><img src="{{ $logo('pulse') }}" alt="" width="60" height="40" loading="lazy" decoding="async">Dot.Pulse</h3>
                        <p>Post what you need and what you offer. Dot.Pulse introduces the businesses that fit and shows why they were matched, and you can ask for a quote in the same conversation.</p>
                        <a class="hp-textlink" href="{{ $tools }}#tool-pulse">More about Dot.Pulse</a>
                    </div>
                </li>
            @endif
            @if ($shown('forms'))
                <li class="hs-solve__row" style="--tone: var(--ix-platforms)" data-reveal>
                    <p class="hs-solve__want">They paid the deposit two weeks ago. Where is their order?</p>
                    <div class="hs-solve__does">
                        <h3><img src="{{ $logo('forms') }}" alt="" width="60" height="40" loading="lazy" decoding="async">Dot.Forms</h3>
                        <p>Build an order or request form and share its link. Every response lands on a desk where it is given a status and a person to handle it, so you can see which ones are still waiting.</p>
                        <a class="hp-textlink" href="{{ $tools }}#tool-forms">More about Dot.Forms</a>
                    </div>
                </li>
            @endif
            @if ($shown('hr'))
                <li class="hs-solve__row" style="--tone: var(--ix-people)" data-reveal>
                    <p class="hs-solve__want">Doors open at 8. It's 7:40 and you're the only one here?</p>
                    <div class="hs-solve__does">
                        <h3><img src="{{ $logo('hr') }}" alt="" width="60" height="40" loading="lazy" decoding="async">Dot.HR</h3>
                        <p>Staff ask for leave in Dot.HR and you approve or decline it there. The schedule shows who is on which shift, so you can see a gap before the day arrives.</p>
                        <a class="hp-textlink" href="{{ $tools }}#tool-hr">More about Dot.HR</a>
                    </div>
                </li>
            @endif
            @if ($shown('design'))
                <li class="hs-solve__row" style="--tone: var(--ix-knowledge)" data-reveal>
                    <p class="hs-solve__want">You paid for a poster. The event is tomorrow. Where is it?</p>
                    <div class="hs-solve__does">
                        <h3><img src="{{ $logo('design') }}" alt="" width="60" height="40" loading="lazy" decoding="async">Dot.Design</h3>
                        <p>Start from a template, choose the format and export it. A brand kit keeps your colours, fonts and logo the same on everything you make.</p>
                        <a class="hp-textlink" href="{{ $tools }}#tool-design">More about Dot.Design</a>
                    </div>
                </li>
            @endif
            <li class="hs-solve__row" style="--tone: var(--ix-knowledge)" data-reveal>
                <p class="hs-solve__want">2am, wide awake, doing the sums again. Who do you talk to?</p>
                <div class="hs-solve__does">
                    <h3>Ask people who have done it</h3>
                    <p>Describe what you are stuck on in plain words and hear from people who have been there. The answer that solved it is marked, so the next person sees it first.</p>
                    <a class="hp-textlink" href="{{ route('solution_search_results') }}">Browse public answers</a>
                </div>
            </li>
            @if ($shown('tasks'))
                <li class="hs-solve__row" style="--tone: var(--ix-documents)" data-reveal>
                    <p class="hs-solve__want">When did you last take a day off without the phone ringing?</p>
                    <div class="hs-solve__does">
                        <h3><img src="{{ $logo('tasks') }}" alt="" width="60" height="40" loading="lazy" decoding="async">{{ 'Dot.Tasks' }} @if ($shown('files')) and <img src="{{ $logo('files') }}" alt="" width="60" height="40" loading="lazy" decoding="async">{{ 'Dot.Files' }} @endif</h3>
                        <p>Put the work on a board with an assignee, a priority and a due date, so it carries on when you are not there. @if ($shown('files')) Keep the company's files in Dot.Files, where the current version can be found and earlier ones are kept. @endif</p>
                        <a class="hp-textlink" href="{{ $tools }}#tool-tasks">More about Dot.Tasks</a>
                    </div>
                </li>
            @endif
        </ol>

        @if ($earn('idea_finder') || $earn('sell_what_you_know') || $earn('first_income_challenge'))
            <p class="hs-solve__group" id="solve-earn" data-reveal>If you need a way to earn</p>
            <ol class="hs-solve__list" role="list" aria-labelledby="solve-earn">
                @if ($earn('idea_finder'))
                    <li class="hs-solve__row" style="--tone: var(--ix-knowledge)" data-reveal>
                        <p class="hs-solve__want">The salary runs out before the month does. What could you start?</p>
                        <div class="hs-solve__does">
                            <h3>The idea finder</h3>
                            <p>Answer six questions about your skills, your time and your budget, and see the small businesses that fit you. You do not need an account to try it. @if ($earn('business_packs')) Each idea opens a reviewed guide with what to charge, a script for your first customer and the legal and tax basics. @endif</p>
                            <a class="hp-textlink" href="{{ route('earn.finder') }}">Find an idea that fits you</a>
                        </div>
                    </li>
                @endif
                @if ($earn('sell_what_you_know'))
                    <li class="hs-solve__row" style="--tone: var(--ix-people)" data-reveal>
                        <p class="hs-solve__want">Everyone calls you for advice. {{ $paidSeminars ? 'When did anyone pay for it?' : 'When will you teach it to a room?' }}</p>
                        <div class="hs-solve__does">
                            <h3>Sell what you know</h3>
                            <p>The answers you give here show what you know. @if ($paidSeminars) Turn them into seminars and lessons, one step at a time. @else Host a free seminar to build your name and your ratings. Charging for a seminar is not open yet. @endif</p>
                            <a class="hp-textlink" href="{{ route('earn.sell') }}">See how selling what you know works</a>
                        </div>
                    </li>
                @endif
                @if ($earn('first_income_challenge'))
                    <li class="hs-solve__row" style="--tone: var(--ix-platforms)" data-reveal>
                        <p class="hs-solve__want">You've said 'one day' for years. When is day one?</p>
                        <div class="hs-solve__does">
                            <h3>The 30-day challenge</h3>
                            <p>One small task a day, from choosing an idea to looking for your first paid job. @if ($earn('copy_a_business') && $sharedModels) If you would sooner follow someone, read how verified businesses started and begin the same where you live. @endif</p>
                            <a class="hp-textlink" href="{{ route('earn') }}">See the ways to earn</a>
                        </div>
                    </li>
                @endif
            </ol>
            <p class="hs-solve__note" data-reveal>Taking part is free. What you earn depends on the work you do, and nothing here promises income.</p>
        @endif

        <p class="hs-solve__group" id="solve-for" data-reveal>The things it's all for</p>
        <ol class="hs-solve__list" role="list" aria-labelledby="solve-for">
            <li class="hs-solve__row" style="--tone: var(--ix-people)" data-reveal>
                <p class="hs-solve__want">People telling others what you do</p>
                <div class="hs-solve__does">
                    <h3>Your business page and the directory</h3>
                    <p>Give them a page to send people to. List your business with your logo, photographs and what you offer. People can message you or ask for an appointment from your page, and you can look through the directory for the supplier or partner you need.</p>
                    <a class="hp-textlink" href="{{ route('businesses.index') }}">Browse businesses</a>
                </div>
            </li>
            @if ($shown('finance'))
                <li class="hs-solve__row" style="--tone: var(--ix-platforms)" data-reveal>
                    <p class="hs-solve__want">School fees paid without checking twice</p>
                    <div class="hs-solve__does">
                        <h3><img src="{{ $logo('finance') }}" alt="" width="60" height="40" loading="lazy" decoding="async">Dot.Finance</h3>
                        <p>Know what the month looks like before the fees are due. Bank reconciliation and VAT preparation sit in the same set of books as your quotes and invoices, opened with the same sign-in.</p>
                        <a class="hp-textlink" href="{{ $tools }}#tool-finance">More about Dot.Finance</a>
                    </div>
                </li>
            @endif
            @if ($shown('hr') || $shown('projects'))
                <li class="hs-solve__row" style="--tone: var(--ix-documents)" data-reveal>
                    <p class="hs-solve__want">Paying someone their first salary</p>
                    <div class="hs-solve__does">
                        <h3>@foreach (['hr', 'projects'] as $key)@if ($shown($key))<img src="{{ $logo($key) }}" alt="" width="60" height="40" loading="lazy" decoding="async">@endif @endforeach{{ collect(['hr' => 'Dot.HR', 'projects' => 'Dot.Projects'])->filter(fn ($name, $key) => $shown($key))->join(' and ') }}</h3>
                        <p>When the first person joins, you need their hours in order and they need to know what the job is. @if ($shown('hr'))Leave, shifts and timesheets in Dot.HR, and a jobs board for the hire after that. @endif @if ($shown('projects'))Projects and milestones in Dot.Projects. @endif One sign-in opens them.</p>
                        <a class="hp-textlink" href="{{ $tools }}">Explore Business Tools</a>
                    </div>
                </li>
            @endif
            <li class="hs-solve__row hs-solve__row--know" style="--tone: var(--ix-knowledge)" data-reveal>
                <p class="hs-solve__want">Something that outlasts this month</p>
                <div class="hs-solve__does">
                    <h3>Answers already worked out</h3>
                    <p>The problem in front of you has usually been solved by someone already. Look it up before you start from scratch. Solutions are written as steps, and the researched ones name their sources.</p>
                    <form class="lp-search" action="{{ route('solution_search_results') }}" method="GET" role="search">
                        <label for="lp-q" class="ix-sr">Search practical business solutions</label>
                        <span class="material-symbols-rounded lp-search__icon" aria-hidden="true">search</span>
                        <input id="lp-q" class="lp-search__input" type="search" name="search" placeholder="How do I register a business?" autocomplete="off" data-examples="{{ json_encode($examples) }}">
                        <button type="submit" class="lp-search__go" aria-label="Search"><x-ix.arrow /></button>
                    </form>
                </div>
                @include('partials.home-hero-panel')
            </li>
        </ol>

        @if ($library->isNotEmpty())
            <div class="hs-solve__library">
                <div class="lp-library__head">
                    <h3 id="library-title" data-reveal>A library you can act on</h3>
                    <p class="lp-library__tally" data-reveal><span class="ix-stencil-num lp-library__num">{{ $libraryCount }}</span><span class="lp-library__word">researched<br>entries</span></p>
                </div>
            <ol class="lp-ledger" data-reveal>
                @foreach ($library as $entry)
                    <li>
                        <a href="{{ route('solutions.view', $entry->id) }}">
                            <span class="ix-ref lp-ledger__ref">{{ \App\Support\Reference::for($entry) }}</span>
                            <span class="lp-ledger__body">
                                <strong>{{ $entry->solution_title }}</strong>
                                <span class="lp-ledger__meta">{{ $entry->steps }} steps · about {{ $entry->duration }} {{ $entry->duration == 1 ? \Illuminate\Support\Str::singular($entry->duration_type) : $entry->duration_type }}@if ($entry->topics->isNotEmpty()) · {{ $entry->topics->pluck('name')->join(', ') }}@endif</span>
                            </span>
                            <span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span>
                        </a>
                    </li>
                @endforeach
            </ol>
                <div class="lp-library__foot" data-reveal>
                    <a href="{{ route('solutions') }}" class="ix-btn lp-btn">Browse all solutions</a>
                    <p class="lp-library__note">Reading one asks you to sign in first. The account is free, and you come straight back to the entry.</p>
                </div>
            </div>
        @endif
    </section>

    {{-- 6. The ecosystem, by what a business wants to do. Each stage shows what InfoDot does itself and its live platforms
         (App\Support\BusinessTools::journey(), the same facts the Business Tools page shows, set-up limits included). Without JavaScript every
         stage is shown in turn; with it, the stages become tabs. --}}
    <section class="hp-journey" id="ecosystem" aria-labelledby="journey-title" data-hp-reach="ecosystem">
        <div class="hp-journey__head">
            <h2 id="journey-title" data-reveal>One connected ecosystem. Different tools for the different things your business needs.</h2>
            <p class="lp-lede" data-reveal>Start with one. Add another when you need it.</p>
        </div>
        <div class="hp-journey__tabs" role="tablist" aria-label="Stages of the journey" data-journey-tabs hidden>
            @foreach ($journey as $stage)
                <button type="button" role="tab" id="stage-tab-{{ $stage['key'] }}" aria-controls="stage-{{ $stage['key'] }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}" @class(["hp-journey__tab", "hp-journey__tab--special" => $stage["key"] === "special"]) data-journey-tab>{{ $stage["title"] }}</button>
            @endforeach
        </div>
        @foreach ($journey as $stage)
            @php $special = $stage['key'] === 'special'; @endphp
            <section @class(['hp-stage', 'hp-stage--special' => $special, 'hp-stage--plain' => $stage['tools'] === [] && $stage['lead'] === null]) id="stage-{{ $stage['key'] }}" role="tabpanel" aria-labelledby="stage-h-{{ $stage['key'] }}" data-stage-panel>
                <div class="hp-stage__intro">
                    <h3 id="stage-h-{{ $stage['key'] }}" class="hp-stage__title">{{ $stage['heading'] !== '' ? $stage['heading'] : $stage['title'] }}</h3>
                    <p class="hp-stage__line">{{ $stage['line'] }}</p>
                    @if ($stage['feel'] !== '')
                        <p class="hp-stage__feel">{{ $stage['feel'] }}</p>
                    @endif
                    @if ($stage['note'] !== '')
                        <p class="hp-stage__note">{{ $stage['note'] }}</p>
                    @endif
                    @if ($stage['infodot'] !== [])
                        <ul class="hp-stage__own" role="list">
                            @foreach ($stage['infodot'] as $item)
                                <li><a href="{{ $item['url'] }}"><strong>{{ $item['title'] }}</strong><span>{{ $item['body'] }}</span></a></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                @if ($stage['lead'] !== null)
                    @php $lead = $stage['lead']; @endphp
                    <div class="hp-stage__tools">
                        <p class="hp-stage__label">Where to begin</p>
                        <article class="hp-lead" aria-labelledby="lead-{{ $stage['key'] }}">
                            <div class="hp-lead__head">
                                <picture class="hp-lead__logo"><source media="(prefers-color-scheme: dark)" srcset="{{ $lead['logo_on_dark'] }}"><img src="{{ $lead['logo'] }}" alt="" width="98" height="40" loading="lazy" decoding="async"></picture>
                                <span class="hp-tool__name" id="lead-{{ $stage['key'] }}">{{ $lead['name'] }}<span class="hp-tool__role">{{ $lead['role'] }}</span></span>
                            </div>
                            <p class="hp-lead__value">{{ $lead['outcome'] }}</p>
                            <dl class="hp-tool__body">
                                <div><dt>The problem</dt><dd>{{ $lead['problem'] }}</dd></div>
                                <div><dt>What you can do</dt><dd>{{ $lead['why'] }}</dd></div>
                            </dl>
                            <a href="{{ $lead['url'] }}" class="ix-btn ix-btn--primary lp-btn">{{ $lead['cta'] }}</a>
                        </article>
                    </div>
                @elseif ($stage['tools'] !== [])
                    <div class="hp-stage__tools">
                        <p class="hp-stage__label">{{ $special ? 'Platforms to explore' : 'Platforms for this stage' }}</p>
                        <ul class="hp-stage__list" role="list">
                            @foreach ($stage['tools'] as $tool)
                                <li>
                                    <details class="hp-tool">
                                        <summary>
                                            <img src="{{ $tool['logo'] }}" alt="" width="60" height="40" loading="lazy" decoding="async">
                                            <span class="hp-tool__name">{{ $tool['name'] }}<span class="hp-tool__role">{{ $tool['role'] }}</span></span>
                                            <span class="hp-tool__value">{{ $special && filled($tool['opportunity'] ?? null) ? $tool['opportunity'] : $tool['outcome'] }}</span>
                                        </summary>
                                        <dl class="hp-tool__body">
                                            <div><dt>The problem</dt><dd>{{ $tool['problem'] }}</dd></div>
                                            <div><dt>What you can do</dt><dd>{{ $tool['why'] }}</dd></div>
                                            @if (filled($tool['note'] ?? null))
                                                <div class="hp-tool__note"><dt>Good to know</dt><dd>{{ $tool['note'] }}</dd></div>
                                            @endif
                                        </dl>
                                        <a class="hp-textlink" href="{{ route('business-tools') }}#tool-{{ $tool['key'] }}">More about {{ $tool['name'] }}</a>
                                    </details>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>
        @endforeach
        <div class="hp-journey__more" data-reveal>
            <p>Which tools you can open depends on your business and how access is arranged. Business Tools describes every platform, what it does and what it needs before you start. To ask what your business can open, <a href="{{ route('contact') }}">use the contact form</a>.</p>
            <a href="{{ $tools }}" class="ix-btn lp-btn">Explore Business Tools</a>
        </div>
    </section>

    {{-- 7. Who it is for: nobody needs a registered company or a big operation to begin. Every row is a real public page. --}}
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
    </section>

    {{-- 8. What happens after joining: five steps, in order. The only thing said about cost is the one true thing: the account is free. --}}
    <section class="hs-steps" id="how-it-works" aria-labelledby="steps-title" data-hp-reach="steps">
        <h2 id="steps-title" data-reveal>What happens when I join?</h2>
        <ol class="hp-steps hs-steps__list" role="list" data-journey>
            <li data-stage><span class="hp-steps__n" aria-hidden="true">1</span><p>Create your account. It's free.</p></li>
            <li data-stage><span class="hp-steps__n" aria-hidden="true">2</span><p>Add your business, or just yourself for now.</p></li>
            <li data-stage><span class="hp-steps__n" aria-hidden="true">3</span><p>We show you the answers and tools that fit what you're busy with.</p></li>
            <li data-stage><span class="hp-steps__n" aria-hidden="true">4</span><p>Open the first tool you need.</p></li>
            <li data-stage><span class="hp-steps__n" aria-hidden="true">5</span><p>Come back when the next thing comes up.</p></li>
        </ol>
        <p class="hs-steps__note" data-reveal>You don't have to learn the whole ecosystem first.</p>
    </section>

    {{-- The aim (R-70): where InfoDot is going, in the owner's words. --}}
    @include('partials.aim', ['id' => 'aim'])

    {{-- 9. Trust: what is true today, in plain words. Detail lives on the pages linked below. --}}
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

    {{-- 10. The close: back to the question the visitor arrived on, and the dream in the owner's words. Each join link says which part of the
         page it came from (?from=), counted with the sign-up. --}}
    <section class="ix-pubcta hp-cta hs-close" id="join" aria-labelledby="cta-title" data-hp-reach="close">
        <div class="ix-pubcta__inner hs-close__inner">
            <p class="hs-close__ask" data-reveal>They believed in it before it made sense.</p>
            <h2 id="cta-title" data-cta-title>That business you've been dreaming about? <span class="hs-close__turn">Let's give it somewhere to grow.</span></h2>
            <div class="ix-pubhero__actions" data-reveal>
                @auth
                    <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary">Ask a question</a>
                    <a href="#ecosystem" class="ix-btn">Explore the Dot.Ecosystem</a>
                @else
                    <a href="{{ route('register', ['from' => 'close']) }}" class="ix-btn ix-btn--primary" data-hp-event="close_cta">Start building with InfoDot</a>
                    <a href="#ecosystem" class="ix-btn" data-hp-event="close_explore">Explore the Dot.Ecosystem</a>
                @endauth
            </div>
            @guest
                <p class="hp-cta__support" data-reveal>Creating an account is free. You won't be asked for a card. <a href="{{ route('register', ['from' => 'close']) }}">Start by asking your first question</a>. Already have an account? <a href="{{ route('login') }}">Sign in</a>.</p>
            @endguest
                <dl class="hs-doubts">
                    <div data-reveal><dt>Do I need a registered company?</dt><dd>No. A company here can be just you.</dd></div>
                    <div data-reveal><dt>Who sees what I ask?</dt><dd>Only your company, unless you choose to make it public.</dd></div>
                    <div data-reveal><dt>What if I only want answers?</dt><dd>Then only use the answers. The tools are there when you need them.</dd></div>
                </dl>
        </div>
    </section>

    {{-- On a phone, the join button stays in reach between the hero and the close (landing.js shows and hides it). --}}
        @guest
            <div class="hs-bar" data-hs-bar hidden>
                <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn ix-btn--primary">Let's move your business forward</a>
                <span>Free. No card.</span>
            </div>
        @endguest

</x-public-layout>
