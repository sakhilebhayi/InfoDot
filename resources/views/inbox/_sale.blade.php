{{-- Business Operating System R7, behind its switch: where this possible sale stands. The customer never sees it. --}}
@php
    $E = \App\Models\Enquiry::class;
    $sale = old('stage', $enquiry->sale_stage);
@endphp
<section class="ix-biz__card" aria-labelledby="sale-h">
    <h2 id="sale-h">Sale</h2>
    @if ($enquiry->lead_cleared_at)
        <p class="ix-trust__line">{{ $E::SALE_STAGES[$enquiry->sale_stage] ?? 'Not a sale' }}{{ $enquiry->sale_value !== null ? ', '.\App\Services\Enquiries\SalesPipeline::rand($enquiry->sale_value) : '' }}</p>
    @elseif ($enquiry->sale_stage === null && $sale === null)
        <p class="ix-trust__line">Not in your sales list.</p>
        <form method="post" action="{{ route('business.inbox.sale', [$team, $enquiry]) }}" class="ix-vgap">
            @csrf
            <input type="hidden" name="stage" value="new">
            <button type="submit" class="ix-btn ix-btn--sm">Add to sales</button>
        </form>
    @else
        <form method="post" action="{{ route('business.inbox.sale', [$team, $enquiry]) }}" class="ix-form ix-saleform">
            @csrf
            <div class="ix-field">
                <label class="ix-label" for="stage">Stage</label>
                <select class="ix-select" id="stage" name="stage">
                    @foreach ($E::SALE_STAGES as $value => $label)<option value="{{ $value }}" @selected($sale === $value)>{{ $label }}</option>@endforeach
                    @unless ($enquiry->isByHand())<option value="" @selected($sale === '')>Not a sale</option>@endunless
                </select>
            </div>
            <div class="ix-field ix-saleform__lost">
                <label class="ix-label" for="reason">Why it was lost</label>
                <select class="ix-select" id="reason" name="reason">
                    <option value="">Choose a reason</option>
                    @foreach ($E::SALE_LOST_REASONS as $value => $label)<option value="{{ $value }}" @selected(old('reason', $enquiry->sale_lost_reason) === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            @include('inbox._sale-figures', ['value' => $enquiry->sale_value, 'month' => $enquiry->sale_month?->format('Y-m'), 'way' => $enquiry->brought_by_run_id])
            <button type="submit" class="ix-btn">Save sale</button>
        </form>
        @unless ($enquiry->isByHand())<p class="ix-hint">The customer does not see this.</p>@endunless
    @endif
</section>
