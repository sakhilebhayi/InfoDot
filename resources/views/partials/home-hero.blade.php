{{-- The hero (owner, 2026-12-11): what InfoDot is, said first, with the two buttons and what joining costs today. Beside it, six questions an
     owner brings, one at a time, each over a photograph. Without the script the first question stands alone; with reduced motion nothing changes by itself. A
     signed-in person is greeted instead, beside a photograph. --}}
@php
    $live = fn (string $key) => \App\Support\BusinessTools::shown($key);
    $logo = fn (string $key) => \Illuminate\Support\Facades\Vite::asset('resources/img/landing/platforms/'.$key.'.png');
    $earn = fn (string $key) => \App\Support\BusinessTools::featureAvailable($key);
    $img = fn (string $name) => \Illuminate\Support\Facades\Vite::asset('resources/img/pages/'.$name);
    // Six questions (owner, 2026-12-11). One that names a platform or an Earn part is asked only while it is live.
    $slides = $first ? [] : [
        ['q' => "How's business going?", 'turn' => 'Really.', 'line' => 'You started it to have something of your own: your name on the door and work you are proud of. Whatever the honest answer is today, that is still worth building towards.', 'photo' => 'rosebank', 'widths' => [800, 1600]],
        ...($live('finance') ? [['q' => 'Rent is due Friday. Why has the client who owes you gone quiet?', 'turn' => null, 'line' => 'You did the work weeks ago. Send the invoice from Dot.Finance and see who still owes you, and how late they are.', 'photo' => 'bokaap-street', 'widths' => [800]]] : []),
        ['q' => 'Three days, no customers. How long can you keep the doors open?', 'turn' => null, 'line' => 'Good work does not help if nobody can find you. Give people a page to find you on and book from, and see which searches brought them.', 'photo' => 'kalkbay-sign', 'widths' => [800]],
        ...($live('engage') ? [['q' => 'You shook hands and did the job. Now they say they never agreed?', 'turn' => null, 'line' => 'Your word against theirs is a fight you can lose. Put it in writing in Dot.Engage and have both sides sign, with a copy anyone can check.', 'photo' => 'market-jars', 'widths' => [800]]] : []),
        ['q' => '2am, wide awake, doing the sums again. Who do you talk to?', 'turn' => null, 'line' => 'You are not the first owner to lie awake over this. Ask it here, and people who have been stuck on the same thing answer.', 'photo' => 'jhb-skyline', 'widths' => [960, 1920]],
        ...($earn('idea_finder') ? [['q' => 'The salary runs out before the month does. What could you start?', 'turn' => null, 'line' => 'You do not need an idea yet. Answer six questions about your skills, time and budget, and see the small businesses that fit you.', 'photo' => 'vineyard', 'widths' => [800]]] : []),
    ];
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
    <section class="hq hq--asks" data-hq data-hp-track="{{ url('/home/track') }}" aria-labelledby="hero-title">
        <div class="hq__copy" data-hero-inner>
            <h1 id="hero-title" class="hq__title">InfoDot helps businesses start, run and grow.</h1>
            {{-- Owner, 2026-12-12: the four things InfoDot gives a business, on the first screen. Each opens its point in "How InfoDot works". --}}
            <ul class="hq__four" role="list" aria-label="What InfoDot gives your business">
                <li class="hq__four-item hq__four-item--ask"><a href="#how-ask"><strong>Ask</strong><span>Answers from owners who have dealt with it</span></a></li>
                <li class="hq__four-item hq__four-item--do"><a href="#how-do"><strong>Follow a process</strong><span>{{ ($templateCount ?? 0) > 0 ? $templateCount.' ready-to-use' : 'Ready-to-use' }} business process templates</span></a></li>
                <li class="hq__four-item hq__four-item--work"><a href="#how-work"><strong>Do the work</strong><span>Each step done in the right Dot platform</span></a></li>
                <li class="hq__four-item hq__four-item--found"><a href="#how-found"><strong>Get found</strong><span>A profile customers can find and book</span></a></li>
            </ul>
            <div class="hq__actions">
                @auth
                    <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary lp-btn">Ask a question</a>
                    <a href="{{ route('dashboard') }}" class="ix-btn lp-btn">Go to your Home</a>
                @else
                    <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn ix-btn--primary lp-btn" data-hp-event="hero_cta">Set up your business</a>
                    <a href="#how" class="ix-btn lp-btn" data-hp-event="hero_explore">See how it works</a>
                @endauth
            </div>
            @guest
                <p class="hq__free">Free for now. Paid plans are on the way, so set your business up while it costs nothing.</p>
            @endguest
        </div>

        {{-- The questions owners bring, one at a time. The first is shown on its own until the script runs. --}}
        <div class="hq__stage hq__stage--asks" aria-roledescription="carousel" aria-labelledby="hq-asks-label">
            {{-- Owner, 2026-12-11: a photograph behind each question, changing with it. Each is used on this page only (R-57), WebP first (R-75). --}}
            <div class="hq__backdrop" aria-hidden="true">
                @foreach ($slides as $slide)
                    @php
                        $set = fn (string $ext) => collect($slide['widths'])->map(fn (int $w) => $img($slide['photo'].'-'.$w.'.'.$ext).' '.$w.'w')->join(', ');
                        $largest = max($slide['widths']);
                    @endphp
                    <figure @class(['hq__photo', 'is-on' => $loop->first]) data-hq-photo>
                        <picture>
                            <source type="image/webp" srcset="{{ $set('webp') }}" sizes="(max-width: 900px) 100vw, 50vw">
                            <img src="{{ $img($slide['photo'].'-'.$largest.'.jpg') }}" srcset="{{ $set('jpg') }}" sizes="(max-width: 900px) 100vw, 50vw" alt="" width="{{ $largest }}" height="{{ (int) round($largest * 2 / 3) }}" decoding="async" class="hq__photo-img hq__photo-img--{{ $slide['photo'] }}" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                        </picture>
                    </figure>
                @endforeach
            </div>
            <p class="hq__asks-label" id="hq-asks-label">The questions the books don't answer</p>
            <div class="hq__slides" data-hq-slides>
                @foreach ($slides as $slide)
                    <div @class(['hq__slide', 'is-on' => $loop->first]) data-hq-slide role="group" aria-roledescription="slide" aria-label="Question {{ $loop->iteration }} of {{ $loop->count }}">
                        <h2 class="hq__q">{{ $slide['q'] }}@if ($slide['turn']) <span class="hq__turn">{{ $slide['turn'] }}</span>@endif</h2>
                        <p class="hq__line">{{ $slide['line'] }}</p>
                    </div>
                @endforeach
            </div>
            <div class="hq__ctl" role="group" aria-label="Hero questions" data-hq-ctl hidden>
                <button type="button" class="hq__pause" data-hq-pause aria-pressed="false" aria-label="Pause the changing questions"><svg class="hq__ico hq__ico--pause" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><rect x="6" y="5" width="4" height="14" rx="1" fill="currentColor"/><rect x="14" y="5" width="4" height="14" rx="1" fill="currentColor"/></svg><svg class="hq__ico hq__ico--play" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M8 5l11 7-11 7z" fill="currentColor"/></svg></button>
                @foreach ($slides as $slide)
                    <button type="button" class="hq__dot" data-hq-dot="{{ $loop->index }}" aria-label="Question {{ $loop->iteration }} of {{ $loop->count }}: {{ $slide['q'] }}" @if ($loop->first) aria-current="true" @endif></button>
                @endforeach
            </div>
        </div>
    </section>
@endif
