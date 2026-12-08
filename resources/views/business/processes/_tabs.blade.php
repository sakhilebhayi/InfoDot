{{-- The places in the processes area: every process, the steps given to the reader, and the template library. --}}
<nav class="ix-filters ix-procnav" aria-label="Processes">
    <a class="ix-pill" href="{{ route('business.processes', $team) }}" @if ($here === 'all') aria-current="page" @endif>Processes</a>
    <a class="ix-pill" href="{{ route('business.processes.mine', $team) }}" @if ($here === 'mine') aria-current="page" @endif>My steps</a>
    <a class="ix-pill" href="{{ route('business.processes.templates', $team) }}" @if ($here === 'templates') aria-current="page" @endif>Templates</a>
</nav>
