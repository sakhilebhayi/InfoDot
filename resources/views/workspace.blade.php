<x-app-layout>
    @php
        $first = \Illuminate\Support\Str::before(auth()->user()->name, ' ');
        $hour = (int) now()->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $level = $desk ? $desk['levels'][$desk['current']] : null;
        $inPlace = $desk ? collect($desk['levels'])->sum('done') : null;
    @endphp

    {{-- Business workspace, W1: the gate names the company and says, in words, where it stands. No tiles and no invented figures: every
         number here is counted from the company's own records. --}}
    <section class="ix-gate" aria-label="Your company">
        <div class="ix-gate__inner">
            <div class="ix-gate__who">
                <h1>{{ $team->name }}</h1>
                <p>{{ $greeting }}, {{ $first }}. Here is what is happening at {{ $team->name }}.</p>
                <p class="ix-ws-stand" data-workspace-stand>
                    @if ($level)
                        Level {{ $desk['current'] }}, {{ $level['name'] }}. <a class="ix-ws-stand__link" href="{{ route('business.journey.progress', $team) }}">{{ $inPlace }} {{ \Illuminate\Support\Str::plural('process', $inPlace) }} in place</a>.
                    @endif
                    {{ $memberCount }} {{ \Illuminate\Support\Str::plural('person', $memberCount) }}@if ($role), you are {{ \Illuminate\Support\Str::lower($role) === 'owner' ? 'the owner' : 'an '.\Illuminate\Support\Str::lower($role) }}@endif.
                </p>
                <p class="ix-ws-stand ix-office__brief" data-office-brief>
                    @if ($office['attention_total'] === 0)
                        Nothing needs you right now.
                    @else
                        {{ $office['attention_total'] }} {{ $office['attention_total'] === 1 ? 'thing needs' : 'things need' }} you, from {{ \Illuminate\Support\Arr::join($office['sources'], ', ', ' and ') }}.
                        <a class="ix-ws-stand__link" href="#office-att-h">See what</a>
                    @endif
                </p>
            </div>
            @if (filled($team->code))
                <p class="ix-gate__code"><span class="ix-sr">Owner code </span>{{ $team->code }}</p>
            @endif
        </div>
    </section>

    <div class="ix-home ix-ws ix-office" data-workspace>
        @if (request()->boolean('verified'))
            <p class="ix-alert" role="status">Your email address is confirmed. You are in.</p>
        @endif
        @if (session('status'))
            <p class="ix-alert" role="status">{{ session('status') }}</p>
        @endif

        {{-- Digital office, O2: what needs this person across every platform, most pressing first. Each line names the platform that holds the
             work and opens the exact record there, signed in and in this company. --}}
        <section class="ix-office__att" aria-labelledby="office-att-h" data-office-attention>
            <h2 class="ix-ws-block__h" id="office-att-h">Needs your attention</h2>
            @if ($office['attention'] === [])
                <p class="ix-ws-block__none">Nothing urgent and nothing due. Overdue work, approvals and replies owed show here, from every Dot platform the business uses.</p>
            @else
                @foreach (array_chunk($office['attention'], \App\Services\Workspace\Office::ATTENTION) as $n => $chunk)
                    @if ($n === 1)<details class="ix-office__rest"><summary>Show {{ count($office['attention']) - \App\Services\Workspace\Office::ATTENTION }} more</summary>@endif
                    @if ($n <= 1)
                        <ol class="ix-office__lines">
                            @foreach ($n === 0 ? $chunk : array_slice($office['attention'], \App\Services\Workspace\Office::ATTENTION) as $item)
                                <li @class(['is-critical' => $item['priority'] === 'critical']) data-office-line="{{ $item['platform'] }}">
                                    @include('office._logo', ['logo' => $item['logo'], 'class' => 'ix-office__logo'])
                                    <div class="ix-office__what">
                                        <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                                        <span>{{ $item['what'] }}, in {{ $item['name'] }}</span>
                                    </div>
                                    <p class="ix-office__meta">
                                        @if ($item['label'] !== '')<span @class(['ix-chip', 'ix-chip--open' => $item['priority'] !== 'critical', 'ix-office__crit' => $item['priority'] === 'critical'])>{{ $item['label'] }}</span>@endif
                                        @include('office._when')
                                    </p>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    @if ($n === 1)</details>@endif
                @endforeach
            @endif
        </section>

        {{-- The departments: each Dot platform the business uses sits in the function it serves. A platform that reports has a desk with its
             own figures; one that does not report yet is one line, never an empty desk with zeros. --}}
        @foreach ($office['departments'] as $department)
            <section class="ix-dept" aria-labelledby="dept-{{ $department['key'] }}-h" data-office-department="{{ $department['key'] }}">
                <header class="ix-dept__head">
                    <h2 class="ix-ws-block__h" id="dept-{{ $department['key'] }}-h">{{ $department['label'] }}</h2>
                    <p>{{ $department['about'] }}</p>
                </header>

                <div class="ix-dept__desks">
                    @if ($department['key'] === 'customers')
                        <article class="ix-desk ix-desk--front" aria-labelledby="desk-front" data-office-card="infodot" data-workspace-today>
                            <header class="ix-desk__head">
                                @include('office._logo', ['logo' => null, 'class' => 'ix-desk__logo'])
                                <div class="ix-desk__id">
                                    <h3 id="desk-front">Front desk</h3>
                                    <p>Appointments, enquiries and steps due, in InfoDot</p>
                                </div>
                            </header>
                            <dl class="ix-desk__figs">
                                <div @class(['ix-desk__fig', 'is-attention' => collect($today)->contains('urgent', true)])><dt>Today's work</dt><dd><span class="ix-desk__num">{{ count($today) }}</span></dd></div>
                                <div @class(['ix-desk__fig', 'is-warning' => $customers['total'] > 0])><dt><a href="{{ route('business.inbox', $team) }}">Customers waiting</a></dt><dd><span class="ix-desk__num">{{ $customers['total'] }}</span></dd></div>
                            </dl>
                            @if ($today === [])
                                <p class="ix-desk__none">Nothing is due today or tomorrow. Appointments, customer follow-ups and steps given to you show here when they are due.</p>
                            @else
                                <ol class="ix-desk__items">
                                    @foreach ($today as $item)
                                        <li data-today-kind="{{ $item['kind'] }}" @class(['is-urgent' => $item['urgent']])>
                                            <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                                            <span class="ix-desk__why">{{ $item['why'] }}</span>
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                            <div data-workspace-customers>
                                @if ($customers['items'] === [])
                                    <p class="ix-desk__none">No customer is waiting for a reply.</p>
                                @else
                                    <ol class="ix-desk__items">
                                        @foreach ($customers['items'] as $item)
                                            <li>
                                                <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                                                <span class="ix-desk__why">{{ $item['why'] }}</span>
                                            </li>
                                        @endforeach
                                    </ol>
                                @endif
                            </div>
                            <footer class="ix-desk__foot"><a href="{{ route('business.inbox', $team) }}">Open the inbox</a></footer>
                        </article>
                    @endif

                    @foreach ($department['cards'] as $card)
                        @include('office._card', ['card' => $card])
                    @endforeach

                    @if ($department['key'] === 'people' && $manages)
                        <article class="ix-desk" aria-labelledby="desk-roster" data-workspace-people>
                            <header class="ix-desk__head">
                                @include('office._logo', ['logo' => null, 'class' => 'ix-desk__logo'])
                                <div class="ix-desk__id">
                                    <h3 id="desk-roster">Who works here</h3>
                                    <p>{{ $memberCount }} {{ \Illuminate\Support\Str::plural('person', $memberCount) }} in {{ $team->name }}</p>
                                </div>
                            </header>
                            <div class="ix-roster">
                                @foreach ($people as $person)
                                    <a href="{{ route('profile.show', ['id' => $person->id]) }}">
                                        <x-ix.avatar :user="$person" />
                                        <span>{{ $person->name }}</span>
                                    </a>
                                @endforeach
                            </div>
                            <footer class="ix-desk__foot"><a href="{{ route('teams.show', $team) }}">Invite and manage people</a></footer>
                        </article>
                    @endif
                </div>

                @if ($department['idle'] !== [])
                    <ul class="ix-dept__idle" aria-label="Also in {{ \Illuminate\Support\Str::lower($department['label']) }}">
                        @foreach ($department['idle'] as $idle)
                            <li data-office-idle="{{ $idle['platform'] }}">
                                @include('office._logo', ['logo' => $idle['logo'], 'class' => 'ix-office__logo'])
                                <a href="{{ $idle['open'] }}">{{ $idle['name'] }}</a>
                                <span>{{ $idle['about'] }}. {{ $idle['unavailable'] ? 'It cannot be opened right now.' : 'Its work will show here once it reports to InfoDot.' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach

        {{-- The business journey is its own department: where the business stands, the next step and the processes under way. --}}
        <section class="ix-dept ix-dept--journey" aria-labelledby="dept-journey-h" data-office-department="journey">
            <header class="ix-dept__head">
                <h2 class="ix-ws-block__h" id="dept-journey-h">Growing the business</h2>
                <p>What to put in place next, and the processes the business is running.</p>
            </header>
            @if ($desk)
                <x-journey.desk :desk="$desk" :team="$team" />
            @elseif ($nextSteps !== [])
                <section class="ix-panel" aria-labelledby="ws-next-h" data-workspace-next>
                    <div class="ix-panel__body">
                        <h3 class="ix-h2" id="ws-next-h">Your next steps</h3>
                        <ol class="ix-ws-list">
                            @foreach ($nextSteps as $item)
                                <li data-next-kind="{{ $item['kind'] }}">
                                    <a class="ix-ws-list__name" href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                                    <span class="ix-ws-list__why">{{ $item['why'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </section>
            @endif
            <div class="ix-ws-block" data-workspace-processes>
                <h3 class="ix-dept__sub">Processes in progress</h3>
                @if ($processes === [])
                    <p class="ix-ws-block__none">No process is running. When one starts, you can pick it up here where it was left.</p>
                @else
                    <ol class="ix-ws-list">
                        @foreach ($processes as $run)
                            <li class="ix-ws-list__run">
                                <a class="ix-ws-list__name" href="{{ $run['url'] }}">{{ $run['name'] }}</a>
                                <span class="ix-ws-list__why">{{ $run['done'] }} of {{ $run['total'] }} {{ \Illuminate\Support\Str::plural('step', $run['total']) }} done</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
                <p class="ix-ws-block__more"><a href="{{ route('business.processes', $team) }}">All processes</a> <a href="{{ route('business.processes.mine', $team) }}">Steps given to you</a></p>
            </div>
        </section>

        <section class="ix-ws-block ix-ws-act" aria-labelledby="ws-act-h" data-workspace-activity>
            <h2 class="ix-ws-block__h" id="ws-act-h">Business activity</h2>
            @if ($activity === [])
                <p class="ix-ws-block__none">Nothing has happened in the last {{ \App\Services\Workspace\CompanyActivity::DAYS }} days that you can see. Processes, appointments and notices about the company show here as they happen.</p>
            @else
                @include('business._activity-list', ['entries' => $activity])
            @endif
            <p class="ix-ws-block__more">
                <a href="{{ route('business.activity', $team) }}">All activity</a>
                @if ($company['can_manage'])<a href="{{ route('onboarding.recommendations') }}">Platforms suited to your business</a>@endif
                <a href="{{ route('questions') }}">Ask other businesses</a>
            </p>
        </section>
    </div>
</x-app-layout>
