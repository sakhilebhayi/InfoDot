{{-- The two places in the processes area: every process, and the steps given to the reader. --}}
<nav class="ix-filters ix-procnav" aria-label="Processes">
    <a class="ix-pill" href="{{ route('business.processes', $team) }}" @if ($here === 'all') aria-current="page" @endif>Processes</a>
    <a class="ix-pill" href="{{ route('business.processes.mine', $team) }}" @if ($here === 'mine') aria-current="page" @endif>My steps</a>
</nav>
