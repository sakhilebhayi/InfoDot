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
    @php($running = $version->stepsForLevel())
    @include('business.processes._about', ['version' => $version, 'part' => 'before'])
    <h2 class="ix-procsec">{{ count($running) }} {{ \Illuminate\Support\Str::plural('step', count($running)) }} <span class="ix-count">{{ \App\Support\Processes\ProcessShape::levelName($version->level) }}</span></h2>
    @include('business.processes._ledger', ['version' => $version, 'steps' => $running])
    <div class="ix-vgap">@include('business.processes._about', ['version' => $version, 'part' => 'after'])</div>
</x-app-layout>
