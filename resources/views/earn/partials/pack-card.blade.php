{{-- One business pack as a card. Used by the packs page and, while no business has shared its model, by Copy a business that works. --}}
<li>
    <a class="ix-platecard" href="{{ route('earn.pack', $pack) }}">
        <span class="ix-platecard__top"><span>{{ \App\Models\BusinessPack::PLACES[$pack->place] ?? '' }}</span><span>{{ count($pack->lines('steps')) }} steps</span></span>
        <span class="ix-platecard__body"><strong>{{ $pack->title }}</strong><span>{{ $pack->offer }}</span></span>
        <span class="ix-platecard__foot"><span>Starts with {{ strtolower(\App\Models\BusinessPack::STARTS_WITH[$pack->starts_with] ?? $pack->starts_with) }}</span><span><b>{{ $pack->hours_per_week }}</b> hours a week</span><span>{{ $pack->budget_cents === 0 ? 'R0 extra to start' : 'About '.\App\Models\Gig::money($pack->budget_cents) }}</span></span>
    </a>
</li>
