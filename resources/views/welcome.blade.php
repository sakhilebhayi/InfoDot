@php
    // The repositioned homepage (owner, 2026-12-12, briefs/INFODOT_STRATEGIC_REPOSITIONING.md): InfoDot as the digital office for building,
    // managing and growing a business. Every number and title below is read from the published process library (App\Support\HomeLibrary).
    $shown = fn (string $key) => \App\Support\BusinessTools::shown($key);
    $logo = fn (string $key) => \Illuminate\Support\Facades\Vite::asset('resources/img/landing/platforms/'.$key.'.png');
    $first = auth()->check() ? \Illuminate\Support\Str::of(auth()->user()->name)->before(' ')->toString() : null;
    $lib = \App\Support\HomeLibrary::get();
    $levels = \App\Support\Processes\ProcessShape::JOURNEY_LEVELS;
    $stages = \App\Support\Processes\ProcessShape::STAGES;
    $opened = $lib['opened'];
    $examples = ['How do I register a business?', 'How do I price my work?', 'How do I find customers?', 'How do I track my cash?', 'How do I hire my first person?'];
    // In the visitor's own words, one button for each journey level.
    $where = [1 => 'I have an idea', 2 => "I'm getting ready to trade", 3 => 'We trade every day', 4 => "I'm taking on staff", 5 => 'We want to run better', 6 => "We're ready to grow"];
    // The days each platform fixes, in the order the processes call on them most.
    $days = [
        'tasks' => ['Everyone thought someone else was doing it.', 'Dot.Tasks', 'Every step has a person and a date.'],
        'files' => ['The signed quote is somewhere in your email.', 'Dot.Files', 'Contracts, receipts and proof, where you can find them.'],
        'sheet' => ['The budget lives in your head.', 'Dot.Sheet', 'Budgets, counts and registers that add up.'],
        'finance' => ['You did the work. Why are you still waiting to be paid?', 'Dot.Finance', 'Invoices sent, payments followed, books closed.'],
        'forms' => ['The order came in on WhatsApp and nobody wrote it down.', 'Dot.Forms', 'Applications, orders and feedback, captured once.'],
        'hr' => ["Two people aren't coming in and you found out at 8.", 'Dot.HR', 'Leave, reviews and records for the people you employ.'],
    ];
    // A live platform is always named; once the library names it, the count says how often, and the most used come first.
    $days = collect($days)->filter(fn (array $day, string $key): bool => $shown($key) && ($lib['count'] === 0 || ($lib['platforms'][$key] ?? 0) > 0))
        ->sortByDesc(fn (array $day, string $key): int => $lib['platforms'][$key] ?? 0);
    // The researched library: public solutions published by the official InfoDot account (R-14/R-23), newest first.
    $library = \App\Models\Solutions::withoutGlobalScopes()->whereNotNull('seed_key')
        ->where('visibility', \App\Models\Solutions::VISIBILITY_PUBLIC)->whereNull('hidden_at')
        ->orderByDesc('id')->limit(3)->get(['id', 'solution_title']);
    // Owner, 2026-12-12: real businesses from the Business Network, the named ones first, then the most complete profiles the viewer may see.
    $network = \App\Support\NetworkShowcase::for(auth()->user());
    $maxLaw = max([1, ...array_values($lib['laws'])]);
    // The next step page (home/next/page) is this page with its own hero, description and join words, and without the picker its hero already is.
    $hero ??= 'partials.home-hero';
    $joinWords ??= 'Set up your office';
    $picksInHero ??= false;
    $pageDescription ??= 'InfoDot is a digital office for building, managing and growing a business: '.($lib['count'] > 0 ? $lib['count'].' ' : '').'step-by-step business processes, the Dot platforms that do the work, and a place to track progress.';
@endphp
<x-public-layout landing title="InfoDot" :description="$pageDescription">
    {{-- Who publishes this site, for search engines (R-17 §13.3). Facts only: name, address, contact page. --}}
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            ['@type' => 'Organization', 'name' => 'InfoDot', 'url' => route('welcome'), 'logo' => asset('icon-512.png')],
            ['@type' => 'WebSite', 'name' => 'InfoDot', 'url' => route('welcome')],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>

    @include($hero)

    {{-- The next step page's hero ends in a row of six themes, so the index is left out under it (owner, 2026-12-27: declutter). --}}
    @unless ($picksInHero)
    {{-- The chain the brief puts at the centre (know, learn, get the tools, do, track, improve), doubling as the page's own index. --}}
    <nav class="ho-chain" aria-label="How InfoDot works">
        <ol class="ho-wrap ho-chain__list" role="list">
            <li><a href="#where"><strong>Know what to do</strong><span>Where your business is</span></a></li>
            <li><a href="#library"><strong>Learn how</strong><span>Processes, step by step</span></a></li>
            {{-- A link goes only to a section the page has: the opened process and the platforms need a published library and a live platform. --}}
            <li><a href="{{ $opened ? '#process' : '#library' }}"><strong>Get the tools</strong><span>Each step names its platform</span></a></li>
            <li><a href="{{ $days->isNotEmpty() ? '#platforms' : '#office' }}"><strong>Do the work</strong><span>In the right Dot platform</span></a></li>
            <li><a href="#office"><strong>Track progress</strong><span>In your office</span></a></li>
            <li><a href="#different"><strong>Improve</strong><span>Measures on every process</span></a></li>
        </ol>
    </nav>
    @endunless

    {{-- The owner's line (2026-12-24): said once, right under the page's index, in the owner's own words. --}}
    <section class="ho-promise" aria-label="What InfoDot is for">
        <div class="ho-wrap">
            <p class="ho-promise__line" data-reveal>A better, more connected way to build business.</p>
        </div>
    </section>

    @unless ($picksInHero)
    {{-- Know what to do: where the business is today, with the real processes at that level. Without the script every level is shown. --}}
    <section class="ho-sec" id="where" aria-labelledby="where-title" data-hp-reach="where">
        <div class="ho-wrap">
            <p class="ho-step">Know what to do</p>
            <h2 id="where-title" class="ho-h2" data-reveal>Where is your business today?</h2>
            <p class="ho-sub" data-reveal>Pick the one that sounds most like you. InfoDot starts there, with the processes that matter now and none of the ones that don't yet.</p>
            <div class="ho-picker" role="group" aria-label="Where your business is" data-ho-picker hidden>
                @foreach ($where as $level => $words)
                    <button type="button" data-ho-pick="{{ $level }}" aria-pressed="{{ $level === 1 ? 'true' : 'false' }}" aria-controls="ho-level-{{ $level }}">{{ $words }}</button>
                @endforeach
            </div>
            <div class="ho-levels">
                @foreach ($levels as $level => $about)
                    <div class="ho-level-box" id="ho-level-{{ $level }}" data-level="{{ $level }}" aria-live="polite">
                        <div>
                            <p class="ho-stencil">{{ count($lib['levels'][$level]) }}</p>
                            <p class="ho-small">{{ count($lib['levels'][$level]) === 1 ? 'process' : 'processes' }} at level {{ $level }} of 6, in {{ $stages[$about['stage']]['name'] }}</p>
                            <h3 class="ho-h3">{{ $about['name'] }}</h3>
                            <p class="ho-muted">{{ $about['about'] }}</p>
                        </div>
                        @if ($lib['levels'][$level] !== [])
                            <div>
                                <ul class="ho-level-list" role="list">
                                    @foreach (array_slice($lib['levels'][$level], 0, 10) as $title)
                                        <li>{{ $title }}</li>
                                    @endforeach
                                </ul>
                                @if (count($lib['levels'][$level]) > 10)
                                    <p class="ho-small">and {{ count($lib['levels'][$level]) - 10 }} more at this level</p>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            @if ($lib['count'] > 0)
                <div class="ho-stages" aria-label="The processes by stage">
                    @foreach ($stages as $key => $stage)
                        @if ($lib['stages'][$key] > 0)
                            <div class="ho-stages__part ho-stages__part--{{ $key }}" style="flex-grow: {{ $lib['stages'][$key] }}"><i></i><span>{{ $stage['name'] }}: {{ $lib['stages'][$key] }}</span></div>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    @endunless

    {{-- Learn how: the library itself. Anyone can read the titles; opening one is for a business (ProcessLibraryController). --}}
    <section class="ho-sec ho-sec--rule" id="library" aria-labelledby="library-title" data-hp-reach="library">
        <div class="ho-wrap">
            <div class="ho-lib">
                <div>
                    <p class="ho-step">Learn how</p>
                    <h2 id="library-title" class="ho-h2" data-reveal>How to do the things every business has to do.</h2>
                    <p class="ho-sub" data-reveal>Each process tells you what to do, who does it, what you need and how you'll know it worked. Anyone can read the titles.</p>
                    @if ($lib['count'] > 0)
                        <div class="ho-find" data-ho-find hidden>
                            <form class="lp-search ho-find__box" action="{{ route('process-library') }}" method="GET" role="search"><label for="ho-find-library" class="ix-sr">Find a process</label><span class="material-symbols-rounded lp-search__icon" aria-hidden="true">search</span><input id="ho-find-library" type="search" class="lp-search__input" placeholder="What do you need to get done?" autocomplete="off" data-ho-find-input><button type="submit" class="lp-search__go" aria-label="See every process"><x-ix.arrow /></button></form>
                            <ul class="ho-find__hits" role="list" aria-live="polite" data-ho-find-hits></ul>
                        </div>
                    @endif
                    <a class="hp-textlink" href="{{ route('process-library') }}">See every process</a>
                </div>
                @if ($lib['count'] > 0)
                    <div class="ho-slab" data-reveal>
                        <p class="ho-stencil ho-stencil--gold" aria-hidden="true">{{ $lib['count'] }}</p>
                        <dl>
                            <div><dt>{{ number_format($lib['steps']) }}</dt><dd>Steps, each with a person and a timing</dd></div>
                            <div><dt>{{ count($lib['areas']) }}</dt><dd>Business areas</dd></div>
                            <div><dt>6</dt><dd>Levels from an idea to growth</dd></div>
                        </dl>
                    </div>
                @endif
            </div>

            @if ($lib['areas'] !== [])
                <div class="ho-reg" data-reveal>
                    @foreach ($lib['areas'] as $area)
                        <details class="ho-reg__area" @if ($loop->first) open @endif>
                            <summary><span>{{ $area['name'] }}</span><span class="ho-reg__n">{{ count($area['titles']) }}</span></summary>
                            <ul role="list" data-ho-titles>
                                @foreach ($area['titles'] as $title)
                                    <li>{{ $title }}</li>
                                @endforeach
                            </ul>
                        </details>
                    @endforeach
                </div>
            @endif

            @if ($lib['laws'] !== [])
                <div class="ho-law" data-reveal>
                    <div>
                        <h3 class="ho-h3">Written for the rules you actually deal with.</h3>
                        <p class="ho-muted">The processes name the offices, forms and laws a business here runs into, and say what each one needs from you. Counted from the published processes.</p>
                    </div>
                    <ul class="ho-bars" role="list" aria-label="Processes that name each office, form or law">
                        @foreach ($lib['laws'] as $law => $count)
                            <li><span>{{ $law }}</span><span class="ho-bars__bar" aria-hidden="true"><i style="width: {{ round($count / $maxLaw * 100, 1) }}%"></i></span><span class="ho-bars__n">{{ $count }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Questions a process does not cover still have a home: the community and the researched library (R-14, R-23). The homepage
                 is its own search (R-52), so the field lives here. --}}
            <div class="ho-ask" data-reveal>
                <div>
                    <h3 class="ho-h3">Stuck on something no process covers?</h3>
                    <p class="ho-muted">Ask it, and other business owners who have dealt with the same thing answer.</p>
                    @if ($library->isNotEmpty())
                        <p class="ho-small">From the library</p>
                        <ul class="ho-ask__list" role="list">
                            @foreach ($library as $entry)
                                <li><a href="{{ route('solutions.view', $entry->id) }}">{{ \Illuminate\Support\Str::before($entry->solution_title, ': ') }}</a></li>
                            @endforeach
                        </ul>
                        @guest
                            {{-- R-72 (F-05): a visitor is told before following a link that reading asks them to sign in. --}}
                            <p class="ho-small">Reading one asks you to sign in first.</p>
                        @endguest
                    @endif
                </div>
                <div>
                    <form class="lp-search" action="{{ route('solution_search_results') }}" method="GET" role="search">
                        <label for="lp-q" class="ix-sr">Search practical business solutions</label>
                        <span class="material-symbols-rounded lp-search__icon" aria-hidden="true">search</span>
                        <input id="lp-q" class="lp-search__input" type="search" name="search" placeholder="How do I register a business?" autocomplete="off" data-examples="{{ json_encode($examples) }}">
                        <button type="submit" class="lp-search__go" aria-label="Search"><x-ix.arrow /></button>
                    </form>
                    <a class="hp-textlink" href="{{ route('solution_search_results') }}">Browse the questions</a>
                </div>
            </div>
        </div>
    </section>

    {{-- Get the tools: one real process opened, its steps, who does each and when, and the platforms it names. --}}
    @if ($opened)
        <section class="ho-sec ho-sec--rule" id="process" aria-labelledby="process-title" data-hp-reach="process">
            <div class="ho-wrap">
                <p class="ho-step">Get the tools</p>
                <h2 id="process-title" class="ho-h2" data-reveal>Open one and it reads like a plan.</h2>
                <p class="ho-sub" data-reveal>A real process from the library, with who does each step and when.</p>
                <div class="ho-doc" data-reveal>
                    <div class="ho-doc__head">
                        <p class="ho-goal">Your goal: get paid on time</p>
                        <p class="ho-doc__ref"><span class="ho-chip">{{ $opened['area'] }}</span>@if ($opened['level'])<span class="ho-chip">{{ $opened['level'] }}</span>@endif</p>
                        <h3 class="ho-h3 ho-h3--big">{{ $opened['title'] }}</h3>
                        <p class="ho-muted">{{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::after($opened['summary'], ': ')) }}</p>
                        <dl class="ho-doc__facts">
                            <div><dt>Starts when</dt><dd>{{ \Illuminate\Support\Str::before($opened['trigger'], ', or') }}.</dd></div>
                            @if ($opened['measure'] !== '')
                                <div><dt>You'll know it works by</dt><dd>{{ $opened['measure'] }}</dd></div>
                            @endif
                            <div><dt>Reviewed</dt><dd>Every {{ $opened['review'] }} months</dd></div>
                        </dl>
                        @php $openedPlatforms = array_values(array_filter($opened['platforms'], $shown)); @endphp
                        @if ($openedPlatforms !== [])
                            <p class="ho-small">Done with</p>
                            <ul class="ho-doc__plats" role="list">
                                @foreach ($openedPlatforms as $key)
                                    <li><img src="{{ $logo($key) }}" alt="{{ $days[$key][1] ?? 'Dot.'.ucfirst($key) }}" width="72" height="48" loading="lazy" decoding="async"></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div>
                        <ol class="ho-steps" role="list">
                            @foreach ($opened['steps'] as $step)
                                <li>
                                    <span class="ho-steps__n" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <div><strong>{{ $step['title'] }}</strong><span>{{ collect([$step['role'], $step['day'] === null ? null : ($step['day'] === 0 ? 'on the day' : 'day '.$step['day']), $step['approval'] ? 'needs approval' : null])->filter()->join(', ') }}</span></div>
                                </li>
                            @endforeach
                        </ol>
                        <div class="ho-lock">
                            <span class="material-symbols-rounded" aria-hidden="true">key</span>
                            <span>The full instructions for each step, the documents to keep and the measures open with an InfoDot account.</span>
                            <a class="ix-btn" href="{{ route('process-library') }}">See the process library</a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- Do the work: each platform by the day it fixes and the job it does, counted by the processes that name it. Only live platforms. --}}
    @if ($days->isNotEmpty())
        <section class="ho-sec ho-sec--rule" id="platforms" aria-labelledby="platforms-title" data-hp-reach="platforms">
            <div class="ho-wrap">
                <p class="ho-step">Do the work</p>
                <h2 id="platforms-title" class="ho-h2" data-reveal>Every Dot platform fixes a day you've had.</h2>
                <p class="ho-sub" data-reveal>The processes name the platform for each piece of work. These are the ones they call on most.</p>
                <ul class="ho-plats" role="list">
                    @foreach ($days as $key => [$day, $name, $job])
                        <li class="ho-plat" data-reveal>
                            <p class="ho-plat__day">{{ $day }}</p>
                            <img src="{{ $logo($key) }}" alt="" width="84" height="56" loading="lazy" decoding="async">
                            <p class="ho-plat__job"><strong>{{ $name }}</strong>{{ $job }}</p>
                            @if (($lib['platforms'][$key] ?? 0) > 0)
                                <p class="ho-small ho-plat__n">Named in {{ $lib['platforms'][$key] }} {{ $lib['platforms'][$key] === 1 ? 'process' : 'processes' }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
                {{-- R-75: nothing implies every platform comes with every account. --}}
                <p class="ho-small">Which platforms your business can open depends on how access is arranged. To ask what yours can open, <a href="{{ route('contact') }}">use the contact form</a>.</p>
                <a class="hp-textlink" href="{{ route('business-tools') }}">Explore the Dot ecosystem</a>
            </div>
        </section>
    @endif

    {{-- Track progress: the office on a Monday. An example, said so; honest reasons to come back, no streaks. --}}
    <section class="ho-sec ho-sec--rule" id="office" aria-labelledby="office-title" data-hp-reach="office">
        <div class="ho-wrap ho-monday">
            <div>
                <p class="ho-step">Track progress</p>
                <h2 id="office-title" class="ho-h2" data-reveal>A reason to open it on Monday.</h2>
                <p class="ho-sub" data-reveal>Your digital office gathers what needs you from the platforms you use, so the week starts with a list, not a search.</p>
                <dl class="ho-reasons">
                    <div data-reveal><dt>What's due</dt><dd>Steps from the processes you're following, with the person and the date.</dd></div>
                    <div data-reveal><dt>What's waiting on you</dt><dd>Approvals, enquiries and requests from the platforms.</dd></div>
                    <div data-reveal><dt>What comes next</dt><dd>The next process for where your business is, and why it's next.</dd></div>
                    <div data-reveal><dt>How far you've come</dt><dd>Processes done, level by level, from foundations to growth.</dd></div>
                </dl>
                <p class="ho-small" data-reveal>No streaks and no points for opening the page. We only email you when something needs you.</p>
            </div>
            <div class="ho-desk" data-reveal aria-label="An example office on a Monday">
                <div class="ho-desk__top"><span class="ho-plate">YOUR</span><strong>Your business</strong><span>Example office, Monday</span></div>
                <div class="ho-desk__grp">
                    <p class="ho-office__h">Due this week</p>
                    <ul role="list">
                        @if ($shown('finance'))<li><img src="{{ $logo('finance') }}" alt="" width="44" height="30" loading="lazy" decoding="async"><span>Close the books for last month</span><span class="ho-small">Today</span></li>@endif
                        @if ($shown('tasks'))<li><img src="{{ $logo('tasks') }}" alt="" width="44" height="30" loading="lazy" decoding="async"><span>Phone the customer 14 days overdue</span><span class="ho-small">Wednesday</span></li>@endif
                        @if ($shown('sheet'))<li><img src="{{ $logo('sheet') }}" alt="" width="44" height="30" loading="lazy" decoding="async"><span>Update the cash flow forecast</span><span class="ho-small">Friday</span></li>@endif
                    </ul>
                </div>
                <div class="ho-desk__grp">
                    <p class="ho-office__h">Waiting on you</p>
                    <ul role="list">
                        @if ($shown('hr'))<li><img src="{{ $logo('hr') }}" alt="" width="44" height="30" loading="lazy" decoding="async"><span>A leave request</span></li>@endif
                        @if ($shown('forms'))<li><img src="{{ $logo('forms') }}" alt="" width="44" height="30" loading="lazy" decoding="async"><span>Two new orders from your order form</span></li>@endif
                    </ul>
                </div>
                <div class="ho-desk__grp">
                    <p class="ho-office__h">Next for your business</p>
                    <p class="ho-desk__next"><span class="material-symbols-rounded" aria-hidden="true">flag</span><span><strong>Running performance reviews</strong><span class="ho-small">{{ $levels[4]['name'] }}, now that you employ three people</span></span></p>
                </div>
            </div>
        </div>
    </section>

    {{-- Improve: how InfoDot is different from what an owner has probably tried, by what each leaves them to do. No competitor is named. --}}
    <section class="ho-sec ho-sec--rule" id="different" aria-labelledby="different-title" data-hp-reach="different">
        <div class="ho-wrap">
            <p class="ho-step">Improve</p>
            <h2 id="different-title" class="ho-h2" data-reveal>What makes InfoDot different.</h2>
            <p class="ho-sub" data-reveal>You've probably tried one of these. Each helps with one part and leaves the rest to you.</p>
            <div class="ho-diff" data-reveal>
                <div><h3>A folder of templates</h3><p>Guides and documents to download.</p><p class="ho-diff__left"><span>Leaves you to</span>work out when to use them, do the work somewhere else and remember whether it got done.</p></div>
                <div><h3>A box of business apps</h3><p>Accounting, tasks and files, all in one place.</p><p class="ho-diff__left"><span>Leaves you to</span>know what your business should be doing with them, and in what order.</p></div>
                <div><h3>A business directory</h3><p>A listing so people can find you.</p><p class="ho-diff__left"><span>Leaves you to</span>run everything else in the business.</p></div>
                <div class="ho-diff__us"><h3>InfoDot</h3><p>What to do next for where your business is, how to do it step by step, and the platform that does each step.</p><p class="ho-diff__left"><span>And then</span>tracks it in your office, and every process says how you'll know it worked.</p></div>
            </div>
        </div>
    </section>

    {{-- The Business Network: one supporting feature now (brief section 6), with real businesses from it. --}}
    <section class="ho-sec ho-sec--tight" id="network" aria-labelledby="network-title" data-hp-reach="network">
        <div class="ho-wrap">
            <div class="ho-net" data-reveal>
                <span class="material-symbols-rounded" aria-hidden="true">storefront</span>
                <div>
                    <h2 id="network-title" class="ho-h3">Looking for a supplier, a customer or a partner?</h2>
                    <p class="ho-muted">The Business Network is where businesses on InfoDot find each other. List yours when you're ready, and customers can find you and book you online.</p>
                </div>
                <a class="ix-btn" href="{{ route('businesses.index') }}">Browse the Business Network</a>
            </div>
            @if ($network->isNotEmpty())
                <ul class="hs-how__bizlist ho-net__list" aria-label="On the Business Network">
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
            @endif
        </div>
    </section>

    {{-- Trust: what is true today, in plain words. Detail lives on the pages linked below. --}}
    <section class="ix-pubsec ix-pubsec--tint hp-trust" aria-labelledby="trust-title" data-hp-reach="trust">
        <h2 id="trust-title" data-reveal>Can I trust it?</h2>
        <p class="ix-pubsec__lede hs-trust__lede" data-reveal>Every process names its sources and is checked by a reviewer before anyone sees it. Every solution shows whether it is a community answer, an accepted solution or one a moderator has checked. Nothing is marked verified unless someone other than the writer checked it. Your company's information stays with your company unless you choose to make it public.</p>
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

    {{-- The close: why, in the brief's closing words, and what anyone can do against what opens with an account. Each join link says which
         part of the page it came from (?from=), counted with the sign-up. --}}
    <section class="ho-close hs-close" id="join" aria-labelledby="cta-title" data-hp-reach="close">
        <div class="ho-wrap ho-close__inner">
            <div>
                <h2 id="cta-title" class="ho-close__title">You started a business to build something.</h2>
                <p class="ho-close__line">InfoDot helps you work out what comes next, gives you a practical way to get there and connects you to the tools to make it happen.</p>
                <div class="ho-close__actions">
                    @auth
                        <a href="{{ route('dashboard') }}" class="ix-btn ho-btn ho-btn--ink">Go to your Home</a>
                        <a href="#library" class="ix-btn ho-btn ho-btn--outline">Browse the processes</a>
                    @else
                        <a href="{{ route('register', ['from' => 'close']) }}" class="ix-btn ho-btn ho-btn--ink" data-hp-event="close_cta">Join InfoDot</a>
                        <a href="#library" class="ix-btn ho-btn ho-btn--outline" data-hp-event="close_explore">Browse the processes</a>
                    @endauth
                </div>
                @guest
                    <p class="ho-close__support">Already have an account? <a href="{{ route('login') }}">Sign in</a>.</p>
                @endguest
                <dl class="ho-doubts">
                    <div><dt>Do I need a registered company?</dt><dd>No. A company here can be just you.</dd></div>
                    <div><dt>Who sees what I ask?</dt><dd>Only your company, unless you choose to make it public.</dd></div>
                    <div><dt>What if I only want answers?</dt><dd>Then only use the answers. The rest is there when you need it.</dd></div>
                </dl>
            </div>
            <div class="ho-get">
                <h3>Anyone can</h3>
                <ul role="list">
                    <li>Read the titles of every process</li>
                    <li>Follow one process step by step on this page</li>
                    <li>Read the public questions and answers</li>
                    <li>Find businesses in the Business Network</li>
                </ul>
                <h3>With an InfoDot account</h3>
                <ul role="list">
                    <li>Your own office, starting from where your business is</li>
                    <li>Every process in full, and starting one as your own</li>
                    <li>Steps that open the Dot platforms your business can use</li>
                    <li>A page for your business in the Business Network</li>
                </ul>
            </div>
        </div>
    </section>

    {{-- On a phone, the join button stays in reach between the hero and the close (landing.js shows and hides it). --}}
    @guest
        <div class="hs-bar" data-hs-bar hidden>
            <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn ix-btn--primary">{{ $joinWords }}</a>
            <span><a href="{{ route('login') }}">Sign in</a></span>
        </div>
    @endguest
</x-public-layout>
