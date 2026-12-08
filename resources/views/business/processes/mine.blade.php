<x-app-layout :title="'My steps: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Steps given to you</h1>
            <p class="ix-lede">Every open step in {{ $team->name }}’s processes that is yours to do, the most urgent first.</p>
        </div>
    </div>

    @include('business.processes._tabs', ['here' => 'mine'])

    @if ($steps->isEmpty())
        <div class="ix-empty ix-vgap">
            <h2>Nothing waiting for you</h2>
            <p>When someone starts a run and gives you a step, it appears here and you get a notice.</p>
        </div>
    @else
        <div class="ix-tablewrap ix-vgap">
            <table class="ix-table">
                <thead><tr><th scope="col">Step</th><th scope="col">Process</th><th scope="col">Due</th></tr></thead>
                <tbody>
                    @foreach ($steps as $step)
                        <tr>
                            <td><a class="title" href="{{ route('business.processes.run', [$team, $step->run]) }}#step-{{ $step->position }}">{{ $step->title }}</a>@if ($step->run->label)<p class="sub">{{ $step->run->label }}</p>@endif</td>
                            <td class="muted">{{ $step->run->process->name }}</td>
                            <td>
                                @if ($step->isOverdue())<span class="ix-chip ix-chip--open">Overdue since {{ $step->due_on->format('j M') }}</span>
                                @elseif ($step->due_on)<span class="muted">{{ $step->due_on->format('j M Y') }}</span>
                                @else<span class="muted">No date</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
