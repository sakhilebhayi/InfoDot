<x-app-layout title="Ideas for you">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $matches->isEmpty() ? 'No close match yet' : 'Ideas that fit you' }}</h1>
            <p class="ix-lede">{{ $matches->isEmpty() ? 'None of the reviewed business packs fits all your answers. Try choosing more skills, or look at paid gigs.' : 'Small businesses you could start this week, best fit first. Each says why it fits, what it costs to start and your first three steps.' }}</p>
        </div>
    </div>

    <ol class="ix-earn__matches" role="list">
        @foreach ($matches as $m)
            @php($pack = $m['pack'])
            <li class="ix-earn__match">
                <span class="ix-start__no" aria-hidden="true">{{ $loop->iteration }}</span>
                <div class="ix-earn__matchbody">
                    <h2 class="ix-earn__matchtitle">{{ $pack->title }}</h2>
                    <p>{{ $pack->offer }}</p>
                    <h3>Why it fits</h3>
                    <ul>@foreach ($m['why'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                    <p><b>To start:</b> {{ $pack->costToStart() }}. Starts with {{ strtolower(\App\Models\BusinessPack::STARTS_WITH[$pack->starts_with] ?? $pack->starts_with) }}.</p>
                    <h3>Your first three steps</h3>
                    <ol>@foreach ($pack->firstSteps() as $step)<li>{{ $step }}</li>@endforeach</ol>
                    @if ($packsOpen)<p><a class="ix-btn ix-btn--sm" href="{{ route('earn.pack', $pack) }}">Read the whole pack</a></p>@endif
                </div>
            </li>
        @endforeach
    </ol>

    <div class="ix-actions">
        @auth
            @if ($matches->isNotEmpty())
                <form method="post" action="{{ route('earn.save') }}">@csrf<button class="ix-btn ix-btn--primary" type="submit">Save these ideas</button></form>
            @endif
        @else
            <p class="ix-hint">Want to keep these? <a href="{{ route('login') }}">Sign in</a> or <a href="{{ route('register') }}">join free</a>, then come back and save them. Until then we keep nothing.</p>
        @endauth
        <a class="ix-btn ix-btn--ghost" href="{{ route('earn.finder') }}">Change my answers</a>
    </div>
    <p class="ix-hint">These are ideas, not promises: what you earn depends on your work, your market and your customers.</p>
</x-app-layout>
