@props(['label', 'count'])
{{-- Guided onboarding G1: the name of one part of the list, with what it means said once. --}}
<h3 class="ix-jdesk__group">{{ \App\Services\Journey\JourneyFit::LABELS[$label] }} <span class="ix-count">{{ $count }}</span></h3>
<p class="ix-hint">{{ [
    'must' => 'The law requires it of a business like yours, or later work cannot start without it.',
    'should' => \App\Services\Journey\JourneyFit::rules()['default'],
    'optional' => 'These never hold you back.',
][$label] }}</p>
