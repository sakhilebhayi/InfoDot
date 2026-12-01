<x-app-layout title="30-day first-income challenge">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">30-day first-income challenge</h1>
            <p class="ix-lede">One small task a day, from choosing an idea to being paid for work. It is free, you go at your own pace, and you can leave whenever you like.</p>
        </div>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif

    @if (! $enrolment)
        <div class="ix-settings__body">
            <section class="ix-settings__sec">
                <h2>Join</h2>
                @auth
                    <form class="ix-form" method="post" action="{{ route('earn.challenge.start') }}">
                        @csrf
                        <x-form.checkbox name="content_consent" label="InfoDot may share my progress as a faceless story" hint="Optional. Never your face, name or business, only the day and the task, for example on InfoDot's TikTok. You can change your mind by leaving." />
                        <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Start day 1</button></div>
                    </form>
                @else
                    <p><a class="ix-btn ix-btn--primary" href="{{ route('login') }}">Sign in to join</a></p>
                @endauth
            </section>
        </div>
    @else
        @php($done = collect($days)->where('done', true)->count())
        <div class="ix-start">
            <div class="ix-start__head">
                <div><h2>Day {{ $today }} of 30</h2><p>{{ $done }} {{ $done === 1 ? 'task' : 'tasks' }} done. {{ $streak > 0 ? $streak.' '.($streak === 1 ? 'day' : 'days').' in a row.' : '' }} {{ $enrolment->first_income_at ? 'First rand earned on '.$enrolment->first_income_at->format('j M Y').'.' : '' }}</p></div>
            </div>
            <ol class="ix-start__steps">
                @foreach ($days as $d)
                    <li @class(['is-done' => $d['done']])>
                        <span class="ix-start__no" aria-hidden="true">{{ $d['day'] }}</span>
                        <span class="ix-start__what"><strong>{{ $d['title'] }}@if ($d['done'])<span class="ix-sr"> (done)</span>@endif</strong>@if ($d['open'])<span>{{ $d['body'] }}</span>@else<span>Opens on day {{ $d['day'] }}.</span>@endif</span>
                        <span class="ix-earn__kitact">
                            @if ($d['open'])
                                <form method="post" action="{{ route('earn.challenge.tick') }}">@csrf<input type="hidden" name="day" value="{{ $d['day'] }}"><input type="hidden" name="done" value="{{ $d['done'] ? 0 : 1 }}">
                                    <button @class(['ix-btn', 'ix-btn--sm', 'ix-btn--ghost' => $d['done']]) type="submit">{{ $d['done'] ? 'Undo' : 'Done' }}</button></form>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        </div>
        <form method="post" action="{{ route('earn.challenge.leave') }}" data-confirm="Leave the challenge? Your progress is deleted." data-confirm-label="Leave">@csrf<button class="ix-btn ix-btn--ghost ix-btn--sm" type="submit">Leave the challenge</button></form>
    @endif
    <p class="ix-hint">The challenge is a routine, not a promise: some people are paid in a week, some take longer.</p>
</x-app-layout>
