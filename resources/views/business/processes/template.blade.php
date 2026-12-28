<x-app-layout :title="$template->title">
    <a class="ix-back" href="{{ route('business.processes.templates', $team) }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>Templates</a>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $template->title }}</h1>
            <p class="ix-procstate">
                <span class="ix-chip">{{ $template->functionName() }}</span>
                <span class="ix-chip">{{ $template->stageName() }}</span>
                <span>Template version {{ $template->version }}@if ($template->reviewed_at), checked {{ $template->reviewed_at->format('j M Y') }}@endif</span>
            </p>
            <p class="ix-lede">{{ $template->summary }}</p>
        </div>
        @if ($canUse)
            <form method="POST" action="{{ route('business.processes.template.use', [$team, $template]) }}" class="ix-actions">
                @csrf
                <input type="hidden" name="level" value="{{ $level }}">
                <button type="submit" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">content_copy</span>Use this template</button>
            </form>
        @endif
    </div>

    @include('business.processes._flash')

    <p class="ix-hint">
        @if ($canUse)
            Using it makes a draft process that belongs to {{ $team->name }}, at the {{ \App\Support\Processes\ProcessShape::levelName($level) }} level (choose another level beside the steps). Change the steps to match how you work, then it goes to the owner or an administrator for approval. Your copy and this template never change each other.
        @else
            The owner, an administrator or a manager of {{ $team->name }} can turn this template into one of its processes.
        @endif
    </p>

    <dl class="ix-procabout">
        @foreach (\App\Models\ProcessTemplate::SECTIONS as $field => $label)
            @continue($field === 'sources' || in_array($field, \App\Support\Processes\ProcessShape::EXTRA_SECTIONS, true) || blank($template->getAttribute($field)))
            <div><dt>{{ $label }}</dt><dd class="ix-procpre">{{ $template->getAttribute($field) }}</dd></div>
        @endforeach
        @php($platformNames = \App\Support\Processes\ProcessShape::platformChoices())
        @if (collect($template->platforms ?? [])->contains(fn ($k) => isset($platformNames[$k])))
            <div><dt>Dot platforms that help</dt><dd><ul class="ix-procplatforms">@foreach ($template->platforms as $key)@isset($platformNames[$key])<li class="ix-chip">{{ $platformNames[$key] }}</li>@endisset @endforeach</ul></dd></div>
        @endif
        <div><dt>Review it every</dt><dd>{{ $template->review_months }} months</dd></div>
    </dl>

    @if (! empty($template->indicators))
        <section class="ix-procind" aria-labelledby="ind-h">
            <h2 class="ix-procsec" id="ind-h">What to measure</h2>
            <div class="ix-tablewrap" tabindex="0" role="region" aria-labelledby="ind-h">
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
        <h2 class="ix-procsec" id="steps-h">{{ count($steps) }} {{ \Illuminate\Support\Str::plural('step', count($steps)) }} at the {{ \App\Support\Processes\ProcessShape::levelName($level) }} level</h2>
        <nav class="ix-filters" aria-label="Level">
            @foreach (\App\Support\Processes\ProcessShape::LEVELS as $key => $l)
                <a class="ix-pill" href="{{ route('business.processes.template', [$team, $template, 'level' => $key]) }}#steps-h" @if ($level === $key) aria-current="page" @endif>{{ $l['name'] }} <span class="ix-count">{{ count($template->stepsForLevel($key)) }}</span></a>
            @endforeach
        </nav>
        <p class="ix-hint">{{ \App\Support\Processes\ProcessShape::LEVELS[$level]['about'] }} You can move to another level later; it becomes a new version for approval.</p>
        @include('business.processes._ledger', ['version' => $template, 'steps' => $steps, 'showLevels' => true])
    </section>

    @include('business.processes._extra-sections')

    @if ($aims !== [])
        <section class="ix-vgap" aria-labelledby="aims-h" data-aims>
            <h2 class="ix-procsec" id="aims-h">Goals this helps with</h2>
            <p class="ix-hint">Set one, and the processes that help you reach it come first for {{ $team->name }}.</p>
            <ul class="ix-ws-list">
                @foreach ($aims as $key => $aim)
                    <li><a class="ix-ws-list__name" href="{{ route('business.goals.create', [$team, 'starter' => $key]) }}">{{ $aim }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @include('knowledge._about-process', ['linked' => $linked])

    <section class="ix-vgap" aria-labelledby="sources-h">
        <h2 class="ix-procsec" id="sources-h">Sources</h2>
        @if (app(\App\Services\Journey\JourneyFit::class)->on())
            <x-guidance.note :template="$template" />
        @else
            <p class="ix-hint">Rules, fees and deadlines change. Check the source before you rely on a figure.</p>
        @endif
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
</x-app-layout>
