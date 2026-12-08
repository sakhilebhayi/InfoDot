<x-app-layout :title="'Process templates: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Start from a template</h1>
            <p class="ix-lede">Each template is written from the InfoDot knowledge library and checked by a moderator before it appears here. Using one gives {{ $team->name }} its own draft copy to change and approve.</p>
        </div>
    </div>

    @include('business.processes._tabs', ['here' => 'templates'])
    @include('business.processes._flash')

    @if ($total === 0)
        <div class="ix-empty ix-vgap">
            <h2>No templates yet</h2>
            <p>The first templates are being reviewed. Until they arrive, you can write a process yourself or start one from a solution in the knowledge library.</p>
        </div>
    @else
        <div class="ix-proctpl__filters">
            <nav class="ix-filters" aria-label="Area of the business">
                <a class="ix-pill" href="{{ route('business.processes.templates', [$team, 'stage' => $stage]) }}" @if ($area === null) aria-current="page" @endif>Every area</a>
                @foreach ($areas as $key => $label)
                    <a class="ix-pill" href="{{ route('business.processes.templates', [$team, 'area' => $key, 'stage' => $stage]) }}" @if ($area === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <nav class="ix-filters" aria-label="Stage of the business">
                <a class="ix-pill" href="{{ route('business.processes.templates', [$team, 'area' => $area]) }}" @if ($stage === null) aria-current="page" @endif>Any stage</a>
                @foreach ($stages as $key => $label)
                    <a class="ix-pill" href="{{ route('business.processes.templates', [$team, 'area' => $area, 'stage' => $key]) }}" @if ($stage === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </div>

        @if (! $filtered && $startHere->isNotEmpty())
            <section class="ix-vgap" aria-labelledby="start-h">
                <h2 class="ix-procsec" id="start-h">Where most businesses start</h2>
                <ul class="ix-proctpl__start">
                    @foreach ($startHere as $t)
                        <li>
                            <a class="ix-proctpl__card" href="{{ route('business.processes.template', [$team, $t]) }}">
                                <span class="ix-proctpl__area">{{ $t->functionName() }}</span>
                                <span class="ix-proctpl__name">{{ $t->title }}</span>
                                <span class="ix-proctpl__sum">{{ $t->summary }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="ix-vgap" aria-labelledby="all-h">
            <h2 class="ix-procsec" id="all-h">{{ $filtered ? 'Matching templates' : 'Every template' }} <span class="ix-count">{{ $shown->count() }}</span></h2>
            @if ($shown->isEmpty())
                <p class="ix-hint">No template matches both choices. <a href="{{ route('business.processes.templates', $team) }}">Show every template</a>.</p>
            @else
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Template</th><th scope="col">Area</th><th scope="col">Stage</th><th scope="col" class="num">Steps</th></tr></thead>
                        <tbody>
                            @foreach ($shown as $t)
                                <tr>
                                    <td data-label="Template"><a class="title" href="{{ route('business.processes.template', [$team, $t]) }}">{{ $t->title }}</a></td>
                                    <td class="muted" data-label="Area">{{ $t->functionName() }}</td>
                                    <td class="muted" data-label="Stage">{{ $t->maturityName() }}</td>
                                    <td class="num" data-label="Steps">{{ count($t->steps) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</x-app-layout>
