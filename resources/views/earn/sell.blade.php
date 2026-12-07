@php
    $p = $progress;
    $needAccepted = $p['need_accepted'] ?? (int) config('earn.sell.min_accepted_answers');
    $needVerified = $p['need_verified'] ?? (int) config('earn.sell.min_verified_solutions');
    $level = $needAccepted.' accepted '.($needAccepted === 1 ? 'answer' : 'answers').' or '.$needVerified.' verified '.($needVerified === 1 ? 'solution' : 'solutions');
    // title, text, done, address, button, open
    $steps = [
        ['Answer questions in your field', 'Write answers and solutions others can use. Work that someone else accepts or verifies is what counts.', $p !== null && ($p['accepted'] > 0 || $p['verified'] > 0), route('questions'), 'Find a question to answer', true],
        ['Reach the level to charge', 'You need '.$level.'.', $p['reached'] ?? false, null, null, true],
        ['Host a free seminar', 'Anyone can host a free seminar on InfoDot. It builds your name and your ratings.', ($p['hosted'] ?? 0) > 0, route('seminars'), 'Go to seminars', true],
        ['Charge for a seminar', $paidOpen ? 'Set a ticket price when you create a seminar. InfoDot handles the booking and the payment.' : 'Paid seminars are not open yet. We will tell you when they are.', false, $paidOpen ? route('seminars') : null, 'Go to seminars', $paidOpen],
        ['Teach on Dot.Tutor', 'Publish lessons and courses for learners, after Dot.Tutor reviews you.', false, $tutorUrl, 'Open Dot.Tutor', true],
    ];
    // the step to do now: the first open one that is not done (signed in only)
    $next = null;
    if ($p !== null) {
        foreach ($steps as $i => $s) {
            if (! $s[2] && $s[5]) {
                $next = $i + 1;
                break;
            }
        }
    }
@endphp
<x-app-layout title="Sell what you know">
    <header class="ix-yard ix-yard--pack ix-yard--sell">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All the ways to earn</a></p>
            <h1 class="ix-yard__h">{{ count($steps) }} steps from your first answer to teaching what you know</h1>
            <p class="ix-lede">If people find your answers useful, you can teach. Help first, host a free seminar, then charge once you have shown what you know.</p>
        </div>
        <div class="ix-yard__go">
            @if ($next)
                <a class="ix-btn ix-btn--primary" href="#step-{{ $next }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span>{{ $next === 1 ? 'Start at step 1' : 'Carry on at step '.$next }}</a>
            @elseif ($p === null)
                <a class="ix-btn ix-btn--primary" href="{{ route('login') }}"><span class="material-symbols-rounded" aria-hidden="true">person</span>Sign in to see your progress</a>
                <a class="ix-btn" href="#path"><span class="material-symbols-rounded" aria-hidden="true">checklist</span>See the {{ count($steps) }} steps</a>
            @endif
        </div>
    </header>

    <dl class="ix-packfacts">
        @if ($p)
            <div @class(['is-free' => $p['accepted'] >= $needAccepted])><dt>Accepted answers</dt><dd><b>{{ $p['accepted'] }}</b> of {{ $needAccepted }}</dd></div>
            <div @class(['is-free' => $p['verified'] >= $needVerified])><dt>Verified solutions</dt><dd><b>{{ $p['verified'] }}</b> of {{ $needVerified }}</dd></div>
            <div><dt>Free seminars hosted</dt><dd><b>{{ $p['hosted'] }}</b></dd></div>
            <div @class(['is-free' => $p['reached']])><dt>Level to charge</dt><dd>{{ $p['reached'] ? 'Reached' : 'Not yet' }}</dd></div>
        @else
            <div><dt>Path</dt><dd><b>{{ count($steps) }}</b> steps</dd></div>
            <div class="is-free"><dt>Cost to start</dt><dd>Nothing</dd></div>
            <div><dt>Level to charge</dt><dd>{{ ucfirst($level) }}</dd></div>
            <div><dt>Paid seminars</dt><dd>{{ $paidOpen ? 'Open' : 'Not open yet' }}</dd></div>
        @endif
    </dl>

    <section class="ix-chap" id="path" aria-labelledby="path-h">
        <h2 class="ix-chap__h" id="path-h"><span class="material-symbols-rounded" aria-hidden="true">format_list_numbered</span>Your path</h2>
        <p class="ix-chap__intro">Nothing here costs money to start.</p>
        <ol class="ix-legs ix-legs--days">
            @foreach ($steps as [$title, $body, $done, $url, $go, $open])
                <li @class(['ix-leg', 'is-done' => $done, 'is-today' => $next === $loop->iteration, 'is-shut' => ! $open]) id="step-{{ $loop->iteration }}">
                    <span class="ix-leg__no" aria-hidden="true"><span class="ix-leg__n">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span class="material-symbols-rounded">check</span></span>
                    <div class="ix-leg__body">
                        @if ($next === $loop->iteration)<p class="ix-leg__when">Your next step</p>@elseif (! $open)<p class="ix-leg__when">Not open yet</p>@endif
                        <h3 class="ix-leg__t"><span class="ix-sr">Step {{ $loop->iteration }}: </span>{{ $title }}@if ($done)<span class="ix-sr"> (done)</span>@endif</h3>
                        <p @class(['ix-leg__lead' => $open, 'ix-leg__line' => ! $open])>{{ $body }}</p>
                        @if ($loop->iteration === 2)
                            @if ($p)
                                <div class="ix-levels">
                                    <label class="ix-level" for="level-accepted"><span>Accepted answers: <b>{{ $p['accepted'] }}</b> of {{ $needAccepted }}</span><progress id="level-accepted" max="{{ max(1, $needAccepted) }}" value="{{ min($p['accepted'], max(1, $needAccepted)) }}"></progress></label>
                                    <label class="ix-level" for="level-verified"><span>Verified solutions: <b>{{ $p['verified'] }}</b> of {{ $needVerified }}</span><progress id="level-verified" max="{{ max(1, $needVerified) }}" value="{{ min($p['verified'], max(1, $needVerified)) }}"></progress></label>
                                </div>
                                <p class="ix-leg__line">Either one is enough.</p>
                            @else
                                <p class="ix-leg__line">Sign in to see your progress.</p>
                            @endif
                        @endif
                        @if ($url && ! $done)
                            <p class="ix-leg__act"><a @class(['ix-btn', 'ix-btn--primary' => $next === $loop->iteration]) href="{{ $url }}">{{ $go }}<span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span></a></p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="ix-packnext" aria-labelledby="other-h">
        <h2 class="ix-packnext__h" id="other-h">Not the one for you?</h2>
        <div class="ix-packnext__go"><a class="ix-btn" href="{{ route('earn') }}"><span class="material-symbols-rounded" aria-hidden="true">grid_view</span>See all the ways to earn</a></div>
    </section>
    <p class="ix-hint">Nothing here promises income. What you earn from teaching depends on who books and what you charge. Courses must never promise students income.</p>
</x-app-layout>
