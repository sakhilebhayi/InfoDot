{{-- R-80: the hero asks a question before it says anything about InfoDot. It opens on one question, names the things that wear an owner down, each with what helps, then asks what it is
     all for. The sentence that says what InfoDot is and the two buttons never move. Without the script the first question stands alone;
     with reduced motion nothing changes by itself and the buttons still work. A signed-in person is greeted instead. --}}
@php
    $live = fn (string $key) => \App\Support\BusinessTools::shown($key);
    $logo = fn (string $key) => \Illuminate\Support\Facades\Vite::asset('resources/img/landing/platforms/'.$key.'.png');
    $earn = fn (string $key) => \App\Support\BusinessTools::featureAvailable($key);
    $img = fn (string $name) => \Illuminate\Support\Facades\Vite::asset('resources/img/pages/'.$name);
    $slides = $first ? [] : [
        ['q' => "How's business going?", 'turn' => 'Really.', 'line' => 'You started it to have something of your own: your name on the door and work you are proud of. Whatever the honest answer is today, that is still worth building towards.', 'photo' => 'rosebank', 'widths' => [800, 1600], 'pos' => '38% 50%'],
        // The frustrations (owner, 2026-12-06): each question names something that wears an owner down, and its line says what helps. The
        // panel beside it names that help. A question about a platform is asked only while the registry says the platform is live.
        ...($live('finance') ? [['q' => "Rent is due Friday. Why has the client who owes you gone quiet?", 'turn' => null, 'line' => 'You did the work weeks ago. Send the invoice from Dot.Finance and see who still owes you, and how late they are.', 'answer' => ['name' => 'Dot.Finance', 'logo' => 'finance', 'does' => 'Quotes and invoices, with the outstanding ones in view.']]] : []),
        ['q' => "Three days, no customers. How long can you keep the doors open?", 'turn' => null, 'line' => 'Good work does not help if nobody can find you. Give people a page to find you on and book from, and see which searches brought them.', 'answer' => ['name' => 'Your business page', 'logo' => null, 'does' => 'Found in the directory. Booked from the page.']],
        // More frustrations, each answered by another live platform (owner, 2026-12-06). They are written as moments an owner has had.
        ...($live('engage') ? [['q' => "You shook hands and did the job. Now they say they never agreed?", 'turn' => null, 'line' => 'Your word against theirs is a fight you can lose. Put it in writing in Dot.Engage and have both sides sign, with a copy anyone can check.', 'answer' => ['name' => 'Dot.Engage', 'logo' => 'engage', 'does' => 'Signed by both sides, with a copy anyone can check.']]] : []),
        ...($live('pulse') ? [['q' => "Your supplier let you down. Now your customer thinks it was you?", 'turn' => null, 'line' => 'You need someone else to call. Post what you need on Dot.Pulse, and it introduces the businesses that fit and shows why they were matched.', 'answer' => ['name' => 'Dot.Pulse', 'logo' => 'pulse', 'does' => 'Introductions matched to what you need.']]] : []),
        ...($live('forms') ? [['q' => "They paid the deposit two weeks ago. Where is their order?", 'turn' => null, 'line' => 'It is somewhere in a chat, under everything that came after it. Take orders through a Dot.Forms link, and each one stays on the list until someone has dealt with it.', 'answer' => ['name' => 'Dot.Forms', 'logo' => 'forms', 'does' => 'Every request in one list, with its status.']]] : []),
        ...($live('hr') ? [['q' => "Doors open at 8. It's 7:40 and you're the only one here?", 'turn' => null, 'line' => 'Nobody told you they were off. Staff ask for leave in Dot.HR and you approve it there, and the schedule shows who is on which shift.', 'answer' => ['name' => 'Dot.HR', 'logo' => 'hr', 'does' => 'Leave requests and the shift schedule.']]] : []),
        ...($live('design') ? [['q' => "You paid for a poster. The event is tomorrow. Where is it?", 'turn' => null, 'line' => 'You could have made it yourself by now. Start from a template in Dot.Design, in your own colours and with your logo.', 'answer' => ['name' => 'Dot.Design', 'logo' => 'design', 'does' => 'Templates and a brand kit, in your browser.']]] : []),
        ['q' => "2am, wide awake, doing the sums again. Who do you talk to?", 'turn' => null, 'line' => 'You are not the first owner to lie awake over this. Ask it here, and people who have been stuck on the same thing answer.', 'answer' => ['name' => 'Questions and answers', 'logo' => null, 'does' => 'Asked in plain words. Answered by people who have done it.']],
        ...($live('tasks') ? [['q' => "When did you last take a day off without the phone ringing?", 'turn' => null, 'line' => 'The business stops when you do, because the work lives in your head. Put it on a board in Dot.Tasks, with a name against each job.', 'answer' => ['name' => 'Dot.Tasks', 'logo' => 'tasks', 'does' => 'Who has what, and when it is due.']]] : []),
        // Earning (owner, 2026-12-06): for the visitor who has no business yet. Each is asked only while its Earn feature is open, and none
        // of them promises income.
        ...($earn('idea_finder') ? [['q' => 'The salary runs out before the month does. What could you start?', 'turn' => null, 'line' => 'You do not need an idea yet. Answer six questions about your skills, time and budget, and see the small businesses that fit you.', 'answer' => ['name' => 'The idea finder', 'logo' => null, 'does' => 'Small businesses matched to your skills, time and budget.']]] : []),
        // Charging for a seminar is a separate switch (config seminars.paid.enabled). Until it is on, the question is about teaching, not being paid.
        ...($earn('sell_what_you_know') ? [config('seminars.paid.enabled')
            ? ['q' => 'Everyone calls you for advice. When did anyone pay for it?', 'turn' => null, 'line' => 'What you know took you years to learn. Turn your answers here into seminars and lessons, one step at a time.', 'answer' => ['name' => 'Sell what you know', 'logo' => null, 'does' => 'Your answers, turned into seminars and lessons.']]
            : ['q' => 'Everyone calls you for advice. When will you teach it to a room?', 'turn' => null, 'line' => 'What you know took you years to learn. Start by hosting a free seminar here, and build a name people can check.', 'answer' => ['name' => 'Sell what you know', 'logo' => null, 'does' => 'From helpful answers to a seminar of your own.']]] : []),
        ...($earn('first_income_challenge') ? [['q' => "You've said 'one day' for years. When is day one?", 'turn' => null, 'line' => 'Another year of planning will not start it. The 30-day challenge gives you one small task a day, beginning with choosing an idea.', 'answer' => ['name' => 'The 30-day challenge', 'logo' => null, 'does' => 'One small task a day, for 30 days.']]] : []),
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
