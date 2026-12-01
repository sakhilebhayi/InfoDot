<x-app-layout title="Sell what you know">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Sell what you know</h1>
            <p class="ix-lede">If people find your answers useful, you can teach. Help first, host a free seminar, then charge once you have shown what you know.</p>
        </div>
    </div>

    @php($p = $progress)
    @php($steps = [
        ['Answer questions in your field', 'Write answers and solutions others can use. Work that someone else accepts or verifies is what counts.', $p !== null && ($p['accepted'] > 0 || $p['verified'] > 0), route('questions')],
        ['Reach the level to charge', $p ? 'You have '.$p['accepted'].' accepted '.($p['accepted'] === 1 ? 'answer' : 'answers').' and '.$p['verified'].' verified '.($p['verified'] === 1 ? 'solution' : 'solutions').'. You need '.$p['need_accepted'].' accepted answers or '.$p['need_verified'].' verified solution.' : 'Sign in to see your progress.', $p['reached'] ?? false, null],
        ['Host a free seminar', 'Anyone can host a free seminar on InfoDot. It builds your name and your ratings.', ($p['hosted'] ?? 0) > 0, route('seminars')],
        ['Charge for a seminar', $paidOpen ? 'Set a ticket price when you create a seminar. InfoDot handles the booking and the payment.' : 'Paid seminars are not open yet. We will tell you when they are.', false, $paidOpen ? route('seminars') : null],
        ['Teach on Dot.Tutor', 'Publish lessons and courses for learners, after Dot.Tutor reviews you.', false, $tutorUrl],
    ])
    <div class="ix-start">
        <div class="ix-start__head"><div><h2>Your path</h2><p>Nothing here costs money to start.</p></div></div>
        <ol class="ix-start__steps">
            @foreach ($steps as [$title, $body, $done, $url])
                <li @class(['is-done' => $done])>
                    <span class="ix-start__no" aria-hidden="true">{{ $loop->iteration }}</span>
                    <span class="ix-start__what"><strong>{{ $title }}@if ($done)<span class="ix-sr"> (done)</span>@endif</strong><span>{{ $body }}</span></span>
                    <span class="ix-earn__kitact">
                        @if ($done)<span class="ix-start__done" aria-hidden="true">DONE</span>@elseif ($url)<a class="ix-btn ix-btn--sm" href="{{ $url }}">Go</a>@endif
                    </span>
                </li>
            @endforeach
        </ol>
    </div>
    <p class="ix-hint">Teaching is not a promise of income: what you earn depends on who books and what you charge. Courses must never promise students income.</p>
</x-app-layout>
