{{-- R-80: the hero asks a question before it says anything about InfoDot. Five questions, one for each kind of visitor, each with the dream
     behind it. The sentence that says what InfoDot is and the two buttons never move. Without the script the first question stands alone;
     with reduced motion nothing changes by itself and the buttons still work. A signed-in person is greeted instead. --}}
@php
    $img = fn (string $name) => \Illuminate\Support\Facades\Vite::asset('resources/img/pages/'.$name);
    $slides = $first ? [] : [
        ['q' => "How's business going?", 'turn' => 'Really.', 'line' => 'You started it to have something of your own: your name on the door and work you are proud of. Whatever the honest answer is today, that is still worth building towards.', 'photo' => 'rosebank', 'pos' => '38% 50%'],
        ['q' => 'What would you build if you knew where to start?', 'turn' => null, 'line' => 'A shop, a studio, a service with your name on it. You don\'t need a registered company to begin. The first steps are written down, in order.', 'photo' => 'market-door', 'pos' => '50% 50%'],
        ['q' => 'What would your week look like with help?', 'turn' => null, 'line' => 'Less of it spent on invoices and admin. More of it on the work you started the business to do.', 'photo' => 'camps-bay-cafe', 'pos' => '50% 50%'],
        ['q' => 'Where could your business be a year from now?', 'turn' => null, 'line' => 'More customers, a second pair of hands, a month that ends ahead. Pick the next step and see what helps with it.', 'photo' => 'jhb-city', 'pos' => '50% 40%'],
        ['q' => 'Things are working. How far could they go?', 'turn' => null, 'line' => 'A business that runs well on spreadsheets and WhatsApp can run better on tools that share one sign-in.', 'photo' => 'bokaap-mural', 'pos' => '50% 50%'],
    ];
@endphp
<section @class(['hq', 'hq--member' => (bool) $first]) data-hq data-hp-track="{{ url('/home/track') }}" aria-labelledby="hero-title" @unless ($first) aria-roledescription="carousel" @endunless>
    <div class="hq__stage" aria-hidden="true">
        @forelse ($slides as $slide)
            <figure @class(['hq__photo', 'is-on' => $loop->first]) data-hq-photo>
                <img src="{{ $img($slide['photo'].'-1600.jpg') }}" srcset="{{ $img($slide['photo'].'-800.jpg') }} 800w, {{ $img($slide['photo'].'-1600.jpg') }} 1600w" sizes="(max-width: 900px) 100vw, 46vw" alt="" width="1600" height="1067" decoding="async" style="object-position: {{ $slide['pos'] }}" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
            </figure>
        @empty
            <figure class="hq__photo is-on">
                <img src="{{ $img('rosebank-1600.jpg') }}" srcset="{{ $img('rosebank-800.jpg') }} 800w, {{ $img('rosebank-1600.jpg') }} 1600w" sizes="(max-width: 900px) 100vw, 46vw" alt="" width="1600" height="1067" decoding="async" fetchpriority="high" style="object-position: 38% 50%">
            </figure>
        @endforelse
    </div>

    <div class="hq__copy" data-hero-inner>
        @if ($first)
            <h1 id="hero-title" class="hq__q">Welcome back, {{ $first }}.</h1>
            <p class="hq__line">What do you want to solve today?</p>
        @else
            <div class="hq__slides" data-hq-slides>
                @foreach ($slides as $slide)
                    <div @class(['hq__slide', 'is-on' => $loop->first]) data-hq-slide role="group" aria-roledescription="slide" aria-label="Question {{ $loop->iteration }} of {{ $loop->count }}">
                        @if ($loop->first)
                            <h1 id="hero-title" class="hq__q">{{ $slide['q'] }} <span class="hq__turn">{{ $slide['turn'] }}</span></h1>
                        @else
                            <h2 class="hq__q">{{ $slide['q'] }}</h2>
                        @endif
                        <p class="hq__line">{{ $slide['line'] }}</p>
                    </div>
                @endforeach
            </div>
            <p class="hq__what">InfoDot connects you to the knowledge, tools and business opportunities that help you start, manage and grow your business.</p>
        @endif

        <div class="hq__actions">
            @auth
                <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary lp-btn">Ask a question</a>
                <a href="{{ route('dashboard') }}" class="ix-btn lp-btn">Go to your Home</a>
            @else
                <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn ix-btn--primary lp-btn" data-hp-event="hero_cta">Let's move your business forward</a>
                <a href="#support" class="ix-btn lp-btn" data-hp-event="hero_explore">Explore what InfoDot can do</a>
            @endauth
        </div>

        @if ($slides !== [])
            <div class="hq__ctl" role="group" aria-label="Hero questions" data-hq-ctl hidden>
                <button type="button" class="hq__pause" data-hq-pause aria-pressed="false" aria-label="Pause the changing questions"><svg class="hq__ico hq__ico--pause" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><rect x="6" y="5" width="4" height="14" rx="1" fill="currentColor"/><rect x="14" y="5" width="4" height="14" rx="1" fill="currentColor"/></svg><svg class="hq__ico hq__ico--play" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M8 5l11 7-11 7z" fill="currentColor"/></svg></button>
                @foreach ($slides as $slide)
                    <button type="button" class="hq__dot" data-hq-dot="{{ $loop->index }}" aria-label="Question {{ $loop->iteration }} of {{ $loop->count }}: {{ $slide['q'] }}" @if ($loop->first) aria-current="true" @endif></button>
                @endforeach
            </div>
        @endif
    </div>
</section>
