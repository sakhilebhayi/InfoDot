@php
    $count = $models->count();
    $packCount = $packs->count();
    $user = auth()->user();
    // the businesses this person may share for: a verified business they own
    $mine = $user ? $user->allTeams()->filter(fn ($t) => app(\App\Services\Earn\BusinessModels::class)->whyNotShare($user, $t) === null) : collect();
@endphp
<x-app-layout title="Copy a business that works">
    <header class="ix-yard ix-yard--pack ix-yard--models">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All the ways to earn</a></p>
            @if ($count)
                <h1 class="ix-yard__h">{{ $count === 1 ? '1 verified business shows how it started' : $count.' verified businesses show how they started' }}</h1>
                <p class="ix-lede">Each one chose to share this so you can start the same where you live. The figures are their own, shown as they reported them.</p>
            @else
                <h1 class="ix-yard__h">Copy a business that works</h1>
                <p class="ix-lede">Verified businesses on InfoDot share how they started, by their own choice, so you can start the same where you live. Their figures are their own, shown as they reported them.</p>
            @endif
        </div>
        @if ($packCount || $mine->isNotEmpty())
            <div class="ix-yard__go">
                @if ($packCount)<a class="ix-btn ix-btn--primary" href="#now"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span>See what you can start now</a>@endif
                @if ($mine->isNotEmpty())<a class="ix-btn" href="#share"><span class="material-symbols-rounded" aria-hidden="true">edit_note</span>Share how you started</a>@endif
            </div>
        @endif
    </header>

    <section class="ix-storyparts" aria-labelledby="parts-h">
        <h2 class="ix-storyparts__h" id="parts-h">What a business shares</h2>
        <ol>
            <li><span aria-hidden="true">01</span>What they sell</li>
            <li><span aria-hidden="true">02</span>What it cost to start</li>
            <li><span aria-hidden="true">03</span>Where they buy</li>
            <li><span aria-hidden="true">04</span>Their first month</li>
            <li><span aria-hidden="true">05</span>What they would do differently</li>
        </ol>
    </section>

    @if ($count === 0)
        <div class="ix-yardempty ix-yardempty--models">
            <p><b>No business has shared its model yet.</b> Businesses publish them when they choose to, and a reviewer reads each one first.</p>
        </div>
        {{-- Until a business shares, the visitor is not left with nothing: the packs are businesses they can start today. They are guides
             InfoDot wrote, and are never presented as a business's own story. --}}
        @if ($packCount)
            <section class="ix-chap" id="now" aria-labelledby="now-h">
                <h2 class="ix-chap__h" id="now-h"><span class="material-symbols-rounded" aria-hidden="true">storefront</span>Businesses you can start now</h2>
                <p class="ix-chap__intro">While you wait for the first one, here {{ $packCount === 1 ? 'is a step-by-step guide' : 'are '.$packCount.' step-by-step guides' }} to a small business. InfoDot wrote these guides. They are not a business's own story. Each has what to charge, a script for your first customer and the legal basics.</p>
                <ol class="ix-plategrid" role="list" data-load-more="12" data-load-more-noun="packs">
                    @foreach ($packs as $pack)
                        @include('earn.partials.pack-card', ['pack' => $pack])
                    @endforeach
                </ol>
            </section>
        @endif
    @else
        <ol class="ix-plategrid" role="list" data-load-more="12" data-load-more-noun="businesses">
            @foreach ($models as $m)
                <li>
                    <a class="ix-platecard ix-platecard--model" href="{{ route('earn.model', $m->id) }}">
                        <span class="ix-platecard__top">
                            <span>Verified business</span>
                            @if ($m->copies_count > 0)<span class="ix-platecard__steps"><b>{{ $m->copies_count }}</b> started one like it</span>@endif
                        </span>
                        <span class="ix-platecard__body"><strong>{{ $m->headline }}</strong><span>{{ $m->what_they_sell }}</span></span>
                        <span class="ix-platecard__facts"><span><em>Shared by</em>{{ $m->team->name }}</span></span>
                        <span class="ix-platecard__open" aria-hidden="true">Read how they started<span class="material-symbols-rounded">arrow_forward</span></span>
                    </a>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($mine->isNotEmpty())
        <section class="ix-packnext" id="share" aria-labelledby="share-h">
            <div>
                <h2 class="ix-packnext__h" id="share-h">Run a verified business?</h2>
                <p class="ix-packnext__p">Share how you started so someone in another town can start the same. A reviewer reads it first, and you can withdraw it at any time.</p>
            </div>
            <div class="ix-packnext__go ix-packnext__go--stack">
                @foreach ($mine as $t)<a class="ix-btn" href="{{ route('earn.share', $t) }}"><span class="material-symbols-rounded" aria-hidden="true">edit_note</span>Share how {{ $t->name }} started</a>@endforeach
            </div>
        </section>
    @endif
    <p class="ix-hint">Results vary with the place, the market and the person. Nothing here promises income.</p>
</x-app-layout>
