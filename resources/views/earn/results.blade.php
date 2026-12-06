<x-app-layout title="Ideas for you">
    <header class="ix-yard ix-yard--pack">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn.finder') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>Change my answers</a></p>
            <h1 class="ix-yard__h">{{ $matches->isEmpty() ? 'No close match yet' : 'Ideas that fit you' }}</h1>
            <p class="ix-lede">{{ $matches->isEmpty() ? 'None of the business packs fits all your answers. Try choosing more skills, or look at paid gigs.' : 'Small businesses you could start this week, best fit first. Each says why it fits, what it costs to start and your first three steps.' }}</p>
        </div>
        @if ($matches->isNotEmpty() && $packsOpen)
            <div class="ix-yard__go">
                <a class="ix-btn ix-btn--primary" href="{{ route('earn.pack', $matches->first()['pack']) }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span>Open the best fit</a>
            </div>
        @endif
    </header>

    <ol class="ix-matches" role="list">
        @foreach ($matches as $m)
            @php
                $pack = $m['pack'];
                $steps = count($pack->lines('steps'));
            @endphp
            <li class="ix-match">
                <div class="ix-match__top">
                    <span>{{ $loop->first ? 'Best fit' : 'Fit '.$loop->iteration }}</span>
                    <span class="ix-match__steps"><b>{{ $steps }}</b> steps</span>
                </div>
                <div class="ix-match__head">
                    <h2 class="ix-match__title">{{ $pack->title }}</h2>
                    <p>{{ $pack->offer }}</p>
                </div>
                <div class="ix-match__cols">
                    <div>
                        <h3>Why it fits</h3>
                        <ul class="ix-match__why" role="list">@foreach ($m['why'] as $line)<li><span class="material-symbols-rounded" aria-hidden="true">check</span><span>{{ $line }}</span></li>@endforeach</ul>
                    </div>
                    <div>
                        <h3>Your first three steps</h3>
                        <ol class="ix-match__first">@foreach ($pack->firstSteps() as $step)<li>{{ $step }}</li>@endforeach</ol>
                    </div>
                </div>
                <div class="ix-match__foot">
                    <p><b>To start:</b> {{ $pack->costToStart() }}. Starts with {{ strtolower(\App\Models\BusinessPack::STARTS_WITH[$pack->starts_with] ?? $pack->starts_with) }}.</p>
                    @if ($packsOpen)<a class="ix-btn" href="{{ route('earn.pack', $pack) }}">Open the route<span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span></a>@endif
                </div>
            </li>
        @endforeach
    </ol>

    <section class="ix-packnext" aria-labelledby="keep-h">
        <div>
            <h2 class="ix-packnext__h" id="keep-h">{{ $matches->isEmpty() ? 'Try different answers' : 'Want to keep these?' }}</h2>
            @guest<p class="ix-hint"><a href="{{ route('login') }}">Sign in</a> or <a href="{{ route('register') }}">join free</a>, then come back and save them. Until then we keep nothing.</p>@endguest
        </div>
        <div class="ix-packnext__go">
            @auth
                @if ($matches->isNotEmpty())
                    <form method="post" action="{{ route('earn.save') }}">@csrf<button class="ix-btn ix-btn--primary" type="submit">Save these ideas</button></form>
                @endif
            @endauth
            <a class="ix-btn" href="{{ route('earn.finder') }}">Change my answers</a>
        </div>
    </section>
    <p class="ix-hint">These are ideas, not promises: what you earn depends on your work, your market and your customers.</p>
</x-app-layout>
