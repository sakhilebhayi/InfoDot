{{-- One process template, readable by anyone (owner, 2026-12-15: the processes are found in search). Using it still happens inside a
     business. The ?level= choice is a view of the same page: the canonical address strips it. --}}
@php($shape = \App\Support\Processes\ProcessShape::class)
<x-public-layout :title="$template->title" band="PROCESSES" crumb="Business process templates" :description="\Illuminate\Support\Str::limit((string) $template->summary, 155)">
    <article class="ix-prose ix-prose--ledger pg-prose pl-page pl-one">
        <a class="ix-back" href="{{ route('process-library') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All process templates</a>
        <h1 class="ix-h1 pg-title">{{ $template->title }}</h1>
        <p class="ix-procstate">
            <span class="ix-chip">{{ $template->functionName() }}</span>
            <span class="ix-chip">{{ $template->stageName() }}</span>
            <span>Version {{ $template->version }}@if ($template->reviewed_at), checked {{ $template->reviewed_at->format('j M Y') }}@endif</span>
        </p>
        @if (filled($template->summary))
            <p class="ix-lede">{{ $template->summary }}</p>
        @endif

        <div class="pl-use">
            @auth
                @if ($team)
                    <p>Make it a process of {{ $team->name }}, with someone responsible for each step.</p>
                    <p><a class="ix-btn ix-btn--primary" href="{{ route('business.processes.template', [$team, $template, 'level' => $level]) }}">Use it in {{ $team->name }}</a></p>
                @else
                    <p>Add your business to make this one of its processes, with someone responsible for each step.</p>
                    <p><a class="ix-btn ix-btn--primary" href="{{ route('teams.create') }}">Add your business</a></p>
                @endif
            @else
                <p>Make it a process of your business, with someone responsible for each step and the work started in the right Dot tool.</p>
                <p><a class="ix-btn ix-btn--primary" href="{{ route('register', ['from' => 'processes']) }}">Create an account</a> <a class="ix-btn" href="{{ route('login') }}">Sign in</a></p>
            @endauth
        </div>

        <dl class="ix-procabout">
            @foreach (\App\Models\ProcessTemplate::SECTIONS as $field => $label)
                @continue($field === 'sources' || in_array($field, \App\Support\Processes\ProcessShape::EXTRA_SECTIONS, true) || blank($template->getAttribute($field)))
                <div><dt>{{ $label }}</dt><dd class="ix-procpre">{{ $template->getAttribute($field) }}</dd></div>
            @endforeach
            <div><dt>Review it every</dt><dd>{{ $template->review_months }} months</dd></div>
        </dl>

        @if (! empty($template->indicators))
            <section class="ix-procind" aria-labelledby="ind-h">
                <h2 class="ix-procsec" id="ind-h">What to measure</h2>
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Measure</th><th scope="col">In</th><th scope="col">How it is measured</th></tr></thead>
                        <tbody>
                            @foreach ($template->indicators as $row)
                                <tr><td data-label="Measure">{{ $row['name'] }}</td><td class="muted" data-label="In">{{ $row['unit'] ?? '' }}</td><td class="muted" data-label="How it is measured">{{ $row['how'] ?? '' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section aria-labelledby="steps-h">
            <h2 class="ix-procsec" id="steps-h">{{ count($steps) }} {{ \Illuminate\Support\Str::plural('step', count($steps)) }} at the {{ $shape::levelName($level) }} level</h2>
            <nav class="ix-filters" aria-label="Level">
                @foreach ($shape::LEVELS as $key => $l)
                    <a class="ix-pill" href="{{ route('process-library.show', [$template, 'level' => $key]) }}#steps-h" @if ($level === $key) aria-current="page" @endif>{{ $l['name'] }} <span class="ix-count">{{ count($template->stepsForLevel($key)) }}</span></a>
                @endforeach
            </nav>
            <p class="ix-hint">{{ $shape::LEVELS[$level]['about'] }}</p>
            @include('business.processes._ledger', ['version' => $template, 'steps' => $steps, 'showLevels' => true])
        </section>

        @include('business.processes._extra-sections')

        @include('knowledge._about-process', ['linked' => $linked])

        @if (count($template->sourceLinks()) > 0)
            <section class="ix-vgap" aria-labelledby="sources-h">
                <h2 class="ix-procsec" id="sources-h">Sources</h2>
                <p class="ix-hint">Rules, fees and deadlines change. Check the source before you rely on a figure.</p>
                <ul class="ix-proctpl__sources">
                    @foreach ($template->sourceLinks() as $source)
                        <li>
                            @if ($source['url'])
                                <a href="{{ $source['url'] }}" rel="noopener noreferrer" target="_blank">{{ $source['name'] }}</a>
                            @else
                                {{ $source['name'] }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($related->isNotEmpty())
            <section class="pl-stage" aria-labelledby="related-h">
                <h2 id="related-h">More processes for the {{ $template->stageName() }} stage</h2>
                <ol class="pl-list" role="list">
                    @foreach ($related as $other)
                        <li><a class="pl-list__title" href="{{ route('process-library.show', $other) }}">{{ $other->title }}</a><span class="pl-list__area">{{ $other->functionName() }}</span></li>
                    @endforeach
                </ol>
            </section>
        @endif
    </article>
</x-public-layout>
