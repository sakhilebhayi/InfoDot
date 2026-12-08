<x-app-layout :title="$process->name.', version '.$version->number">
    <a class="ix-back" href="{{ route('business.processes.show', [$team, $process]) }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>{{ $process->name }}</a>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $version->name }}, version {{ $version->number }}</h1>
            <p class="ix-procstate">
                @if ($version->id === $process->current_version_id)<span class="ix-chip ix-chip--done">In use</span>@else<span class="ix-chip">Replaced by a later version</span>@endif
                <span>Written by {{ $version->drafter?->name ?? 'someone who has left' }}</span>
                <span>Approved {{ $version->approved_at?->format('j M Y') }}@if ($version->approver) by {{ $version->approver->name }}@endif</span>
            </p>
            @if ($version->change_summary)<p class="ix-lede">What changed: {{ $version->change_summary }}</p>@endif
        </div>
    </div>
    @if ($version->purpose || $version->trigger || $version->expected_outcome || $version->measures)
        <dl class="ix-procabout">
            @if ($version->purpose)<div><dt>What it is for</dt><dd class="ix-procpre">{{ $version->purpose }}</dd></div>@endif
            @if ($version->trigger)<div><dt>When it starts</dt><dd>{{ $version->trigger }}</dd></div>@endif
            @if ($version->expected_outcome)<div><dt>What done looks like</dt><dd class="ix-procpre">{{ $version->expected_outcome }}</dd></div>@endif
            @if ($version->measures)<div><dt>How you check it went well</dt><dd class="ix-procpre">{{ $version->measures }}</dd></div>@endif
        </dl>
    @endif
    <h2 class="ix-procsec">{{ count($version->steps) }} {{ \Illuminate\Support\Str::plural('step', count($version->steps)) }}</h2>
    @include('business.processes._ledger', ['version' => $version])
</x-app-layout>
