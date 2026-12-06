@php
    $view = new \App\Support\Earn\PackView($pack);
    $steps = $view->steps();
    $price = $view->price();
    $plan = $view->plan();
    $script = $view->script();
    $sources = $view->sources();
    $tools = $pack->toolNames();
    $stepCount = count($steps);
    $kitOpen = app(\App\Services\Earn\EarnFeatures::class)->available('starter_kits');
    $rail = array_values(array_filter([
        $stepCount ? ['route', 'The route'] : null,
        trim((string) $pack->who_buys) !== '' ? ['who', 'Who pays'] : null,
        trim((string) $pack->price_note) !== '' ? ['price', 'Set your price'] : null,
        trim((string) $pack->needs) !== '' ? ['needs', 'What you need'] : null,
        trim((string) $pack->first_customer) !== '' ? ['first', 'First customer'] : null,
        trim((string) $pack->templates) !== '' ? ['templates', 'Templates'] : null,
        trim((string) $pack->legal_tax) !== '' ? ['legal', 'Legal and tax'] : null,
        trim((string) $pack->first_1000) !== '' ? ['plan', 'First R1 000'] : null,
        $sources !== [] ? ['sources', 'Sources'] : null,
    ]));
@endphp
<x-app-layout :title="$pack->title">
    <header class="ix-yard ix-yard--pack">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn.packs') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All business packs</a></p>
            <h1 class="ix-yard__h">{{ $pack->title }}</h1>
            <p class="ix-lede">{{ $pack->offer }}</p>
        </div>
        <div class="ix-yard__go">
            @if ($stepCount)<a class="ix-btn ix-btn--primary" href="#route" data-head-next><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span><span data-head-next-label>Start at step 1</span></a>@endif
            @if ($kitOpen)<a class="ix-btn" href="{{ route('earn.kit', $pack) }}"><span class="material-symbols-rounded" aria-hidden="true">folder_special</span>Set up my starter kit</a>@endif
            @if ($gigsOpen)<a class="ix-btn" href="{{ route('gigs.index') }}"><span class="material-symbols-rounded" aria-hidden="true">payments</span>Look for paid gigs while you start</a>@endif
        </div>
    </header>
    <dl class="ix-packfacts">
        <div><dt>Starts with</dt><dd>{{ \App\Models\BusinessPack::STARTS_WITH[$pack->starts_with] ?? $pack->starts_with }}</dd></div>
        <div><dt>Where</dt><dd>{{ \App\Models\BusinessPack::PLACES[$pack->place] ?? '' }}</dd></div>
        <div @class(['is-free' => $pack->budget_cents === 0])><dt>Money to start</dt><dd>{{ $pack->budget_cents === 0 ? 'R0 extra' : $pack->budgetLabel() }}</dd></div>
        <div><dt>Time</dt><dd><b>{{ $pack->hours_per_week }}</b> hours a week</dd></div>
        @if ($stepCount)<div><dt>Route</dt><dd><b>{{ $stepCount }}</b> steps</dd></div>@endif
        @if ($ratingCount >= 3)<div><dt>Rated</dt><dd><b>{{ $ratingAverage }}</b> of 5 by {{ $ratingCount }}</dd></div>@endif
    </dl>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    <div class="ix-route" data-route="{{ $pack->slug }}">
        <aside class="ix-route__rail" aria-label="On this pack">
            @if ($stepCount)
                <div class="ix-route__meter" data-meter>
                    <p class="ix-route__count"><b data-count>0</b> of {{ $stepCount }} steps done</p>
                    <div class="ix-route__bar" role="progressbar" aria-label="Steps done" aria-valuemin="0" aria-valuemax="{{ $stepCount }}" aria-valuenow="0" data-bar><i></i></div>
                    <p class="ix-route__cheer" data-cheer>Start with step 1.</p>
                    <a class="ix-btn ix-btn--sm" href="#route" data-next hidden>Go to step <span data-next-n>1</span></a>
                </div>
            @endif
            <nav>
                <ol class="ix-route__jump">
                    @foreach ($rail as [$id, $label])
                        <li><a href="#{{ $id }}" data-rail-to="{{ $id }}">{{ $label }}</a></li>
                    @endforeach
                </ol>
            </nav>
        </aside>

        <div class="ix-route__main">
            @if ($stepCount)
                <section class="ix-chap" id="route" aria-labelledby="route-h">
                    <h2 class="ix-chap__h" id="route-h"><span class="material-symbols-rounded" aria-hidden="true">format_list_numbered</span>The route, one step at a time</h2>
                    <p class="ix-chap__intro">Do them in order. Each step ends with how you will know it is done. Tick it and the page keeps count for you on this device.</p>
                    <ol class="ix-legs">
                        @foreach ($steps as $s)
                            <li class="ix-leg" id="step-{{ $s['n'] }}" data-step="{{ $s['n'] }}">
                                <span class="ix-leg__no" aria-hidden="true"><span class="ix-leg__n">{{ str_pad((string) $s['n'], 2, '0', STR_PAD_LEFT) }}</span><span class="material-symbols-rounded">check</span></span>
                                <div class="ix-leg__body">
                                    <h3 class="ix-leg__t"><span class="ix-sr">Step {{ $s['n'] }}: </span>{{ $s['title'] }}</h3>
                                    @foreach ($s['sentences'] as $i => $sentence)
                                        <p class="{{ $i === 0 ? 'ix-leg__lead' : 'ix-leg__line' }}">{{ $sentence }}</p>
                                    @endforeach
                                    @if ($s['done'] !== '')
                                        <label class="ix-leg__done">
                                            <input type="checkbox" data-step-done>
                                            <span class="ix-leg__tick" aria-hidden="true"><span class="material-symbols-rounded">check</span></span>
                                            <span class="ix-leg__donetext"><b>You are done when</b> {{ lcfirst($s['done']) }}</span>
                                        </label>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                    <p class="ix-route__finish" role="status"><span class="ix-stamp">ROUTE DONE</span> Every step is ticked. Now put your first R1 000 plan to work below, and keep your records as you go.</p>
                </section>
            @endif

            @if (trim((string) $pack->who_buys) !== '')
                <section class="ix-chap" id="who" aria-labelledby="who-h">
                    <h2 class="ix-chap__h" id="who-h"><span class="material-symbols-rounded" aria-hidden="true">groups</span>Who pays you</h2>
                    <div class="ix-pk-rows">
                        @foreach ($view->labelled('who_buys') as $row)
                            <p class="{{ $row['label'] ? 'ix-pk-row' : 'ix-pk-row ix-pk-row--plain' }}">@if ($row['label'])<b>{{ $row['label'] }}</b>@endif<span>{{ $row['text'] }}</span></p>
                        @endforeach
                    </div>
                </section>
            @endif

            @if (trim((string) $pack->price_note) !== '')
                <section class="ix-chap" id="price" aria-labelledby="price-h">
                    <h2 class="ix-chap__h" id="price-h"><span class="material-symbols-rounded" aria-hidden="true">payments</span>Set your price</h2>
                    <div class="ix-pk-rows">
                        @foreach ($price['rest'] as $line)<p class="ix-pk-row ix-pk-row--plain"><span>{{ $line }}</span></p>@endforeach
                    </div>
                    @if ($price['example'] !== [])
                        <figure class="ix-worked">
                            <figcaption>Worked example: use your own numbers</figcaption>
                            @foreach ($price['example'] as $line)<p>{{ $line }}</p>@endforeach
                        </figure>
                    @endif
                </section>
            @endif

            @if (trim((string) $pack->needs) !== '')
                <section class="ix-chap" id="needs" aria-labelledby="needs-h">
                    <h2 class="ix-chap__h" id="needs-h"><span class="material-symbols-rounded" aria-hidden="true">checklist</span>What you need</h2>
                    <ul class="ix-needs">
                        @foreach ($pack->lines('needs') as $line)<li><span class="material-symbols-rounded" aria-hidden="true">check_circle</span><span>{{ $line }}</span></li>@endforeach
                    </ul>
                </section>
            @endif

            @if (trim((string) $pack->first_customer) !== '')
                <section class="ix-chap" id="first" aria-labelledby="first-h">
                    <h2 class="ix-chap__h" id="first-h"><span class="material-symbols-rounded" aria-hidden="true">chat</span>Your first customer</h2>
                    @if ($script)
                        <div class="ix-say">
                            <p class="ix-say__label">Send this, then change the blanks</p>
                            <blockquote class="ix-say__text" id="say-text">{{ $script }}</blockquote>
                            <button class="ix-btn ix-btn--sm ix-say__copy" type="button" data-copy-text="say-text" hidden><span class="material-symbols-rounded" aria-hidden="true">content_copy</span><span data-copy-label>Copy message</span></button>
                        </div>
                    @endif
                    <div class="ix-pk-rows">
                        @foreach ($view->firstCustomerRest() as $row)
                            <p class="{{ $row['label'] ? 'ix-pk-row' : 'ix-pk-row ix-pk-row--plain' }}">@if ($row['label'])<b>{{ $row['label'] }}</b>@endif<span>{{ $row['text'] }}</span></p>
                        @endforeach
                    </div>
                </section>
            @endif

            @if (trim((string) $pack->templates) !== '')
                <section class="ix-chap" id="templates" aria-labelledby="templates-h">
                    <h2 class="ix-chap__h" id="templates-h"><span class="material-symbols-rounded" aria-hidden="true">description</span>Templates to make</h2>
                    <p class="ix-chap__intro">Make these once. Keep them where you can find them in a minute.</p>
                    <dl class="ix-defs">
                        @foreach ($view->labelled('templates') as $row)
                            <div>@if ($row['label'])<dt>{{ $row['label'] }}</dt>@endif<dd>{{ $row['text'] }}</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endif

            @if (trim((string) $pack->legal_tax) !== '')
                <section class="ix-chap" id="legal" aria-labelledby="legal-h">
                    <h2 class="ix-chap__h" id="legal-h"><span class="material-symbols-rounded" aria-hidden="true">gavel</span>Legal and tax</h2>
                    <p class="ix-chap__intro">General information, not advice. Ask a registered professional about your own situation.</p>
                    <dl class="ix-defs">
                        @foreach ($view->labelled('legal_tax') as $row)
                            <div>@if ($row['label'])<dt>{{ $row['label'] }}</dt>@endif<dd>{{ $row['text'] }}</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endif

            @if (trim((string) $pack->first_1000) !== '')
                <section class="ix-chap" id="plan" aria-labelledby="plan-h">
                    <h2 class="ix-chap__h" id="plan-h"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Your first R1 000</h2>
                    @if ($plan['headline'] !== [])
                        <div class="ix-worked ix-worked--goal">
                            <p class="ix-worked__cap">The arithmetic</p>
                            @foreach ($plan['headline'] as $line)<p>{{ $line }}</p>@endforeach
                        </div>
                    @endif
                    @if ($plan['weeks'] !== [])
                        <ol class="ix-weeks">
                            @foreach ($plan['weeks'] as $w)<li><b>{{ $w['label'] }}</b><span>{{ $w['text'] }}</span></li>@endforeach
                        </ol>
                    @endif
                    @foreach ($plan['notes'] as $line)<p class="ix-hint">{{ $line }}</p>@endforeach
                </section>
            @endif

            @if ($tools !== [])
                <section class="ix-chap" id="tools" aria-labelledby="tools-h">
                    <h2 class="ix-chap__h" id="tools-h"><span class="material-symbols-rounded" aria-hidden="true">apps</span>Tools in the kit</h2>
                    <p class="ix-chap__intro">{{ implode(', ', $tools) }}, opened with your InfoDot account.</p>
                </section>
            @endif

            @if ($sources !== [])
                <section class="ix-chap" id="sources" aria-labelledby="sources-h">
                    <h2 class="ix-chap__h" id="sources-h"><span class="material-symbols-rounded" aria-hidden="true">newspaper</span>Where this came from</h2>
                    <details class="ix-srcs">
                        <summary>{{ count($sources) }} sources read for this pack</summary>
                        <ul>
                            @foreach ($sources as $src)
                                <li>@if ($src['url'])<a href="{{ $src['url'] }}" rel="noopener" target="_blank">{{ $src['title'] }}</a>@else{{ $src['title'] }}@endif<span>{{ $src['publisher'] }}@if ($src['date'] !== '' && $src['date'] !== 'undated'), {{ $src['date'] }}@endif</span></li>
                            @endforeach
                        </ul>
                    </details>
                </section>
            @endif

            <p class="ix-hint">Prices are examples, not promises: what you earn depends on you and your customers. Legal and tax notes are general information, not advice. Reviewed {{ $pack->reviewed_at?->format('j M Y') }}, version {{ $pack->version }}.</p>

            @auth
                <section class="ix-gig__act" aria-labelledby="rate-h">
                    <h2 class="ix-h2" id="rate-h">Was this pack useful?</h2>
                    <form class="ix-form" method="post" action="{{ route('earn.pack.rate', $pack) }}">
                        @csrf
                        <fieldset class="ix-field"><legend class="ix-label">Out of 5</legend>
                            <div class="ix-gig__score">@foreach (range(1, 5) as $n)<label class="ix-check"><input type="radio" name="score" value="{{ $n }}" @checked($mine === $n) required> <span>{{ $n }}</span></label>@endforeach</div>
                        </fieldset>
                        <div class="ix-actions"><button class="ix-btn ix-btn--sm" type="submit">{{ $mine ? 'Change my rating' : 'Rate' }}</button></div>
                    </form>
                    <details class="ix-gig__report">
                        <summary>Suggest an improvement</summary>
                        <form class="ix-form" method="post" action="{{ route('earn.pack.suggest', $pack) }}">
                            @csrf
                            <div class="ix-field"><label class="ix-label" for="suggestion">What should change?</label><textarea class="ix-textarea" id="suggestion" name="suggestion" rows="4" maxlength="2000" required></textarea>
                                <p class="ix-hint">A reviewer reads every suggestion before a pack is updated.</p></div>
                            <div class="ix-actions"><button class="ix-btn ix-btn--sm" type="submit">Send suggestion</button></div>
                        </form>
                    </details>
                </section>
            @endauth
        </div>
    </div>

    <section class="ix-packnext" aria-labelledby="next-h">
        <h2 class="ix-packnext__h" id="next-h">Not the one for you?</h2>
        <div class="ix-packnext__go">
            @if ($another)<a class="ix-btn" href="{{ route('earn.pack', $another) }}" data-yard-lucky><span class="material-symbols-rounded" aria-hidden="true">bolt</span>Pick another for me</a>@endif
            <a class="ix-btn" href="{{ route('earn.packs') }}"><span class="material-symbols-rounded" aria-hidden="true">grid_view</span>See all the packs</a>
        </div>
    </section>
</x-app-layout>
