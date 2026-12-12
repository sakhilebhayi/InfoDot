<x-app-layout>
    @php
        $first = \Illuminate\Support\Str::before(auth()->user()->name, ' ');
        $doneCount = collect($gettingStarted)->where('done', true)->count();
    @endphp

    <section class="ix-gate" aria-label="Your company">
        <div class="ix-gate__inner">
            <div class="ix-gate__who">
                <h1>{{ $team->name ?? 'Your workspace' }}</h1>
                <p>Welcome back, {{ $first }}.
                    @if ($role) You are {{ \Illuminate\Support\Str::lower($role) === 'owner' ? 'the owner' : 'an '.\Illuminate\Support\Str::lower($role) }}.@endif
                    {{ $memberCount }} {{ \Illuminate\Support\Str::plural('person', $memberCount) }} here.</p>
            </div>
            {{-- The gate's mark is the owner code itself, stencilled on the graphite the way it is painted on a container door. --}}
            @if (filled($team?->code))
                <p class="ix-gate__code"><span class="ix-sr">Owner code </span>{{ $team->code }}</p>
            @endif
        </div>
    </section>

    <div class="ix-home">
        @if (request()->boolean('verified'))
            <p class="ix-alert" role="status">Your email address is confirmed. You are in.</p>
        @endif
        @if (session('getting-started-status'))
            <p class="ix-alert" role="status">{{ session('getting-started-status') }}</p>
        @endif

        @if ($desk && session('status'))
            <p class="ix-alert" role="status">{{ session('status') }}</p>
        @endif
        @if ($desk)
            <x-journey.desk :desk="$desk" :team="$team" />
        @else
            <x-journey.panel :journey="$journey" />
        @endif

        {{-- R-62 phase 6: the company first. What it has, what it is missing, and where to go next. --}}
        <section class="ix-panel" aria-labelledby="co-h" data-company-summary data-ix-reveal>
            <div class="ix-panel__body">
                <h2 id="co-h" class="ix-h2">{{ $company ? $team->name : 'Set up your company' }}</h2>
                @if ($company === null)
                    <p>InfoDot is built around your company: its page, its people and its platforms. Set it up in a minute, or have us read your website.</p>
                    <p><a class="ix-btn ix-btn--primary" href="{{ route('onboarding.business') }}">Set up your company</a></p>
                @else
                    <p>
                        {{ $company['people'] }} {{ \Illuminate\Support\Str::plural('person', $company['people']) }} in the company.
                        @if ($company['platforms'] !== [])
                            Platforms: @foreach ($company['platforms'] as $p)<a href="{{ route('platforms.show', $p['key']) }}">{{ $p['name'] }}</a>{{ $loop->last ? '.' : ',' }} @endforeach
                        @endif
                        @if ($company['switched_on'] === 0 && $company['can_manage'])
                            <a href="{{ route('onboarding.recommendations') }}">Choose your first platforms</a>.
                        @endif
                    </p>
                    <p><a href="{{ route('business.processes', $team) }}">How the company does its work</a>: its processes, and <a href="{{ route('business.processes.mine', $team) }}">the steps given to you</a>.</p>
                    @if (app(\App\Services\Brains\AskFeature::class)->available() && \App\Services\Brains\Brains::servesCompany($team))
                        <p><a href="{{ route('business.ask', $team) }}">Ask about {{ $team->name }}</a>: questions about the business, answered from its own records, with what each answer rests on.</p>
                    @endif
                    <div class="ix-prog-pair" data-company-progress>
                        <x-progress.bar label="Company page essentials" :value="$company['essentials_total'] - count($company['missing'])" :max="$company['essentials_total']"
                            :value-text="($company['essentials_total'] - count($company['missing'])).' of '.$company['essentials_total'].' in'" size="sm" :tone="$company['missing'] === [] ? 'ok' : null" />
                        <x-progress.bar label="Platforms switched on" :value="$company['switched_on']" :max="$company['switchable']"
                            :value-text="$company['switched_on'].' of '.$company['switchable'].' you can switch on'" size="sm" />
                    </div>
                    @if ($company['missing'] !== [])
                        <p class="ix-hint">Still to add to the company page: {{ implode(', ', $company['missing']) }}. <a href="{{ route('business.edit', $team) }}">Edit the business page</a></p>
                    @endif
                @endif
            </div>
        </section>

        {{-- First steps (R-49): shown while something is left to do and the person has not put it away. Every row is
             read from the database when the page is drawn (App\Support\GettingStarted); nothing here is a saved tick. --}}
        @if ($gettingStarted !== [])
            <section class="ix-start" aria-labelledby="start-h" data-ix-reveal>
                <div class="ix-start__head">
                    <div>
                        <h2 id="start-h">Getting started</h2>
                        <p>{{ $doneCount }} of {{ count($gettingStarted) }} done. Each line opens the page where it is done.</p>
                    </div>
                    <form method="POST" action="{{ route('getting-started.dismiss') }}">
                        @csrf
                        <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Put this away</button>
                    </form>
                </div>
                <x-progress.bar label="Getting started" :value="$doneCount" :max="count($gettingStarted)" :show-value="false" size="sm" :live="true" class="ix-start__bar" />
                <ol class="ix-start__steps">
                    @foreach ($gettingStarted as $i => $step)
                        <li @class(['is-done' => $step['done']]) data-step="{{ $step['key'] }}">
                            <span class="ix-start__no" aria-hidden="true">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="ix-start__what"><strong>{{ $step['title'] }}</strong><span>{{ $step['note'] }}</span></span>
                            @if ($step['done'])
                                <span class="ix-start__done">Done</span>
                            @else
                                <a href="{{ $step['url'] }}" class="ix-btn ix-btn--sm">{{ $step['action'] }}</a>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        <div class="ix-fields">
            <section class="ix-fieldblock" aria-labelledby="needs" data-ix-reveal>
                <div class="ix-fieldblock__head">
                    <span class="ix-stencil-num ix-fieldblock__num">{{ str_pad((string) $unsolvedTotal, 2, '0', STR_PAD_LEFT) }}</span>
                    <h2 id="needs" class="ix-fieldblock__lbl">{{ $unsolvedTotal === 1 ? 'question is' : 'questions are' }} waiting for an answer</h2>
                </div>
                @if ($unsolved->isEmpty())
                    <p class="ix-fieldblock__none">Everything has been answered.</p>
                @else
                    <ul>
                        @foreach ($unsolved as $q)
                            <li>
                                <a href="{{ route('questions.view', ['qid' => $q->id]) }}">
                                    <span class="ix-ref">{{ \App\Support\Reference::for($q) }}</span>
                                    <span class="t">{{ $q->question }}</span>
                                    <span class="w">{{ $q->created_at->diffForHumans() }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div class="ix-fieldblock__foot">
                    <a href="{{ route('questions') }}" class="ix-fieldblock__more">Open Knowledge</a>
                    <span class="ix-logotile"><img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/brand/logo_white.png') }}" alt="InfoDot" width="96" height="40"></span>
                </div>
            </section>

            <div class="ix-doors">
                <livewire:platform-link platform="files" label="Files" icon="folder" variant="door" />
                <livewire:platform-link platform="docs" label="Documents" icon="description" variant="door" />
            </div>
        </div>

        <div class="ix-split" style="grid-template-columns:minmax(0,7fr) minmax(0,5fr);margin-top:28px">
            <section aria-labelledby="sols" data-ix-reveal>
                <div class="ix-pagehead" style="margin-bottom:12px">
                    <h2 id="sols" class="ix-h1" style="font-size:var(--dot-text-body-size)">Recent solutions</h2>
                    <a href="{{ route('solutions') }}" class="ix-btn ix-btn--sm ix-btn--ghost">All solutions</a>
                </div>
                @if ($solutions->isEmpty())
                    <div class="ix-empty ix-empty--slim"><p>No solutions yet. A solution is a procedure written as steps, so a problem is only solved once.</p><a href="{{ route('add') }}" class="ix-btn">Write the first solution</a></div>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table">
                            <thead><tr><th scope="col">Reference</th><th scope="col">Solution</th><th scope="col" class="num">Steps</th></tr></thead>
                            <tbody>
                            @foreach ($solutions as $s)
                                <tr>
                                    <td><span class="ix-ref">{{ \App\Support\Reference::for($s) }}</span></td>
                                    <td><a class="title" href="{{ route('solutions.view', ['id' => $s->id]) }}">{{ $s->solution_title }}</a></td>
                                    <td class="num">{{ $s->steps ?? 0 }}<span class="ix-narrow-only"> {{ \Illuminate\Support\Str::plural('step', (int) ($s->steps ?? 0)) }}</span></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section aria-labelledby="crew">
                <div class="ix-pagehead" style="margin-bottom:12px">
                    <h2 id="crew" class="ix-h1" style="font-size:var(--dot-text-body-size)">People</h2>
                    <a href="{{ route('people') }}" class="ix-btn ix-btn--sm ix-btn--ghost">Everyone</a>
                </div>
                <div class="ix-panel">
                    <div class="ix-roster">
                        @foreach ($people as $person)
                            <a href="{{ route('profile.show', ['id' => $person->id]) }}">
                                <x-ix.avatar :user="$person" />
                                <span>{{ $person->name }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
