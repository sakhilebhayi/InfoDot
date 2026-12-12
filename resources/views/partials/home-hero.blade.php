{{-- The hero. A visitor is asked how business is going, with what InfoDot gives a business said underneath and an example office beside it
     (owner, 2026-12-12, the repositioned homepage). The office uses real step names from the library and says it is an example. A signed-in
     person is greeted instead, beside a photograph. --}}
@php
    $img = fn (string $name) => \Illuminate\Support\Facades\Vite::asset('resources/img/pages/'.$name);
    $logo = fn (string $key) => \Illuminate\Support\Facades\Vite::asset('resources/img/landing/platforms/'.$key.'.png');
    $live = fn (string $key) => \App\Support\BusinessTools::shown($key);
    $opened = $lib['opened'] ?? null;
    // Only steps that exist in the published library, each with a platform that is live.
    $today = collect([
        $opened && isset($opened['steps'][4]) ? ['tasks', $opened['steps'][4]['title'], $opened['title'].', step 5 of '.count($opened['steps'])] : null,
        in_array('Monthly bookkeeping close', $lib['levels'][3] ?? [], true) ? ['finance', 'Close the month\'s books', 'Monthly bookkeeping close'] : null,
        in_array('Approving and recording leave', $lib['levels'][4] ?? [], true) ? ['hr', 'Approve a leave request', 'Approving and recording leave'] : null,
    ])->filter()->filter(fn (array $item): bool => $live($item[0]))->values();
    $next = in_array('Forecasting cash flow each month', $lib['levels'][3] ?? [], true) ? 'Forecasting cash flow each month' : ($lib['levels'][3][0] ?? null);
@endphp
@if ($first)
    <section class="hq hq--member" data-hq aria-labelledby="hero-title">
        {{-- Each photograph is used in one place only (R-57) and is offered as WebP first, with the JPEG as the fallback (R-75). --}}
        <div class="hq__stage" aria-hidden="true">
            <figure class="hq__photo is-on" data-hq-photo>
                <picture>
                    <source type="image/webp" srcset="{{ $img('rosebank-800.webp') }} 800w, {{ $img('rosebank-1600.webp') }} 1600w" sizes="(max-width: 900px) 100vw, 46vw">
                    <img src="{{ $img('rosebank-1600.jpg') }}" srcset="{{ $img('rosebank-800.jpg') }} 800w, {{ $img('rosebank-1600.jpg') }} 1600w" sizes="(max-width: 900px) 100vw, 46vw" alt="" width="1600" height="1067" decoding="async" class="hq__photo-img" fetchpriority="high">
                </picture>
            </figure>
        </div>
        <div class="hq__copy" data-hero-inner>
            <h1 id="hero-title" class="hq__q">Welcome back, {{ $first }}.</h1>
            <p class="hq__line">What do you want to solve today?</p>
            <div class="hq__actions">
                <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary lp-btn">Ask a question</a>
                <a href="{{ route('dashboard') }}" class="ix-btn lp-btn">Go to your Home</a>
            </div>
        </div>
    </section>
@else
    <section class="hq ho-hero" data-hq data-hp-track="{{ url('/home/track') }}" aria-labelledby="hero-title">
        <div class="ho-hero__inner">
            <div class="ho-hero__copy" data-hero-inner>
                <h1 id="hero-title" class="ho-hero__title">How's business going? <em class="ho-hero__turn">Really.</em></h1>
                <p class="ho-hero__lead">Whatever the honest answer is, you don't have to work it out alone. InfoDot gives your business <strong>somewhere to work, something to work towards, and the tools to make progress.</strong></p>
                <div class="ho-hero__actions">
                    @auth
                        <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary ho-btn">Ask a question</a>
                        <a href="{{ route('dashboard') }}" class="ix-btn ho-btn ho-btn--line">Go to your Home</a>
                    @else
                        <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn ix-btn--primary ho-btn" data-hp-event="hero_cta">Set up your business</a>
                        <a href="#library" class="ix-btn ho-btn ho-btn--line" data-hp-event="hero_explore">Browse the {{ ($lib['count'] ?? 0) > 0 ? $lib['count'].' ' : '' }}processes</a>
                    @endauth
                </div>
            </div>
            @if ($today->isNotEmpty() || $next)
                <div class="ho-office" aria-label="An example office">
                    <div class="ho-office__top"><span class="ho-plate">YOUR</span><strong>Your business</strong><span class="ho-office__ex">Example office</span></div>
                    <div class="ho-office__body">
                        @if ($today->isNotEmpty())
                            <div>
                                <p class="ho-office__h">Needs you today</p>
                                <ul class="ho-office__list" role="list">
                                    @foreach ($today as [$key, $what, $from])
                                        <li><img src="{{ $logo($key) }}" alt="" width="46" height="30" decoding="async"><span><strong>{{ $what }}</strong><span>{{ $from }}</span></span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        <div class="ho-office__side">
                            <p class="ho-office__h">Your journey</p>
                            <strong>{{ \App\Support\Processes\ProcessShape::JOURNEY_LEVELS[3]['name'] }}</strong>
                            <span class="ho-level" role="img" aria-label="Level 3 of 6"><i class="is-done"></i><i class="is-done"></i><i class="is-now"></i><i></i><i></i><i></i></span>
                            <span class="ho-small">Level 3 of 6</span>
                            @if ($next)
                                <p class="ho-office__next"><span class="ho-small">Next for you</span><strong>{{ $next }}</strong></p>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </section>
@endif
