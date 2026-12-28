{{-- The written sections of a process version, in two parts like the editor and the procedure document: `before` the steps (what it is
     for and what to have in place) and `after` them (what done looks like, what to measure, mistakes and the platforms that help).
     Empty sections are left out. --}}
@php
    $shape = \App\Support\Processes\ProcessShape::class;
    $after = ['expected_outcome', 'completion_criteria', 'measures', 'common_mistakes', ...$shape::EXTRA_SECTIONS];
    $filled = collect($shape::SECTIONS)->filter(fn ($s, $field) => filled($version->getAttribute($field)) && in_array($field, $after, true) === ($part === 'after'));
    $platformNames = $shape::platformChoices();
    $platforms = $part === 'after' ? collect($version->platforms ?? [])->filter(fn ($k) => isset($platformNames[$k])) : collect();
    $indicators = $part === 'after' ? ($version->indicators ?? []) : [];
@endphp
@if ($filled->isNotEmpty() || $platforms->isNotEmpty())
    <dl class="ix-procabout">
        @foreach ($filled as $field => $s)
            <div><dt>{{ $s['label'] }}</dt><dd class="ix-procpre">{{ $version->getAttribute($field) }}</dd></div>
        @endforeach
        @if ($platforms->isNotEmpty())
            <div><dt>Dot platforms that help</dt><dd><ul class="ix-procplatforms">@foreach ($platforms as $key)<li class="ix-chip">{{ $platformNames[$key] }}</li>@endforeach</ul></dd></div>
        @endif
    </dl>
@endif
@if ($indicators !== [])
    <section class="ix-procind" aria-labelledby="ind-h">
        <h2 class="ix-procsec" id="ind-h">What to measure</h2>
        <div class="ix-tablewrap">
            <table class="ix-table">
                <thead><tr><th scope="col">Measure</th><th scope="col">In</th><th scope="col">How it is measured</th></tr></thead>
                <tbody>
                    @foreach ($indicators as $row)
                        <tr><td data-label="Measure">{{ $row['name'] }}</td><td class="muted" data-label="In">{{ $row['unit'] ?? '' }}</td><td class="muted" data-label="How it is measured">{{ $row['how'] ?? '' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
