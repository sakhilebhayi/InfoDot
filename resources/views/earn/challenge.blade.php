@php
    $joined = $enrolment !== null;
    $features = app(\App\Services\Earn\EarnFeatures::class);
    $finderOpen = $features->available(\App\Services\Earn\EarnFeatures::IDEA_FINDER);
    $packsOpen = $features->available(\App\Services\Earn\EarnFeatures::PACKS);

    if ($joined) {
        $all = collect($days);
        $done = $all->where('done', true)->count();
        $todayTask = $all->firstWhere('day', $today);
        // the first open day that is not ticked: an earlier one that was missed, or today's
        $next = $all->first(fn (array $d) => $d['open'] && ! $d['done']);
        $behind = $all->filter(fn (array $d) => $d['open'] && ! $d['done'] && $d['day'] < $today)->count();
        $tomorrow = $today < 30 ? $all->firstWhere('day', $today + 1) : null;
        $opens = fn (int $day) => $enrolment->started_on->copy()->addDays($day - 1)->format('D j M');
    }
@endphp
<x-app-layout title="30-day first-income challenge">
    <header class="ix-yard ix-yard--pack ix-yard--challenge">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All the ways to earn</a></p>
            @if ($joined)
                <h1 class="ix-yard__h">Day {{ $today }} of 30</h1>
                @if (! $todayTask['done'])
                    <p class="ix-lede">Today: {{ lcfirst($todayTask['title']) }}. {{ $todayTask['body'] }}</p>
                @elseif ($tomorrow)
                    <p class="ix-lede">Today's task is done. Day {{ $tomorrow['day'] }} opens tomorrow: {{ lcfirst($tomorrow['title']) }}.</p>
                @elseif ($done === 30)
                    <p class="ix-lede">All 30 tasks are ticked. The list stays here for as long as you want it.</p>
                @else
                    <p class="ix-lede">Every day is open now. Tick what is left at your own pace.</p>
                @endif
            @else
                <h1 class="ix-yard__h">30 small tasks, one a day, towards your first paid work</h1>
                <p class="ix-lede">You start by choosing one idea and work up to sending an invoice. It is free, you go at your own pace, and you can leave whenever you like.</p>
            @endif
        </div>
        <div class="ix-yard__go">
            @if ($joined)
                @if ($next)
                    <a class="ix-btn ix-btn--primary" href="#day-{{ $next['day'] }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span>{{ $next['day'] === $today ? 'Do today\'s task' : 'Catch up from day '.$next['day'] }}</a>
                @elseif ($tomorrow)
                    <a class="ix-btn" href="#day-{{ $tomorrow['day'] }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span>See tomorrow's task</a>
                @endif
            @else
                @auth
                    <a class="ix-btn ix-btn--primary" href="#join"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Join the challenge</a>
                @else
                    <a class="ix-btn ix-btn--primary" href="{{ route('login') }}"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Sign in to join</a>
                @endauth
                <a class="ix-btn" href="#days"><span class="material-symbols-rounded" aria-hidden="true">checklist</span>See all 30 tasks</a>
            @endif
        </div>
    </header>

    @if ($joined)
        <dl class="ix-packfacts">
            <div @class(['is-free' => $done > 0])><dt>Done</dt><dd><b>{{ $done }}</b> of 30 tasks</dd></div>
            <div><dt>Streak</dt><dd>{{ $streak }} {{ $streak === 1 ? 'day' : 'days' }} in a row</dd></div>
            <div><dt>To catch up</dt><dd>@if ($behind)<b>{{ $behind }}</b> {{ $behind === 1 ? 'task' : 'tasks' }}@else Nothing @endif</dd></div>
            <div @class(['is-free' => $enrolment->first_income_at !== null])><dt>First rand</dt><dd>{{ $enrolment->first_income_at ? 'Earned on '.$enrolment->first_income_at->format('j M Y') : 'Not yet' }}</dd></div>
        </dl>
    @else
        <dl class="ix-packfacts">
            <div><dt>Length</dt><dd><b>30</b> days</dd></div>
            <div><dt>Each day</dt><dd><b>1</b> small task</dd></div>
            <div class="is-free"><dt>Cost</dt><dd>Free to join</dd></div>
            <div><dt>Missed a day?</dt><dd>It stays open</dd></div>
        </dl>
    @endif
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif

    @if ($joined)
        <nav class="ix-daymap" aria-label="The 30 days">
            <ol>
                @foreach ($days as $d)
                    <li>
                        @if ($d['open'])
                            <a href="#day-{{ $d['day'] }}" @class(['is-done' => $d['done'], 'is-today' => $d['day'] === $today]) @if ($d['day'] === $today) aria-current="true" @endif><span aria-hidden="true">{{ $d['day'] }}</span><span class="ix-sr">Day {{ $d['day'] }}, {{ $d['done'] ? 'done' : ($d['day'] === $today ? 'today' : 'not done yet') }}</span></a>
                        @else
                            <span class="is-shut"><span aria-hidden="true">{{ $d['day'] }}</span><span class="ix-sr">Day {{ $d['day'] }}, opens on {{ $opens($d['day']) }}</span></span>
                        @endif
                    </li>
                @endforeach
            </ol>
            <p class="ix-daymap__key"><span class="is-done">Done</span><span class="is-today">Today</span><span>Open</span><span class="is-shut">Not open yet</span></p>
        </nav>

        <section class="ix-chap" id="days" aria-labelledby="days-h">
            <h2 class="ix-chap__h" id="days-h"><span class="material-symbols-rounded" aria-hidden="true">format_list_numbered</span>The 30 days</h2>
            <p class="ix-chap__intro">A day opens on its date and stays open, so a missed day can be done later.</p>
            <ol class="ix-legs ix-legs--days">
                @foreach ($days as $d)
                    <li @class(['ix-leg', 'is-done' => $d['done'], 'is-today' => $d['day'] === $today, 'is-shut' => ! $d['open']]) id="day-{{ $d['day'] }}">
                        <span class="ix-leg__no" aria-hidden="true"><span class="ix-leg__n">{{ str_pad((string) $d['day'], 2, '0', STR_PAD_LEFT) }}</span><span class="material-symbols-rounded">check</span></span>
                        <div class="ix-leg__body">
                            @if ($d['day'] === $today)<p class="ix-leg__when">Today</p>@elseif (! $d['open'])<p class="ix-leg__when">Opens on {{ $opens($d['day']) }}</p>@endif
                            <h3 class="ix-leg__t"><span class="ix-sr">Day {{ $d['day'] }}: </span>{{ $d['title'] }}@if ($d['done'])<span class="ix-sr"> (done)</span>@endif</h3>
                            @if ($d['open'])
                                <p class="ix-leg__lead">{{ $d['body'] }}</p>
                                <form class="ix-leg__act" method="post" action="{{ route('earn.challenge.tick') }}">
                                    @csrf
                                    <input type="hidden" name="day" value="{{ $d['day'] }}"><input type="hidden" name="done" value="{{ $d['done'] ? 0 : 1 }}">
                                    @if ($d['done'])
                                        <button class="ix-btn ix-btn--sm ix-btn--ghost" type="submit">Undo<span class="ix-sr"> day {{ $d['day'] }}</span></button>
                                    @else
                                        <button @class(['ix-btn', 'ix-btn--primary' => $d['day'] === $today]) type="submit"><span class="material-symbols-rounded" aria-hidden="true">{{ $d['day'] === 30 ? 'payments' : 'check' }}</span>{{ $d['day'] === 30 ? 'I have been paid' : 'Mark day '.$d['day'].' done' }}</button>
                                    @endif
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="ix-packnext" aria-labelledby="leave-h">
            <div>
                <h2 class="ix-packnext__h" id="leave-h">Want to stop?</h2>
                <p class="ix-packnext__p">Leaving deletes your progress. You can join again later and start from day 1.</p>
            </div>
            <form class="ix-packnext__go" method="post" action="{{ route('earn.challenge.leave') }}" data-confirm="Leave the challenge? Your progress is deleted." data-confirm-label="Leave">@csrf<button class="ix-btn" type="submit">Leave the challenge</button></form>
        </section>
    @else
        <section class="ix-join" id="join" aria-labelledby="join-h">
            <div class="ix-join__say">
                <h2 class="ix-join__h" id="join-h">Start with day 1 today</h2>
                <p>Day 1 is choosing one idea to try for 30 days.@if ($finderOpen || $packsOpen) You can use @if ($finderOpen)<a href="{{ route('earn.finder') }}">the idea finder</a>@endif @if ($finderOpen && $packsOpen)or @endif @if ($packsOpen)<a href="{{ route('earn.packs') }}">a business pack</a>@endif to choose.@endif</p>
            </div>
            @auth
                <form class="ix-join__form" method="post" action="{{ route('earn.challenge.start') }}">
                    @csrf
                    <x-form.checkbox name="content_consent" label="InfoDot may share my progress as a faceless story" hint="Optional. Never your face, name or business, only the day and the task, for example on InfoDot's TikTok. You can change your mind by leaving." />
                    <button class="ix-btn ix-btn--primary" type="submit"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Start day 1</button>
                </form>
            @else
                <div class="ix-join__form">
                    <p>You need an InfoDot account so the page can keep your place.</p>
                    <div class="ix-join__btns">
                        <a class="ix-btn ix-btn--primary" href="{{ route('login') }}">Sign in to join</a>
                        <a class="ix-btn" href="{{ route('register') }}">Create an account</a>
                    </div>
                </div>
            @endauth
        </section>

        <section class="ix-chap" id="days" aria-labelledby="days-h">
            <h2 class="ix-chap__h" id="days-h"><span class="material-symbols-rounded" aria-hidden="true">format_list_numbered</span>The 30 tasks</h2>
            <p class="ix-chap__intro">One opens each day after you join. Each comes with a short note on how to do it.</p>
            <ol class="ix-daylist">
                @foreach ($outline as $d)
                    <li @class(['is-last' => $d['day'] === 30])><span class="ix-daylist__no" aria-hidden="true">{{ str_pad((string) $d['day'], 2, '0', STR_PAD_LEFT) }}</span><span><span class="ix-sr">Day {{ $d['day'] }}: </span>{{ $d['title'] }}</span></li>
                @endforeach
            </ol>
        </section>
    @endif
    <p class="ix-hint">Nothing here promises income. Some people are paid within a week and some take longer than 30 days.</p>
</x-app-layout>
