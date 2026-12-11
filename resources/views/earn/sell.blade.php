@php
    $p = $progress;
    $team = $p['business'] ?? null;
    // title, text, done, address, button
    $steps = [
        ['Add your business', "It can be just you, and it doesn't need to be registered. Your skill is what you sell.", $team !== null, route('teams.create'), 'Add your business'],
        ['Say what you offer', 'List each service on your Business Network page: what you do, a short description and how you price it.', ($p['services'] ?? 0) > 0, $team ? route('business.edit', $team) : null, 'Add your services'],
        ['Let customers book you', 'Set the appointments you offer and your hours. Customers pick a time on your page and you accept or decline.', ($p['bookable'] ?? 0) > 0, $team ? route('business.booking.settings', $team) : null, 'Set up bookings'],
        ['Open your page to everyone', 'Make your page public so it is listed in the Business Network and opens without signing in.', $p['listed'] ?? false, $team ? route('business.edit', $team) : null, 'Choose who sees your page'],
        ['Build your name', 'Answer questions in your field. Answers that someone accepts show the work you know how to do.', ($p['accepted'] ?? 0) > 0, route('questions'), 'Find a question to answer'],
    ];
    // the step to do now: the first one that is not done (signed in only); a step needs a business before it has an address
    $next = null;
    if ($p !== null) {
        foreach ($steps as $i => $s) {
            if (! $s[2]) {
                $next = $i + 1;
                break;
            }
        }
    }
@endphp
<x-app-layout title="Sell what you do as a service">
    <header class="ix-yard ix-yard--pack ix-yard--sell">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All the ways to earn</a></p>
            <h1 class="ix-yard__h">Sell what you do as a service</h1>
            <p class="ix-lede">You fix, clean, design, teach, cook or advise. Put it on InfoDot as a service, so customers can find you in the Business Network and book a time with you.</p>
        </div>
        <div class="ix-yard__go">
            @if ($next)
                <a class="ix-btn ix-btn--primary" href="#step-{{ $next }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span>{{ $next === 1 ? 'Start at step 1' : 'Carry on at step '.$next }}</a>
            @elseif ($p === null)
                <a class="ix-btn ix-btn--primary" href="{{ route('register', ['from' => 'start']) }}"><span class="material-symbols-rounded" aria-hidden="true">person_add</span>Create your account</a>
                <a class="ix-btn" href="{{ route('login') }}"><span class="material-symbols-rounded" aria-hidden="true">person</span>Sign in to see your progress</a>
            @endif
        </div>
    </header>

    <dl class="ix-packfacts">
        @if ($p)
            <div @class(['is-free' => $team !== null])><dt>Business</dt><dd>{{ $team?->name ?? 'Not added yet' }}</dd></div>
            <div @class(['is-free' => $p['services'] > 0])><dt>Services listed</dt><dd><b>{{ $p['services'] }}</b></dd></div>
            <div @class(['is-free' => $p['bookable'] > 0])><dt>Bookable appointments</dt><dd><b>{{ $p['bookable'] }}</b></dd></div>
            <div @class(['is-free' => $p['listed']])><dt>Page</dt><dd>{{ $p['listed'] ? 'Public' : 'Not public yet' }}</dd></div>
        @else
            <div><dt>Path</dt><dd><b>{{ count($steps) }}</b> steps</dd></div>
            <div class="is-free"><dt>Cost to start</dt><dd>Nothing for now</dd></div>
            <div><dt>Customers find you in</dt><dd>The Business Network</dd></div>
        @endif
    </dl>

    <section class="ix-chap" id="path" aria-labelledby="path-h">
        <h2 class="ix-chap__h" id="path-h"><span class="material-symbols-rounded" aria-hidden="true">format_list_numbered</span>Your path</h2>
        <p class="ix-chap__intro">Everything is free for now, and paid plans are on the way.</p>
        <ol class="ix-legs ix-legs--days">
            @foreach ($steps as [$title, $body, $done, $url, $go])
                <li @class(['ix-leg', 'is-done' => $done, 'is-today' => $next === $loop->iteration]) id="step-{{ $loop->iteration }}">
                    <span class="ix-leg__no" aria-hidden="true"><span class="ix-leg__n">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span class="material-symbols-rounded">check</span></span>
                    <div class="ix-leg__body">
                        @if ($next === $loop->iteration)<p class="ix-leg__when">Your next step</p>@endif
                        <h3 class="ix-leg__t"><span class="ix-sr">Step {{ $loop->iteration }}: </span>{{ $title }}@if ($done)<span class="ix-sr"> (done)</span>@endif</h3>
                        <p class="ix-leg__lead">{{ $body }}</p>
                        @if ($p && $url && ! $done)
                            <p class="ix-leg__act"><a @class(['ix-btn', 'ix-btn--primary' => $next === $loop->iteration]) href="{{ $url }}">{{ $go }}<span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span></a></p>
                        @elseif ($p && ! $url && ! $done)
                            <p class="ix-leg__line">Add your business first.</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    @if ($team && $p['listed'])
        <section class="ix-packnext" aria-labelledby="share-h">
            <h2 class="ix-packnext__h" id="share-h">Send customers to your page</h2>
            <div class="ix-packnext__go"><a class="ix-btn" href="{{ route('business.show', $team) }}"><span class="material-symbols-rounded" aria-hidden="true">storefront</span>Open your page</a></div>
        </section>
    @endif

    <section class="ix-packnext" aria-labelledby="other-h">
        <h2 class="ix-packnext__h" id="other-h">Not the one for you?</h2>
        <div class="ix-packnext__go"><a class="ix-btn" href="{{ route('earn') }}"><span class="material-symbols-rounded" aria-hidden="true">grid_view</span>See all the ways to earn</a></div>
    </section>
    <p class="ix-hint">Nothing here promises income. What you earn depends on who books you and what you charge, and you agree the price and how you are paid with each customer.</p>
</x-app-layout>
