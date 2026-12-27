@php
    /*
     * R-56: the public Business Tools page. Every fact about a platform (name, tagline, capabilities, declared connections) is read from the
     * catalogue by App\Support\BusinessTools; the words around them come from config/business_tools.php. Nothing here is typed in by hand.
     */
    $tools = $page['tools'];
    $groups = $page['groups'];
    $needs = $page['needs'];
    $processes = $page['processes'];
    $processTotal = $processes['total'];
    $library = route('process-library');
    // Each stage borrows the colour of the pillar it replaced (owner, 2026-12-15: the page now follows InfoDot's processes).
    $stageTone = ['start' => 'discover', 'manage' => 'manage', 'grow' => 'grow'];
    $signedIn = auth()->check();
    $join = route('register');
    $open = $signedIn ? route('ecosystem.widget') : $join;

    // The plate (stencilled code and colour) of the group a platform sits in, for its label on screen.
    $plateOf = [];
    foreach ($groups as $group) {
        foreach ($group['tools'] as $key) {
            $plateOf[$key] = $group['plate'];
        }
    }

    // How each group lays out its showcases. a/b put the screen left/right, feature gives the screen the full width, duo sits two to a row.
    $layouts = [
        'understand' => ['a', 'b'],
        'money' => ['feature'],
        'people' => ['feature'],
        'work' => ['b', 'a'],
        'information' => ['a', 'b', 'duo', 'duo', 'duo', 'duo'],
        'communicate' => ['a', 'b'],
        'customers' => ['b', 'a', 'feature'],
        'specialised' => ['a', 'b', 'a'],
    ];

    // The screens that open the page: six real product screens at different depths, around InfoDot's own gate.
    $bays = collect(['finance', 'analytics', 'projects', 'hr', 'tasks', 'docs'])->filter(fn ($key) => isset($tools[$key]))->values();
    $cta = function (array $tool) use ($signedIn): array {
        if (! ($tool['ready'] ?? true)) {
            return [null, 'Getting ready'];
        }
        if ($signedIn) {
            return [route('platforms.show', $tool['key']), ($tool['core'] ? 'Open ' : 'Explore ').$tool['name']];
        }

        return [route('register'), ($tool['core'] ? 'Get started with ' : 'Explore ').$tool['name']];
    };
@endphp
<x-public-layout title="Business tools" motion="tools" description="The Dot platforms behind InfoDot's step by step business processes: money, people, tasks, files, documents, forms, sales and more, all opened from one InfoDot account.">
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => 'Business tools',
        'url' => route('business-tools'),
        'description' => 'The Dot platforms behind InfoDot\'s step by step business processes, all opened from one InfoDot account.',
        'mainEntity' => [
            '@type' => 'ItemList',
            'itemListElement' => collect($tools)->values()->map(fn ($tool, $i) => [
                '@type' => 'ListItem', 'position' => $i + 1, 'name' => $tool['name'], 'url' => route('business-tools').'#tool-'.$tool['key'],
            ])->all(),
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>

    {{-- 1. The opening (owner, 2026-12-15): the platforms are where the steps of InfoDot's processes get done, shown as real product screens around one gate. --}}
    <div class="bt-band">
    <section class="bt-hero" aria-labelledby="bt-title">
        <div class="bt-hero__copy">
            <h1 id="bt-title" class="bt-hero__title" data-bt-hero>The tools behind every step of your business.</h1>
            <p class="bt-hero__lead" data-bt-hero>
                @if ($processTotal > 0)
                    InfoDot gives your business an office and {{ $processTotal }} step by step processes. When a step needs real work done, it names the Dot platform that does it.
                @else
                    InfoDot gives your business an office and step by step processes. When a step needs real work done, it names the Dot platform that does it.
                @endif
            </p>
            <p class="bt-hero__desc" data-bt-hero>Send the invoice in Dot.Finance. Keep the certificate in Dot.Files. Give the reminder to someone in Dot.Tasks. Every platform opens from your one InfoDot account, so you never have to work out which app to use for what.</p>
            <div class="bt-hero__actions" data-bt-hero>
                <a href="#platforms" class="ix-btn ix-btn--primary lp-btn">See the platforms</a>
                @if ($signedIn)
                    <a href="{{ $open }}" class="ix-btn lp-btn">Open your platforms</a>
                @else
                    <a href="{{ $library }}" class="ix-btn lp-btn">Browse the processes</a>
                @endif
            </div>
        </div>

        <div class="bt-yard" aria-hidden="true" data-yard>
            @foreach ($bays as $i => $key)
                @php
                    $tool = $tools[$key];
                @endphp
                <figure class="bt-bay bt-bay--{{ $i + 1 }}" data-depth="{{ [0.5, 1.1, 0.8, 1.4, 1.7, 0.7][$i] ?? 1 }}">
                    <span class="bt-plate bt-plate--{{ $plateOf[$key]['tone'] }}">{{ $plateOf[$key]['code'] }}</span>
                    <img src="{{ $tool['screen']['src'] }}" srcset="{{ $tool['screen']['srcset'] }}" sizes="(min-width: 1100px) 36vw, 70vw" width="960" height="600" alt="" decoding="async" @if ($i > 1) loading="lazy" @endif>
                </figure>
            @endforeach
            <p class="bt-gate">
                <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/brand/logo_white.png') }}" alt="" width="319" height="130" decoding="async">
                <span>One account</span>
            </p>
        </div>
    </section>
    </div>

    {{-- 2. Where the tools fit: InfoDot's order of work, then the three stages of the process library and the platforms each stage leans on most.
         The counts and the platforms are read from the published processes (BusinessTools::processUse), never typed in. --}}
    <section class="bt-picture" id="ecosystem" aria-labelledby="picture-title">
        <div class="bt-picture__intro">
            <h2 id="picture-title" data-reveal>Know what to do. Learn how. Then do it in the right tool.</h2>
            <p class="lp-lede" data-reveal>InfoDot works in one order. Your office shows where your business is and what to work on next. A process breaks the job into steps. Each step points to the platform that gets it done, and the process keeps track of what you have finished.</p>
            <ol class="bt-chain" role="list" data-reveal>
                <li>Know what to do</li>
                <li>Learn how</li>
                <li class="is-here">Get the tools</li>
                <li class="is-here">Do the work</li>
                <li>Track progress</li>
                <li>Improve</li>
            </ol>
        </div>
        <div class="bt-pillars">
            @foreach ($processes['stages'] as $stageKey => $stage)
                @php
                    $stageTools = collect($stage['tools'])->filter(fn ($key) => isset($tools[$key]))->take(5);
                @endphp
                <article class="bt-pillar bt-pillar--{{ $stageTone[$stageKey] ?? 'manage' }}" data-pillar aria-labelledby="bt-{{ $stageKey }}-h">
                    <h3 id="bt-{{ $stageKey }}-h" class="bt-pillar__word">{{ $stage['name'] }}</h3>
                    <div class="bt-pillar__body">
                        <p class="bt-pillar__line" data-reveal>{{ $stage['about'] }}</p>
                        @if ($stage['count'] > 0)
                            <p class="bt-pillar__count" data-reveal><a href="{{ $library }}#stage-{{ $stageKey }}">{{ $stage['count'] }} {{ Str::plural('process', $stage['count']) }}</a>@if ($stageTools->isNotEmpty()), most often done in:@endif</p>
                        @endif
                        @if ($stageTools->isNotEmpty())
                            <ul class="bt-pillar__tools" data-reveal>
                                @foreach ($stageTools as $key)
                                    <li><a href="#tool-{{ $key }}">{{ $tools[$key]['name'] }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    {{-- 3. Start from the need, not the product. Each need names the platforms whose catalogue capabilities cover it. --}}
    <section class="bt-finder" id="finder" aria-labelledby="finder-title">
        <div class="bt-finder__head">
            <h2 id="finder-title" data-reveal>What does your business need help with?</h2>
            <p class="lp-lede" data-reveal>Pick the need that sounds most like yours. Each one points to the platforms that cover it, and nothing is switched on or changed by looking.</p>
        </div>
        <ul class="bt-needs" role="list">
            @foreach ($needs as $need)
                <li class="bt-need" data-need data-reveal>
                    <p class="bt-need__label">{{ $need['label'] }}</p>
                    <ul class="bt-need__tools" role="list">
                        @foreach ($need['tools'] as $key)
                            <li><a href="#tool-{{ $key }}" data-need-link="{{ $key }}">{{ $tools[$key]['name'] }}</a></li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- 4. The platforms, by what a business is trying to do. Every live platform has its own showcase. --}}
    <section class="bt-platforms" id="platforms" aria-labelledby="platforms-title">
        <div class="bt-platforms__head">
            <h2 id="platforms-title" data-reveal>Every platform, and the processes that use it.</h2>
            <p class="lp-lede" data-reveal>Each group starts with the problem it solves. Each platform says what it does, why a business needs it, and which InfoDot processes send their steps to it.</p>
        </div>

        <div class="bt-platforms__layout">
            <nav class="bt-rail" aria-label="Tool groups" data-rail>
                <ul role="list">
                    @foreach ($groups as $group)
                        <li><a href="#group-{{ $group['key'] }}" data-rail-link="{{ $group['key'] }}"><span class="bt-plate bt-plate--{{ $group['plate']['tone'] }}">{{ $group['plate']['code'] }}</span><span class="bt-rail__title">{{ $group['title'] }}</span></a></li>
                    @endforeach
                </ul>
            </nav>

            <div class="bt-groups">
                @foreach ($groups as $group)
                    <section class="bt-group" id="group-{{ $group['key'] }}" aria-labelledby="group-{{ $group['key'] }}-h" data-group>
                        <header class="bt-group__head">
                            <span class="bt-plate bt-plate--{{ $group['plate']['tone'] }} bt-plate--lg" aria-hidden="true">{{ $group['plate']['code'] }}</span>
                            <h3 id="group-{{ $group['key'] }}-h" data-reveal>{{ $group['title'] }}</h3>
                            <p class="bt-group__problem" data-reveal>{{ $group['problem'] }}</p>
                            <p class="bt-group__together" data-reveal>{{ $group['together'] }}</p>
                        </header>

                        <div class="bt-group__list">
                            @foreach ($group['tools'] as $index => $key)
                                @php
                                    $tool = $tools[$key];
                                    $variant = $layouts[$group['key']][$index] ?? 'a';
                                    [$ctaHref, $ctaLabel] = $cta($tool);
                                @endphp
                                <article class="bt-tool bt-tool--{{ $variant }}" id="tool-{{ $key }}" aria-labelledby="tool-{{ $key }}-h" data-tool>
                                    <figure class="bt-tool__screen" data-screen>
                                        <div class="bt-frame">
                                            <img src="{{ $tool['screen']['src'] }}" srcset="{{ $tool['screen']['srcset'] }}" sizes="(min-width: 1100px) {{ $variant === 'feature' ? '900px' : ($variant === 'duo' ? '420px' : '560px') }}, 92vw" width="960" height="600" alt="A screen from {{ $tool['name'] }}, shown with demonstration data" loading="lazy" decoding="async">
                                        </div>
                                        <figcaption>{{ $tool['name'] }}, with demonstration data</figcaption>
                                    </figure>

                                    <div class="bt-tool__body">
                                        <p class="bt-tool__id"><img src="{{ $tool['logo'] }}" alt="{{ $tool['name'] }}" loading="lazy" decoding="async"><span class="bt-tool__role">{{ $tool['role'] }}</span></p>
                                        <h4 id="tool-{{ $key }}-h" class="bt-tool__headline">{{ $tool['headline'] }}</h4>
                                        <p class="bt-tool__tagline">{{ $tool['tagline'] }}.</p>

                                        <dl class="bt-tool__story">
                                            <div><dt>The everyday problem</dt><dd>{{ $tool['problem'] }}</dd></div>
                                            <div><dt>Why your business needs it</dt><dd>{{ $tool['why'] }}</dd></div>
                                        </dl>

                                        @if (($used = $processes['tools'][$key] ?? null) !== null)
                                            @php
                                                $examples = collect($used['examples'])->map(fn ($p) => '<a href="'.e(route('process-library.show', $p['slug'])).'">'.e($p['title']).'</a>')->all();
                                                $lastExample = array_pop($examples);
                                                $examplesHtml = $examples === [] ? $lastExample : implode(', ', $examples).' and '.$lastExample;
                                            @endphp
                                            <p class="bt-tool__used">Used in <a href="{{ $library }}">{{ $used['count'] }} {{ Str::plural('business process', $used['count']) }}</a>, such as {!! $examplesHtml !!}.</p>
                                        @endif

                                        <div class="bt-more">
                                            <input type="checkbox" id="more-{{ $key }}" class="bt-more__check">
                                            <label for="more-{{ $key }}" class="bt-more__label"><span>What {{ $tool['name'] }} does and how it helps you grow</span><span class="material-symbols-rounded" aria-hidden="true">expand_more</span></label>
                                            <div class="bt-more__body">
                                            <p class="bt-tool__label">What it does</p>
                                            <ul class="lp-checks bt-tool__caps" role="list">
                                                @foreach ($tool['capabilities'] as $capability)
                                                    <li>{{ $capability }}</li>
                                                @endforeach
                                            </ul>

                                            <dl class="bt-tool__story bt-tool__story--grow">
                                                <div><dt>How it helps you grow</dt><dd>{{ $tool['growth'] }}</dd></div>
                                            </dl>

                                            @isset($tool['note'])
                                                <p class="bt-tool__note">{{ $tool['note'] }}</p>
                                            @endisset

                                            <p class="bt-tool__outcome">{{ $tool['outcome'] }}</p>

                                            @if ($tool['connects'] !== [])
                                                @php
                                                    $works = collect($tool['connects'])->map(fn ($link) => isset($tools[$link['key']])
                                                        ? '<a href="#tool-'.e($link['key']).'">'.e($link['name']).'</a>' : e($link['name']))->all();
                                                    $lastWork = array_pop($works);
                                                    $worksHtml = $works === [] ? $lastWork : implode(', ', $works).' and '.$lastWork;
                                                @endphp
                                                <p class="bt-tool__works">Connects with {!! $worksHtml !!}.</p>
                                            @endif
                                            </div>
                                        </div>

                                        @if ($ctaHref)
                                            <p class="bt-tool__cta"><a href="{{ $ctaHref }}" class="ix-btn lp-btn">{{ $ctaLabel }}</a></p>
                                        @else
                                            {{-- Owner, 2026-12-11: shown so people know it is coming, with nothing to open yet. --}}
                                            <p class="bt-tool__cta bt-tool__ready"><span class="ix-chip">Getting ready</span><span>We are getting {{ $tool['name'] }} ready. It opens here as soon as it is ready.</span></p>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 5. How it works with an account: one account, one office, each step in its tool, and what decides what you can open. --}}
    <section class="bt-access" id="access" aria-labelledby="access-title">
        <div class="bt-access__head">
            <h2 id="access-title" data-reveal>One account. One office. Every tool in its place.</h2>
            <p class="lp-lede" data-reveal>You register once, here. There is no separate sign up for each platform, and the process tells you which one each step needs.</p>
        </div>
        <ol class="bt-access__steps" role="list" data-journey>
            <li data-stage><h3>Create your InfoDot account.</h3><p>One account is the way in to your office and to every platform. Nothing else is created behind your back.</p></li>
            <li data-stage><h3>Your office shows where you are.</h3><p>Tell InfoDot about your business and your office suggests what to work on next, from registering to hiring to growing.</p></li>
            <li data-stage><h3>Follow a process, step by step.</h3><p>Pick a process, or the one your office suggests. Each step says what to do, who does it and which platform does the work.</p></li>
            <li data-stage><h3>Add tools as your business grows.</h3><p>What you can open depends on your business and how access to each platform is arranged. Start with what today's steps need, and add more later.</p></li>
        </ol>
    </section>

    {{-- 6. The close. --}}
    {{-- R-70: the aim, before the closing invitation. --}}
    @include('partials.aim', ['id' => 'bt-aim'])

    <section class="ix-pubcta bt-cta" aria-labelledby="bt-cta-title">
        <div class="ix-pubcta__inner">
            <h2 id="bt-cta-title" data-cta-title>Start with the step in front of you.</h2>
            <p class="hp-cta__lede" data-reveal>Pick a process, follow its steps, and do each one in the platform it points to. Your office keeps track while you work.</p>
            <div class="ix-pubhero__actions" data-reveal>
                @if ($signedIn)
                    <a href="{{ $open }}" class="ix-btn ix-btn--primary">Open your platforms</a>
                @else
                    <a href="{{ $join }}" class="ix-btn ix-btn--primary">Join InfoDot</a>
                @endif
                <a href="{{ $library }}" class="ix-btn">Browse the processes</a>
            </div>
            <p class="hp-cta__support" data-reveal>Start small. Add tools as your needs change.</p>
        </div>
    </section>
</x-public-layout>
