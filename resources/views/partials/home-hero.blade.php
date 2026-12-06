{{-- R-80: the hero asks a question before it says anything about InfoDot. It opens on one question, names the things that wear an owner down, each with what helps, then asks what it is
     all for. The sentence that says what InfoDot is and the two buttons never move. Without the script the first question stands alone;
     with reduced motion nothing changes by itself and the buttons still work. A signed-in person is greeted instead. --}}
@php
    $live = fn (string $key) => \App\Support\BusinessTools::shown($key);
    $logo = fn (string $key) => \Illuminate\Support\Facades\Vite::asset('resources/img/landing/platforms/'.$key.'.png');
    $img = fn (string $name) => \Illuminate\Support\Facades\Vite::asset('resources/img/pages/'.$name);
    $slides = $first ? [] : [
        ['q' => "How's business going?", 'turn' => 'Really.', 'line' => 'You started it to have something of your own: your name on the door and work you are proud of. Whatever the honest answer is today, that is still worth building towards.', 'photo' => 'rosebank', 'widths' => [800, 1600], 'pos' => '38% 50%'],
        // The frustrations (owner, 2026-12-06): each question names something that wears an owner down, and its line says what helps. The
        // panel beside it names that help. A question about a platform is asked only while the registry says the platform is live.
        ...($live('finance') ? [['q' => "You did the work. Why are you still begging to be paid?", 'turn' => null, 'line' => 'Send the invoice from Dot.Finance and see who still owes you, and how late they are.', 'answer' => ['name' => 'Dot.Finance', 'logo' => 'finance', 'does' => 'Quotes and invoices, with the outstanding ones in view.']]] : []),
        ['q' => "The phone's been quiet all week. Who knows you're open?", 'turn' => null, 'line' => 'Give people a page to find you on and book from, and see which searches brought them.', 'answer' => ['name' => 'Your business page', 'logo' => null, 'does' => 'Found in the directory. Booked from the page.']],
        // More frustrations, each answered by another live platform (owner, 2026-12-06). They are written as moments an owner has had.
        ...($live('engage') ? [['q' => "You shook on it. Now it was never the deal?", 'turn' => null, 'line' => 'Put it in writing in Dot.Engage and have both sides sign. The signed copy is there for anyone to check.', 'answer' => ['name' => 'Dot.Engage', 'logo' => 'engage', 'does' => 'Signed by both sides, with a copy anyone can check.']]] : []),
        ...($live('pulse') ? [['q' => "They promised Monday. It's Thursday. Who else can you call?", 'turn' => null, 'line' => 'Post what you need on Dot.Pulse. It introduces the businesses that fit and shows why they were matched.', 'answer' => ['name' => 'Dot.Pulse', 'logo' => 'pulse', 'does' => 'Introductions matched to what you need.']]] : []),
        ...($live('forms') ? [['q' => "A customer asks where the order is. Which chat was it in?", 'turn' => null, 'line' => 'Take orders through a Dot.Forms link. Each one stays on the list with a status until someone has dealt with it.', 'answer' => ['name' => 'Dot.Forms', 'logo' => 'forms', 'does' => 'Every request in one list, with its status.']]] : []),
        ...($live('hr') ? [['q' => "Doors open at 8. Two people aren't coming. Did you know?", 'turn' => null, 'line' => 'Staff ask for leave in Dot.HR and you approve it there, so you know before the morning. The schedule shows who is on which shift.', 'answer' => ['name' => 'Dot.HR', 'logo' => 'hr', 'does' => 'Leave requests and the shift schedule.']]] : []),
        ...($live('design') ? [['q' => "The market is Saturday. Where's the poster you paid for?", 'turn' => null, 'line' => 'Start from a template in Dot.Design and make it yourself tonight, in your own colours and with your logo.', 'answer' => ['name' => 'Dot.Design', 'logo' => 'design', 'does' => 'Templates and a brand kit, in your browser.']]] : []),
        ['q' => "It's midnight and you're still stuck. Who do you ask?", 'turn' => null, 'line' => 'Ask it here. People who have been stuck on the same thing answer, and the answer that solved it is marked.', 'answer' => ['name' => 'Questions and answers', 'logo' => null, 'does' => 'Asked in plain words. Answered by people who have done it.']],
        ...($live('tasks') ? [['q' => "Could you switch your phone off for a week?", 'turn' => null, 'line' => 'Put the work on a board in Dot.Tasks, with a name against each job, so it carries on when you are not there.', 'answer' => ['name' => 'Dot.Tasks', 'logo' => 'tasks', 'does' => 'Who has what, and when it is due.']]] : []),
        // Then what it is all for.
        ['q' => 'Who are you building this for?', 'turn' => null, 'line' => "Your children, or the parents who backed you. They're why the long days make sense.", 'photo' => 'bokaap-street', 'widths' => [800], 'pos' => '50% 50%'],
        ['q' => 'Remember the day you decided to start?', 'turn' => null, 'line' => 'You were sure of it then. You were right to try.', 'photo' => 'market-jars', 'widths' => [800], 'pos' => '50% 50%'],
        ['q' => 'Who gets the first call when it goes well?', 'turn' => null, 'line' => "Let's give you more reasons to make that call.", 'photo' => 'vineyard', 'widths' => [800], 'pos' => '50% 50%'],
        ['q' => 'What will your name be on in five years?', 'turn' => null, 'line' => 'A shopfront, a van, a payslip. Start on the next step towards it.', 'photo' => 'jhb-skyline', 'widths' => [960, 1920], 'pos' => '50% 50%'],
    ];
@endphp
<section @class(['hq', 'hq--member' => (bool) $first]) data-hq data-hp-track="{{ url('/home/track') }}" aria-labelledby="hero-title" @unless ($first) aria-roledescription="carousel" @endunless>
    {{-- Each photograph is used in one place only (R-57) and is offered as WebP first, with the JPEG as the fallback (R-75). --}}
    <div class="hq__stage" aria-hidden="true">
        @foreach ($slides ?: [['photo' => 'rosebank', 'widths' => [800, 1600], 'pos' => '38% 50%']] as $slide)
            @if (isset($slide['answer']))
                <figure @class(['hq__photo', 'hq__answer', 'is-on' => $loop->first]) data-hq-photo>
                    <div class="hq__answer-in">
                        <p class="hq__answer-label">What helps</p>
                        <p class="hq__answer-name">@if ($slide['answer']['logo'])<img src="{{ $logo($slide['answer']['logo']) }}" alt="" width="60" height="40" loading="lazy" decoding="async">@endif{{ $slide['answer']['name'] }}</p>
                        <p class="hq__answer-does">{{ $slide['answer']['does'] }}</p>
                    </div>
                </figure>
                @continue
            @endif
            @php
                $set = fn (string $ext) => collect($slide['widths'])->map(fn (int $w) => $img($slide['photo'].'-'.$w.'.'.$ext).' '.$w.'w')->join(', ');
                $largest = max($slide['widths']);
            @endphp
            <figure @class(['hq__photo', 'is-on' => $loop->first]) data-hq-photo>
                <picture>
                    <source type="image/webp" srcset="{{ $set('webp') }}" sizes="(max-width: 900px) 100vw, 46vw">
                    <img src="{{ $img($slide['photo'].'-'.$largest.'.jpg') }}" srcset="{{ $set('jpg') }}" sizes="(max-width: 900px) 100vw, 46vw" alt="" width="{{ $largest }}" height="{{ (int) round($largest * 2 / 3) }}" decoding="async" style="object-position: {{ $slide['pos'] }}" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                </picture>
            </figure>
        @endforeach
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
        @guest
            <p class="hq__free">Free. No card. Start with one question.</p>
        @endguest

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
