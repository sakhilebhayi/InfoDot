<x-app-layout :title="$template->title">
    <a class="ix-back" href="{{ route('business.processes.templates', $team) }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>Templates</a>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $template->title }}</h1>
            <p class="ix-procstate">
                <span class="ix-chip">{{ $template->functionName() }}</span>
                <span class="ix-chip">{{ $template->maturityName() }}</span>
                <span>Template version {{ $template->version }}@if ($template->reviewed_at), checked {{ $template->reviewed_at->format('j M Y') }}@endif</span>
            </p>
            <p class="ix-lede">{{ $template->summary }}</p>
        </div>
        @if ($canUse)
            <form method="POST" action="{{ route('business.processes.template.use', [$team, $template]) }}" class="ix-actions">
                @csrf
                <button type="submit" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">content_copy</span>Use this template</button>
            </form>
        @endif
    </div>

    @include('business.processes._flash')

    <p class="ix-hint">
        @if ($canUse)
            Using it makes a draft process that belongs to {{ $team->name }}. Change the steps to match how you work, then it goes to the owner or an administrator for approval. Your copy and this template never change each other.
        @else
            The owner, an administrator or a manager of {{ $team->name }} can turn this template into one of its processes.
        @endif
    </p>

    <dl class="ix-procabout">
        @foreach (\App\Models\ProcessTemplate::SECTIONS as $field => $label)
            @continue($field === 'sources' || blank($template->getAttribute($field)))
            <div><dt>{{ $label }}</dt><dd class="ix-procpre">{{ $template->getAttribute($field) }}</dd></div>
        @endforeach
        <div><dt>Review it every</dt><dd>{{ $template->review_months }} months</dd></div>
    </dl>

    <h2 class="ix-procsec">{{ count($template->steps) }} {{ \Illuminate\Support\Str::plural('step', count($template->steps)) }}</h2>
    @include('business.processes._ledger', ['version' => $template])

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
</x-app-layout>
