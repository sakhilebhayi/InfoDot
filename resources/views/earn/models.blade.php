<x-app-layout title="Copy a business that works">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Copy a business that works</h1>
            <p class="ix-lede">Verified businesses on InfoDot share how they started, by their own choice, so you can start the same where you live. Their figures are their own, shown as they reported them.</p>
        </div>
    </div>
    @if ($models->isEmpty())
        <p>No business has shared its model yet. Businesses publish them when they choose to.</p>
        {{-- Until a business shares, the visitor is not left with nothing: the reviewed packs are businesses they can start today. They are
             guides InfoDot wrote and checked, and are never presented as a business's own story. --}}
        @if ($packs->isNotEmpty())
            <h2 class="ix-earn__now">Businesses you can start now</h2>
            <p class="ix-lede ix-earn__nowlede">While you wait for the first one, here {{ $packs->count() === 1 ? 'is a reviewed guide' : 'are '.$packs->count().' reviewed guides' }} to a small business. These are guides written and checked by InfoDot, not a business's own story. Each has what to charge, a script for your first customer and the legal basics.</p>
            <ol class="ix-plategrid" role="list" data-load-more="12" data-load-more-noun="packs">
                @foreach ($packs as $pack)
                    @include('earn.partials.pack-card', ['pack' => $pack])
                @endforeach
            </ol>
        @endif
    @else
        <ol class="ix-earn__packs" role="list" data-load-more="12" data-load-more-noun="businesses">
            @foreach ($models as $m)
                <li><a href="{{ route('earn.model', $m->id) }}"><strong>{{ $m->headline }}</strong><span>{{ $m->team->name }}, a verified business.</span>@if ($m->copies_count > 0)<span class="ix-hint">{{ $m->copies_count }} {{ $m->copies_count === 1 ? 'person has' : 'people have' }} started one like it.</span>@endif</a></li>
            @endforeach
        </ol>
    @endif
    @auth
        @php($mine = auth()->user()->allTeams()->filter(fn ($t) => app(\App\Services\Earn\BusinessModels::class)->whyNotShare(auth()->user(), $t) === null))
        @if ($mine->isNotEmpty())
            <p>Run a verified business? @foreach ($mine as $t)<a class="ix-btn ix-btn--sm" href="{{ route('earn.share', $t) }}">Share how {{ $t->name }} started</a> @endforeach</p>
        @endif
    @endauth
    <p class="ix-hint">Results vary with the place, the market and the person. A model is a starting point, not a promise of income.</p>
</x-app-layout>
