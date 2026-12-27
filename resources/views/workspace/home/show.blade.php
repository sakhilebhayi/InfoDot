@use('Illuminate\Support\Str')
@use('App\Services\Workspace\HomePanels')
@use('App\Services\Workspace\HomeStage')
{{--
    Guided onboarding G6: the homepage that changes with the business. One page, three views ($home['view']): starting from a skill, what to do
    next, and working with other people. The middle panel follows how the business works. Everything shown is something InfoDot holds.
--}}
<x-app-layout>
    @php
        $view = $home['view'];
        $first = Str::before(auth()->user()->name, ' ');
        $hour = (int) $now->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $attention = collect($office['attention']);
        $trayTone = $attention->where('overdue', true)->isNotEmpty() || $attention->where('priority', 'critical')->isNotEmpty() ? 'over' : ($attention->isNotEmpty() ? 'wait' : 'calm');
        $lines = $work['lines'];

        // Starting from a skill: the way to a first paid job leads, unless something is late, waiting or half done.
        $step = $view === HomeStage::SKILL ? collect($path)->firstWhere('state', 'now') : null;
        $lead = $continue ?? $lines->first();
        if ($step !== null && $continue === null && ($lead === null || $lead['group'] > 2)) {
            $lead = $lines->first(fn (array $l): bool => ($l['template'] ?? null)?->title === $step['title']);
        } else {
            $step = null;
        }
        // A business that never said what it already does is asked that first, not told to start at the very beginning.
        $ask = $unasked && ($lead === null || $lead['kind'] === 'journey');
        $lead = $ask ? null : $lead;
        $rest = $lead === null ? $lines : $lines->reject(fn (array $l): bool => $l['key'] === $lead['key'])->values();
        // The way to the first paid job shows its own steps, so the list beside it does not repeat them.
        $rest = $view === HomeStage::SKILL ? $rest->reject(fn (array $l): bool => $l['kind'] === 'journey' && isset(HomePanels::FIRST_JOB[$l['template']->slug ?? '']))->values() : $rest;
        $people = $view === HomeStage::PEOPLE;
    @endphp

    <div class="ix-yd ix-hs" data-home-stage="{{ $view }}">
        @if (request()->boolean('verified'))
            <p class="ix-alert" role="status">Your email address is confirmed. You are in.</p>
        @endif
        @if (session('status'))
            <p class="ix-alert" role="status">{{ session('status') }}</p>
        @endif
        @if ($home['notice'])
            @include('workspace.home._notice')
        @endif

        <header class="ix-hs-head">
            <div>
                <h1>{{ $team->name }}</h1>
                <p>{{ $greeting }}, {{ $first }}. {{ $now->format('l j F') }}.
                    @if ($people && $manages)
                        {{ $memberCount }} people{{ collect($staff)->whereNotNull('away')->isNotEmpty() ? ', '.collect($staff)->whereNotNull('away')->count().' on leave' : '' }}.
                    @elseif ($view === HomeStage::SKILL)
                        The goal now is one customer who pays you for what you can do.
                    @endif
                </p>
            </div>
            @if (filled($team->code))
                <p class="ix-hs-code"><span class="ix-sr">Owner code </span>{{ $team->code }}</p>
            @endif
        </header>

        @if ($review)
            @include('workspace._review', ['review' => $review])
        @endif

        @include('workspace.home._lead')

        @if ($attention->isNotEmpty())
            <div class="ix-hs-tray">@include('office._tray')</div>
        @endif

        @if ($view === HomeStage::SKILL)
            @include('workspace.home._path')
        @else
            @if ($crew)
                @include('workspace.home._people')
            @endif
            @include('workspace.home._days')
        @endif

        <div class="ix-hs-grid">
            @include('workspace.home._grow')
            @if ($view === HomeStage::SKILL)
                <section class="ix-hs-p" aria-labelledby="hs-later-h">
                    <h2 id="hs-later-h">Leave these for later</h2>
                    <p>A logo, a website and business software can wait until you have been paid. So can registering a company: one person may trade in their own name.</p>
                    <p>Check first if your trade needs a licence or registration before you may do the work, as electrical, gas and food work do.</p>
                    <a class="ix-hs-more" href="{{ route('business.processes', $team) }}">See every process</a>
                </section>
                <section class="ix-hs-p" aria-labelledby="hs-stuck-h">
                    <h2 id="hs-stuck-h">Stuck?</h2>
                    <p>Ask other business owners. Say what you tried and where it stopped.</p>
                    <a class="ix-hs-more" href="{{ route('seek') }}">Ask a question</a>
                </section>
            @else
                @include('workspace.home._office')
                @include('workspace._board')
            @endif
            @include('workspace._digest')
            @include('workspace._field')
        </div>

        <footer class="ix-hs-foot">
            @if ($manages)
                <details>
                    <summary>Choose another homepage</summary>
                    <form method="POST" action="{{ route('business.home.view', $team) }}">
                        @csrf
                        <fieldset>
                            <legend>What everyone who manages {{ $team->name }} sees first</legend>
                            <label><input type="radio" name="view" value="follow" @checked(! $home['chosen'])> Follow the business. Now: {{ Str::lcfirst(HomeStage::VIEWS[$home['stage']]) }}</label>
                            @foreach (HomeStage::VIEWS as $key => $label)
                                <label><input type="radio" name="view" value="{{ $key }}" @checked($home['chosen'] && $view === $key)> {{ $label }}</label>
                            @endforeach
                        </fieldset>
                        <button type="submit" class="ix-btn ix-btn--primary">Use this one</button>
                    </form>
                </details>
            @endif
            <a href="{{ route('dashboard', ['view' => HomeStage::OFFICE]) }}">Open the whole office</a>
        </footer>
    </div>
</x-app-layout>
