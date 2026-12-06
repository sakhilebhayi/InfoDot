{{-- One business pack as a plate. Used by the packs page and, while no business has shared its model, by Copy a business that works. --}}
@php
    $steps = count($pack->lines('steps'));
    $free = $pack->budget_cents === 0;
@endphp
<li>
    <a class="ix-platecard" href="{{ route('earn.pack', $pack) }}">
        <span class="ix-platecard__top">
            <span>{{ \App\Models\BusinessPack::PLACES[$pack->place] ?? '' }}</span>
            <span class="ix-platecard__steps"><b>{{ $steps }}</b> steps</span>
        </span>
        <span class="ix-platecard__body"><strong>{{ $pack->title }}</strong><span>{{ $pack->offer }}</span></span>
        <span class="ix-platecard__facts">
            <span><em>Starts with</em>{{ \App\Models\BusinessPack::STARTS_WITH[$pack->starts_with] ?? $pack->starts_with }}</span>
            <span><em>Time</em><span><b>{{ $pack->hours_per_week }}</b> hours a week</span></span>
            <span @class(['is-free' => $free])><em>Money</em>{{ $free ? 'R0 extra to start' : $pack->budgetLabel() }}</span>
        </span>
        <span class="ix-platecard__open" aria-hidden="true">Open the route<span class="material-symbols-rounded">arrow_forward</span></span>
    </a>
</li>
