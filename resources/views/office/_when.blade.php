{{-- Digital office: when an item is due, in words, unless the platform's own words already say it. Inline, it follows those words after a comma. --}}<?php
    $due = $item['due'] ?? null;
    $said = $due !== null && (str_contains((string) $item['what'], $due->format('j M')) || ($due->isToday() && str_contains(\Illuminate\Support\Str::lower((string) $item['what']), 'today')));
    $text = $due === null || $said ? null : ($item['overdue'] ? 'Overdue since '.$due->format('j M') : ($due->isToday() ? 'Due today' : 'Due '.$due->format('j M')));
    $late = $due !== null && ($item['overdue'] || $due->isToday());
?>@if ($text !== null){{ ($inline ?? false) ? ', ' : '' }}<span @class(['ix-office__late' => $late])>{{ ($inline ?? false) ? \Illuminate\Support\Str::lcfirst($text) : $text }}</span>@endif
