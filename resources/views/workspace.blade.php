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
            </div>
            @if (filled($team->code))
                <p class="ix-gate__code"><span class="ix-sr">Owner code </span>{{ $team->code }}</p>
            @endif
        </div>
    </section>

    <div class="ix-home ix-ws" data-workspace>
        @if (request()->boolean('verified'))
            <p class="ix-alert" role="status">Your email address is confirmed. You are in.</p>
        @endif
        @if (session('status'))
            <p class="ix-alert" role="status">{{ session('status') }}</p>
        @endif

        @if ($desk)
            <x-journey.desk :desk="$desk" :team="$team" />
        @elseif ($nextSteps !== [])
            <section class="ix-panel" aria-labelledby="ws-next-h" data-workspace-next>
                <div class="ix-panel__body">
                    <h2 class="ix-h2" id="ws-next-h">Your next steps</h2>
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

        <div class="ix-ws-pair">
            <section class="ix-ws-block" aria-labelledby="ws-today-h" data-workspace-today>
                <h2 class="ix-ws-block__h" id="ws-today-h">Today's work</h2>
                @if ($today === [])
                    <p class="ix-ws-block__none">Nothing is due today or tomorrow. Appointments, customer follow-ups and steps given to you show here when they are due.</p>
                @else
                    <ol class="ix-ws-list">
                        @foreach ($today as $item)
                            <li data-today-kind="{{ $item['kind'] }}" @class(['is-urgent' => $item['urgent']])>
                                <a class="ix-ws-list__name" href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                                <span class="ix-ws-list__why">{{ $item['why'] }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <section class="ix-ws-block" aria-labelledby="ws-cust-h" data-workspace-customers>
                <h2 class="ix-ws-block__h" id="ws-cust-h">Customers waiting</h2>
                @if ($customers['items'] === [])
                    <p class="ix-ws-block__none">No customer is waiting for a reply.</p>
                @else
                    <p class="ix-ws-block__sub">{{ $customers['total'] }} {{ $customers['total'] === 1 ? 'customer is' : 'customers are' }} waiting for a reply, the longest first.</p>
                    <ol class="ix-ws-list">
                        @foreach ($customers['items'] as $item)
                            <li>
                                <a class="ix-ws-list__name" href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                                <span class="ix-ws-list__why">{{ $item['why'] }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
                <p class="ix-ws-block__more"><a href="{{ route('business.inbox', $team) }}">Open the inbox</a></p>
            </section>
        </div>

        <div class="ix-ws-pair">
            <section class="ix-ws-block" aria-labelledby="ws-proc-h" data-workspace-processes>
                <h2 class="ix-ws-block__h" id="ws-proc-h">Processes in progress</h2>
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
            </section>

            @if ($manages)
                <section class="ix-ws-block" aria-labelledby="ws-people-h" data-workspace-people>
                    <h2 class="ix-ws-block__h" id="ws-people-h">People</h2>
                    <div class="ix-roster">
                        @foreach ($people as $person)
                            <a href="{{ route('profile.show', ['id' => $person->id]) }}">
                                <x-ix.avatar :user="$person" />
                                <span>{{ $person->name }}</span>
                            </a>
                        @endforeach
                    </div>
                    <p class="ix-ws-block__more"><a href="{{ route('teams.show', $team) }}">Invite and manage people</a></p>
                </section>
            @endif
        </div>

        <section class="ix-ws-block ix-ws-act" aria-labelledby="ws-act-h" data-workspace-activity>
            <h2 class="ix-ws-block__h" id="ws-act-h">Business activity</h2>
            @if ($activity === [])
                <p class="ix-ws-block__none">Nothing has happened in the last {{ \App\Services\Workspace\CompanyActivity::DAYS }} days that you can see. Processes, appointments and notices about the company show here as they happen.</p>
            @else
                @include('business._activity-list', ['entries' => $activity])
            @endif
            <p class="ix-ws-block__more"><a href="{{ route('business.activity', $team) }}">All activity</a></p>
        </section>

        <section class="ix-ws-block ix-ws-eco" aria-labelledby="ws-eco-h" data-workspace-ecosystem>
            <h2 class="ix-ws-block__h" id="ws-eco-h">My Dot ecosystem</h2>
            @if ($ecosystem === [])
                <p class="ix-ws-block__none">{{ $company['can_manage'] ? 'The company has no Dot platform switched on yet.' : 'No Dot platform is open to you in this company yet.' }}</p>
            @else
                <div class="ix-ws-eco__groups">
                    @foreach ($ecosystem as $group)
                        <div class="ix-ws-eco__group">
                            <h3 class="ix-ws-eco__label">{{ $group['label'] }}</h3>
                            <ul>
                                @foreach ($group['platforms'] as $p)
                                    <li><a href="{{ route('platforms.show', $p['key']) }}">{{ $p['name'] }}</a> <span>{{ $p['tagline'] }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            @endif
            <p class="ix-ws-block__more">
                @if ($company['can_manage'])<a href="{{ route('onboarding.recommendations') }}">Platforms suited to your business</a>@endif
                <a href="{{ route('questions') }}">Ask other businesses</a>
            </p>
        </section>
    </div>
</x-app-layout>
