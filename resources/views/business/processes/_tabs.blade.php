{{-- The places in the processes area: every process, the steps given to the reader, and the template library. --}}
<nav class="ix-filters ix-procnav" aria-label="Processes">
    <a class="ix-pill" href="{{ route('business.processes', $team) }}" @if ($here === 'all') aria-current="page" @endif>Processes</a>
    <a class="ix-pill" href="{{ route('business.processes.mine', $team) }}" @if ($here === 'mine') aria-current="page" @endif>My steps</a>
    <a class="ix-pill" href="{{ route('business.processes.templates', $team) }}" @if ($here === 'templates') aria-current="page" @endif>Templates</a>
    @if (app(\App\Services\Journey\InsightsFeature::class)->available() && auth()->user() && app(\App\Services\Processes\ProcessAccess::class)->drafts(auth()->user(), $team))
        <a class="ix-pill" href="{{ route('business.processes.insights', $team) }}" @if ($here === 'insights') aria-current="page" @endif>How they run</a>
    @endif
    @if (app(\App\Services\Journey\JourneyDeskFeature::class)->available())
        <a class="ix-pill" href="{{ route('business.journey.setup', $team) }}">Where we stand</a>
    @endif
    @if (app(\App\Services\Week\UsualWeekFeature::class)->available())
        <a class="ix-pill" href="{{ route('business.usual', $team) }}">The usual week</a>
    @endif
    @if (app(\App\Services\Decisions\DecisionsFeature::class)->available())
        <a class="ix-pill" href="{{ route('business.decisions', $team) }}">Decisions</a>
    @endif
    @if (auth()->user() && app(\App\Services\Departments\DepartmentPage::class)->listed(auth()->user(), $team))
        <a class="ix-pill" href="{{ route('business.departments', $team) }}" @if ($here === 'departments') aria-current="page" @endif>Departments</a>
    @endif
</nav>
