@use('Illuminate\Support\Str')
@use('App\Services\Workspace\Office')
@use('App\Support\Processes\ProcessShape')
<x-app-layout>
    @php
        $first = Str::before(auth()->user()->name, ' ');
        $hour = (int) now()->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $attention = collect($office['attention']);

        // Each room counts the attention lines from its own platforms; a room with an overdue line has the red wall, one with any line the gold.
        $rooms = collect($office['departments'])->map(function (array $d) use ($attention, $customers, $today) {
            $platforms = $d['key'] === 'other'
                ? collect($d['cards'])->pluck('platform')->concat(collect($d['idle'])->pluck('platform'))->all()
                : (Office::DEPARTMENTS[$d['key']]['platforms'] ?? []);
            $lines = $attention->whereIn('platform', $platforms);
            $need = $lines->count() + ($d['key'] === 'customers' ? $customers['total'] + collect($today)->where('urgent', true)->count() : 0);
            $over = $lines->where('overdue', true)->count() > 0 || $lines->where('priority', 'critical')->count() > 0;

            return $d + ['need' => $need, 'tone' => $over ? 'over' : ($need > 0 ? 'wait' : 'calm')];
        })->reject(fn (array $d) => $d['key'] === 'people' && $d['cards'] === [] && $d['idle'] === [])->values();

        $cards = $rooms->pluck('cards')->flatten(1)->keyBy('platform');
        $trayTone = $attention->where('overdue', true)->count() > 0 || $attention->where('priority', 'critical')->count() > 0 ? 'over' : ($attention->isNotEmpty() ? 'wait' : 'calm');
        $level = $desk ? $desk['levels'][$desk['current']] : null;
        $running = count($processes);
        $plate = ['work' => 'plat', 'money' => 'doc', 'customers' => 'k', 'people' => 'ppl', 'tools' => 'an', 'other' => 'plat'];
    @endphp

    <div class="ix-yd" data-workspace>
        @if (request()->boolean('verified'))
            <p class="ix-alert" role="status">Your email address is confirmed. You are in.</p>
        @endif
        @if (session('status'))
            <p class="ix-alert" role="status">{{ session('status') }}</p>
        @endif

        <div class="ix-yd__wrap">
            <aside class="ix-yd__side" aria-label="Reception">
                {{-- Reception: who the company is, and a directory of the rooms with what each needs. --}}
                <section class="ix-yd-rec" aria-labelledby="yd-name">
                    <p class="ix-yd-rec__label">Reception</p>
                    <h1 id="yd-name">{{ $team->name }}</h1>
                    @if (filled($team->code))
                        <p class="ix-yd-rec__code"><span class="ix-sr">Owner code </span>{{ $team->code }}</p>
                    @endif
                    <p class="ix-yd-rec__hi" data-office-brief>
                        {{ $greeting }}, {{ $first }}. {{ now()->format('l j F') }}.@if ($role) You are {{ Str::lower($role) === 'owner' ? 'the owner' : 'an '.Str::lower($role) }}.@endif
                        @if ($office['attention_total'] === 0 && $pressing > 0)
                            {{ $pressing }} {{ $pressing === 1 ? 'thing' : 'things' }} on <a href="#work">your list</a> {{ $pressing === 1 ? 'is' : 'are' }} late or waiting for you.
                        @elseif ($office['attention_total'] === 0)
                            Nothing needs you right now.
                        @else
                            {{ $office['attention_total'] }} {{ $office['attention_total'] === 1 ? 'thing needs' : 'things need' }} you, from {{ \Illuminate\Support\Arr::join($office['sources'], ', ', ' and ') }}.
                        @endif
                    </p>
                    <h2 class="ix-yd-rec__h">Building directory</h2>
                    <ul class="ix-yd-dir">
                        <li><a href="#yd-tray-h"><span>In tray</span><b @class(['is-on' => $office['attention_total'] > 0])>{{ $office['attention_total'] }}</b></a></li>
                        @foreach ($rooms as $room)
                            <li><a href="#dept-{{ $room['key'] }}-h"><span>{{ $room['label'] }}</span><b @class(['is-on' => $room['need'] > 0])>{{ $room['need'] }}</b></a></li>
                        @endforeach
                        <li><a href="#dept-journey-h"><span>Growing the business</span><b>{{ $level ? 'Level '.$desk['current'] : '' }}</b></a></li>
                    </ul>
                </section>

            </aside>

            <div class="ix-yd__main">
                @if ($review)
                    @include('workspace._review', ['review' => $review])
                @endif
                @if ($continue)
                    {{-- Guided onboarding G3: the last thing this person did here, and the step that follows from it. --}}
                    <section class="ix-yd-cont" aria-labelledby="yd-cont-h" data-continue>
                        <h2 id="yd-cont-h">Continue where you stopped</h2>
                        <ol class="ix-yd-work">@include('workspace._work-line', ['line' => $continue, 'inContinue' => true])</ol>
                    </section>
                @endif
                {{-- This week: the figures that move, and what falls due on each day. --}}
                <section class="ix-yd-week" aria-labelledby="yd-week-h">
                    <h2 id="yd-week-h">This week, {{ $week['from']->format('j') }} to {{ $week['to']->format('j F') }}</h2>
                    <p class="ix-yd-week__sub">Each figure comes from the platform that holds it. Select one to act on it there.</p>
                    <div class="ix-yd-figs">
                        <a class="ix-yd-fig" href="#yd-tray-h">
                            <span class="ix-yd-fig__k">In tray</span>
                            <span @class(['ix-yd-fig__n', 'is-bad' => $trayTone === 'over', 'is-warn' => $trayTone === 'wait'])>{{ $office['attention_total'] }}</span>
                            <span class="ix-yd-fig__l">{{ $office['attention_total'] === 0 ? 'Nothing needs you' : 'Waiting for you, most pressing first' }}</span>
                        </a>
                        <a class="ix-yd-fig" href="{{ route('business.inbox', $team) }}">
                            <span class="ix-yd-fig__k">Customers</span>
                            <span @class(['ix-yd-fig__n', 'is-warn' => $customers['total'] > 0])>{{ $customers['total'] }}</span>
                            <span class="ix-yd-fig__l">{{ $customers['total'] === 1 ? 'Customer waiting for a reply' : 'Customers waiting for a reply' }}</span>
                        </a>
                        @foreach (['tasks' => 'Work', 'finance' => 'Money'] as $key => $label)
                            @if (($card = $cards->get($key)) && $card['figures'] !== [])
                                @php($f = $card['figures'][0])
                                <a class="ix-yd-fig" href="{{ $f['open'] ?? $card['open'] }}">
                                    <span class="ix-yd-fig__k">{{ $label }}</span>
                                    <span @class(['ix-yd-fig__n', 'is-bad' => $f['tone'] === 'attention', 'is-warn' => $f['tone'] === 'warning'])>{{ $f['amount'] ?? number_format($f['count']) }}</span>
                                    <span class="ix-yd-fig__l">{{ $f['label'] }}, in {{ $card['name'] }}@if (($f['last_week'] ?? null) !== null). Last week {{ number_format($f['last_week']) }}@endif</span>
                                </a>
                            @endif
                        @endforeach
                    </div>
                    <ol class="ix-yd-days" aria-label="Due this week">
                        <li @class(['is-bad' => $week['before'] > 0])><span>Before</span><b>{{ $week['before'] > 0 ? $week['before'].' overdue' : 'Nothing' }}</b></li>
                        @foreach ($week['days'] as $day)
                            <li @class(['is-today' => $day['today'], 'is-bad' => $day['past'] && $day['due'] > 0, 'is-warn' => ! $day['past'] && $day['due'] > 0])>
                                <span>{{ $day['today'] ? 'Today, ' : '' }}{{ $day['date']->format('D j') }}</span>
                                <b>{{ $day['due'] === 0 ? 'Nothing' : $day['due'].($day['past'] ? ' overdue' : ' due') }}</b>
                            </li>
                        @endforeach
                    </ol>
                </section>

                <div class="ix-yd-ohead">
                    <h2>The office</h2>
                    <ul class="ix-yd-key" aria-label="How to read the rooms">
                        <li><i class="is-bad" aria-hidden="true"></i>Red line: overdue</li>
                        <li><i class="is-warn" aria-hidden="true"></i>Gold line: waiting</li>
                        <li><i aria-hidden="true"></i>Grey line: all clear</li>
                        <li><i class="is-hatch" aria-hidden="true"></i>Hatched: not added yet</li>
                        <li class="is-dim">Dimmed: not connected</li>
                    </ul>
                </div>

                <div class="ix-yd-plan">
                    @include('office._tray')
                    @foreach ($rooms as $i => $room)
                        <section @class(['ix-yd-room', 'is-'.$room['tone'], 'ix-yd-room--wide' => $i === 0]) aria-labelledby="dept-{{ $room['key'] }}-h" data-office-department="{{ $room['key'] }}">
                            <header class="ix-yd-plate ix-yd-plate--{{ $plate[$room['key']] ?? 'plat' }}">
                                <h2 id="dept-{{ $room['key'] }}-h">{{ $room['label'] }}</h2>
                                <span>{{ $room['need'] === 0 ? 'All clear' : ($room['tone'] === 'over' ? $room['need'].' need you' : $room['need'].' waiting') }}</span>
                            </header>
                            <div class="ix-yd-room__body">
                                @if ($room['key'] === 'customers')
                                    @include('office._front')
                                @endif
                                @foreach ($room['cards'] as $card)
                                    @include('office._card', ['card' => $card])
                                @endforeach
                                @if ($room['idle'] !== [])
                                    <ul class="ix-yd-idle" aria-label="Also in {{ Str::lower($room['label']) }}">
                                        @foreach ($room['idle'] as $idle)
                                            <li data-office-idle="{{ $idle['platform'] }}">
                                                @include('office._logo', ['logo' => $idle['logo'], 'class' => 'ix-yd-idle__logo'])
                                                <a href="{{ $idle['open'] }}">{{ $idle['name'] }}</a>
                                                <span>{{ $idle['unavailable'] ? 'It cannot be opened right now.' : 'Not connected. Its work will show here once it reports to InfoDot.' }} {{ $idle['about'] }}.</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </section>
                    @endforeach

                    {{-- Growing the business: the journey level, the next step and the processes under way. --}}
                    <section @class(['ix-yd-grow', 'ix-yd-grow--full' => $suggestions === []]) aria-labelledby="dept-journey-h" data-office-department="journey" @if ($desk) data-journey-desk @endif>
                        <div class="ix-yd-grow__head">
                            <h2 id="dept-journey-h">Growing the business</h2>
                            @if ($level)<span>Level {{ $desk['current'] }} of {{ count(ProcessShape::JOURNEY_LEVELS) }}</span>@endif
                        </div>
                        @if ($desk)
                            <ol class="ix-yd-levels" aria-label="Journey levels, you are on level {{ $desk['current'] }}, {{ $level['name'] }}">
                                @foreach ($desk['levels'] as $n => $l)
                                    <li @class(['is-now' => $n === $desk['current'], 'is-past' => $n < $desk['current']])><i aria-hidden="true"></i><span>{{ $l['name'] }}</span></li>
                                @endforeach
                            </ol>
                            @if ($work === null && ($next = $desk['next']))
                                <div class="ix-yd-grow__next" data-journey-next>
                                    <p class="ix-yd-grow__step">Up next: {{ $next->title }}</p>
                                    <p class="ix-yd-grow__k">Step {{ $next->position }} of {{ $next->run->process->name }}{{ $next->assignee_id === auth()->id() ? ', given to you' : '' }}.</p>
                                </div>
                            @endif
                        @endif
                        @if ($work !== null)
                            @include('workspace._work', ['work' => $work])
                        @elseif ($nextSteps !== [])
                            <div class="ix-yd-grow__list">
                                <h3>Your next steps</h3>
                                <ol>
                                    @foreach ($nextSteps as $item)
                                        <li data-next-kind="{{ $item['kind'] }}"><a href="{{ $item['url'] }}">{{ $item['title'] }}</a> <span>{{ $item['why'] }}</span></li>
                                    @endforeach
                                </ol>
                            </div>
                        @endif
                        <div class="ix-yd-grow__figs" data-workspace-processes>
                            @if ($level)
                                <div><b class="is-gold">{{ $level['done'] }} of {{ max(1, $level['counted']) }}</b><span>Processes in place at this level</span></div>
                            @endif
                            <div><b>{{ $running }}</b><span>{{ $running === 0 ? 'No process is running.' : Str::plural('Process', $running).' running' }}</span></div>
                        </div>
                        @if ($processes !== [])
                            <ol class="ix-yd-grow__runs">
                                @foreach ($processes as $run)
                                    <li><a href="{{ $run['url'] }}">{{ $run['name'] }}</a> <span>{{ $run['done'] }} of {{ $run['total'] }} {{ Str::plural('step', $run['total']) }} done</span></li>
                                @endforeach
                            </ol>
                        @endif
                        <div class="ix-yd-grow__acts">
                            @if ($work === null && $desk && ($next = $desk['next']))
                                @if (app(\App\Services\Processes\ProcessAccess::class)->canTick(auth()->user(), $next))
                                    <form method="POST" action="{{ route('business.processes.step.done', [$team, $next->run, $next]) }}">
                                        @csrf
                                        <button type="submit" class="ix-yd-go">Mark done</button>
                                    </form>
                                @endif
                                <a class="ix-yd-go ix-yd-go--line" href="{{ route('business.processes.run', [$team, $next->run]) }}#step-{{ $next->position }}">Open the step</a>
                                <a class="ix-yd-go ix-yd-go--line" href="{{ route('seek', ['step' => $next->id]) }}">I'm stuck</a>
                            @endif
                            @if ($desk)
                                <a class="ix-yd-go ix-yd-go--line" href="{{ route('business.journey.progress', $team) }}">The whole journey</a>
                            @endif
                            <a class="ix-yd-go ix-yd-go--line" href="{{ route('business.processes', $team) }}">All processes</a>
                        </div>
                    </section>

                    @if ($suggestions !== [])
                        <section class="ix-yd-room ix-yd-lot" aria-labelledby="yd-lot-h">
                            <header class="ix-yd-plate ix-yd-plate--lot"><h2 id="yd-lot-h">Empty plot</h2><span>{{ count($suggestions) }} suggested</span></header>
                            <div class="ix-yd-room__body">
                                <p class="ix-yd-lot__p">Rooms you could add, and what each would show you.</p>
                                <ul class="ix-yd-lot__list">
                                    @foreach ($suggestions as $s)
                                        <li>
                                            @include('office._logo', ['logo' => $s['logo'], 'class' => 'ix-yd-lot__logo'])
                                            <div><a href="{{ $s['url'] }}">{{ $s['name'] }}</a><span>{{ $s['about'] }}</span></div>
                                        </li>
                                    @endforeach
                                </ul>
                                <a class="ix-yd-box__more" href="{{ route('onboarding.recommendations') }}">All platforms suited to your business</a>
                            </div>
                        </section>
                    @endif
                </div>
            </div>

            {{-- Beside the reception on a wide screen; after the office on a phone or tablet, so what needs the person comes first there. --}}
            <aside class="ix-yd__side ix-yd__side--board" aria-label="People and notice board">
                @if ($manages)
                    <section class="ix-yd-box" aria-labelledby="yd-people-h" data-workspace-people>
                        @php($leave = collect($staff)->whereNotNull('away')->count())
                        @php($in = collect($staff)->whereNull('away')->where('online', true)->count())
                        <div class="ix-yd-box__head"><h2 id="yd-people-h">People</h2><span>{{ $in }} in, @if ($leave){{ $leave }} on leave, @endif{{ count($staff) - $in - $leave }} out</span></div>
                        <ul class="ix-yd-who">
                            @foreach ($staff as $person)
                                <li>
                                    <a href="{{ route('profile.show', ['id' => $person['user']->id]) }}">{{ $person['user']->name }}</a>
                                    <span class="ix-yd-who__role">{{ $person['role'] }}</span>
                                    <span @class(['ix-yd-who__st', 'is-on' => $person['online'] && ! $person['away'], 'is-leave' => $person['away']])>
                                        @if ($person['away'])
                                            On leave until {{ $person['away']->format('j M') }}
                                        @elseif ($person['online'])
                                            Online now
                                        @elseif ($person['seen'])
                                            Last seen <time datetime="{{ $person['seen']->toIso8601String() }}">{{ $person['seen']->isToday() ? 'today, '.$person['seen']->format('H:i') : $person['seen']->format('j M, H:i') }}</time>
                                        @else
                                            Not signed in yet
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($memberCount > count($staff))
                            <p class="ix-yd-box__note">And {{ $memberCount - count($staff) }} more.</p>
                        @endif
                        <p class="ix-yd-box__note">Online comes from InfoDot sign-ins{{ $company && collect($company['platforms'])->contains('key', 'hr') ? ', leave from Dot.HR' : '' }}.</p>
                        <a class="ix-yd-box__more" href="{{ route('teams.show', $team) }}">Invite and manage people</a>
                    </section>
                @endif

                @if ($digestInvite ?? false)
                    {{-- Business Growth Digest D2 (owner, 2026-12-15): the one time InfoDot asks an existing member. Either answer hides it. --}}
                    <section class="ix-yd-box" aria-labelledby="yd-digest-h" data-digest-invite>
                        <div class="ix-yd-box__head"><h2 id="yd-digest-h">Business Growth Digest</h2></div>
                        <p class="ix-yd-box__note">Four short editions a week: planning for the week, a business problem solved, what is new on InfoDot and the next opportunity. By email and here. Stop it any time.</p>
                        <form method="POST" action="{{ route('digest.answer') }}" class="ix-yd-digest">
                            @csrf
                            <button class="ix-btn ix-btn--primary" name="answer" value="yes">Yes, send it to me</button>
                            <button class="ix-btn ix-btn--ghost" name="answer" value="no">No thanks</button>
                        </form>
                        <a class="ix-yd-box__more" href="{{ route('digest.index') }}">Read an edition first</a>
                    </section>
                @endif

                @if ($fieldQuestions->isNotEmpty())
                    {{-- Market brief (owner 2026-12-15): questions in this business's field that no business has shared its experience on yet. --}}
                    <section class="ix-yd-box" aria-labelledby="yd-field-h" data-field-questions>
                        <div class="ix-yd-box__head"><h2 id="yd-field-h">Questions in your field</h2>@if ($field)<span>{{ $field }}</span>@endif</div>
                        <ul class="ix-yd-field">
                            @foreach ($fieldQuestions as $q)
                                <li><a href="{{ route('questions.view', ['qid' => $q->id]) }}">{{ $q->question }}</a></li>
                            @endforeach
                        </ul>
                        <p class="ix-yd-box__note">No business has shared its own experience on these yet. What worked for {{ $team->name }} helps the next owner who asks.</p>
                        <a class="ix-yd-box__more" href="{{ route('questions') }}">More questions</a>
                    </section>
                @endif

                {{-- Notice board: when each platform last reported, and what changed in the company lately. --}}
                <section class="ix-yd-box" aria-labelledby="ws-act-h" data-workspace-activity>
                    <div class="ix-yd-box__head"><h2 id="ws-act-h">Notice board</h2></div>
                    @if ($freshness !== [])
                        @php([$quietFeeds, $liveFeeds] = collect($freshness)->partition(fn ($f) => $f['quiet']))
                        @php($latest = $liveFeeds->max('reported_at'))
                        <ul class="ix-yd-log">
                            @foreach ($quietFeeds as $f)
                                @include('office._feed-line', ['f' => $f])
                            @endforeach
                            @if ($liveFeeds->count() > 4)
                                <li class="ix-yd-log__fold">
                                    <details class="ix-yd-more">
                                        <summary>{{ $liveFeeds->count() }} platforms reported, the last at {{ $latest->isToday() ? $latest->format('H:i') : $latest->format('j M H:i') }}</summary>
                                        <ul class="ix-yd-log">
                                            @foreach ($liveFeeds as $f)
                                                @include('office._feed-line', ['f' => $f])
                                            @endforeach
                                        </ul>
                                    </details>
                                </li>
                            @else
                                @foreach ($liveFeeds as $f)
                                    @include('office._feed-line', ['f' => $f])
                                @endforeach
                            @endif
                        </ul>
                    @endif
                    @if ($activity === [])
                        <p class="ix-yd-box__note">Nothing has happened in the last {{ \App\Services\Workspace\CompanyActivity::DAYS }} days that you can see.</p>
                    @else
                        @include('business._activity-list', ['entries' => array_slice($activity, 0, 3)])
                    @endif
                    <a class="ix-yd-box__more" href="{{ route('business.activity', $team) }}">All business activity</a>
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
