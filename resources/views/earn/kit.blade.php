<x-app-layout :title="'Starter kit: '.$pack->title">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Starter kit: {{ $pack->title }}</h1>
            <p class="ix-lede">{{ $kit ? 'Work down the list. When every row is done you can be found, take an enquiry and send an invoice.' : 'One step sets up your business on InfoDot. Then a short list takes you to your first invoice.' }}</p>
        </div>
        <a class="ix-btn ix-btn--ghost" href="{{ route('earn.pack', $pack) }}">Back to the pack</a>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    @if (! $kit)
        <div class="ix-settings__body">
            <section class="ix-settings__sec" aria-labelledby="what-h">
                <h2 id="what-h">What the kit sets up</h2>
                <ul class="ix-gig__terms">
                    <li>A business on InfoDot in your name, with a page that says what you offer. It stays private until you choose who can see it.</li>
                    <li>"{{ $pack->title }}" as your first service, ready for your price.</li>
                    <li>Enquiries switched on, so customers can message you from your page.</li>
                    @foreach ($platformSteps as [$platform, $title, $body])<li>A step to {{ strtolower($title) }} in {{ config('ecosystem.platforms.'.$platform.'.name') }}, opened with your InfoDot account.</li>@endforeach
                </ul>
                <p class="ix-hint">It is free. Nothing is created on another Dot platform until you do it there yourself.</p>
            </section>
            <section class="ix-settings__sec" aria-labelledby="name-h">
                <h2 id="name-h">Name your business</h2>
                <form class="ix-form" method="post" action="{{ route('earn.kit.store', $pack) }}">
                    @csrf
                    <div class="ix-field"><label class="ix-label" for="name">Business name</label><input class="ix-input" id="name" name="name" maxlength="120" value="{{ old('name', $suggestedName) }}" required><p class="ix-hint">You can change it later.</p></div>
                    <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Set up my kit</button></div>
                </form>
            </section>
        </div>
    @else
        @php($left = collect($steps)->where('done', false)->count())
        <div class="ix-start">
            <div class="ix-start__head">
                <div><h2>{{ $kit->team?->name }}</h2><p>{{ $left === 0 ? 'Every step is done. You are ready for a first customer.' : $left.' of '.count($steps).' steps left.' }}</p></div>
            </div>
            <ol class="ix-start__steps">
                @foreach ($steps as $step)
                    <li @class(['is-done' => $step['done']])>
                        <span class="ix-start__no" aria-hidden="true">{{ $loop->iteration }}</span>
                        <span class="ix-start__what"><strong>{{ $step['title'] }}@if ($step['done'])<span class="ix-sr"> (done)</span>@endif</strong><span>{{ $step['body'] }}</span></span>
                        <span class="ix-earn__kitact">
                            @if ($step['done'] && ! $step['manual'])
                                <span class="ix-start__done" aria-hidden="true">DONE</span>
                            @else
                                <a class="ix-btn ix-btn--sm" href="{{ $step['url'] }}">{{ $step['action'] }}</a>
                                @if ($step['manual'])
                                    <form method="post" action="{{ route('earn.kit.tick', $pack) }}">@csrf<input type="hidden" name="step" value="{{ $step['key'] }}"><input type="hidden" name="done" value="{{ $step['done'] ? 0 : 1 }}"><button class="ix-btn ix-btn--ghost ix-btn--sm" type="submit">{{ $step['done'] ? 'Not done yet' : 'I have done this' }}</button></form>
                                @endif
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        </div>
        <p class="ix-hint">The kit is a start, not a promise of customers. The pack's first-customer script is the next step.</p>
    @endif
</x-app-layout>
