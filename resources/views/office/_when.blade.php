{{-- Digital office: when an item is due, in words, unless the platform's own words already say it. Inline, it follows those words after a comma. --}}<?php
    $due = $item['due'] ?? null;
    $today = $due !== null && $due->isSameDay(\App\Support\Processes\Rhythm::today());
    $said = $due !== null && (str_contains((string) $item['what'], $due->format('j M')) || ($today && str_contains(\Illuminate\Support\Str::lower((string) $item['what']), 'today')));
    $text = $due === null || $said ? null : ($item['overdue'] ? 'Overdue since '.$due->format('j M') : ($today ? 'Due today' : 'Due '.$due->format('j M')));
    $late = $due !== null && ($item['overdue'] || $today);
?>@if ($text !== null){{ ($inline ?? false) ? ', ' : '' }}<span @class(['ix-office__late' => $late])>{{ ($inline ?? false) ? \Illuminate\Support\Str::lcfirst($text) : $text }}</span>@endif
