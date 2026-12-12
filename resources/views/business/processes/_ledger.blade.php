{{-- A version's steps, read-only: the numbered ledger the run page also uses. `$steps` is the steps to show (a version shows those up to its
     level); `$showLevels` names each step's level, where a reader is choosing one. --}}
@php
    $steps ??= $version->steps;
    $showLevels ??= false;
@endphp
<ol class="ix-legs ix-proclegs">
    @foreach ($steps as $i => $s)
        <li class="ix-leg">
            <span class="ix-leg__no" aria-hidden="true"><span class="ix-leg__n">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span></span>
            <div class="ix-leg__body">
                <h3 class="ix-leg__t"><span class="ix-sr">Step {{ $i + 1 }}: </span>{{ $s['title'] }}</h3>
                @if (! empty($s['instructions']))<p class="ix-leg__line ix-procpre">{{ $s['instructions'] }}</p>@endif
                <p class="ix-procfacts">
                    <span>{{ ! empty($s['role']) ? ($roleNames[$s['role']] ?? $s['role']) : 'Anyone in the business' }}</span>
                    @if (isset($s['due_days']) && $s['due_days'] !== null)<span>{{ $s['due_days'] === 0 ? 'Due the day it starts' : 'Due '.$s['due_days'].' '.\Illuminate\Support\Str::plural('day', $s['due_days']).' after the start' }}</span>@endif
                    @if (! empty($s['needs']))<span>Have ready: {{ $s['needs'] }}</span>@endif
                    @if (! empty($s['tool']))<span>Done as {{ \App\Services\Processes\StepWork::record($s['tool_kind'] ?? null) }} in {{ app(\App\Services\Processes\StepWork::class)->label($s['tool']) }}</span>@endif
                    @if (! empty($s['approval']))<span class="ix-chip ix-chip--info">Approval by the owner or an administrator</span>@endif
                    @if ($showLevels)<span class="ix-chip">{{ \App\Support\Processes\ProcessShape::levelName($s['level'] ?? null) }}</span>@endif
                </p>
            </div>
        </li>
    @endforeach
</ol>
