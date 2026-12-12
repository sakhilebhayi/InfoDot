@use('App\Services\Platforms\CompanyCatalogue')
@php
    $key = $row['key'];
    $name = $row['name'];
    $every = $chosen->interval === 'year' ? 'year' : 'month';
@endphp
<x-app-layout :title="'Buy '.$name">
    <div class="ix-plat ix-plat--confirm">
        <h1 class="ix-h1">Buy the {{ $chosen->name }} plan of {{ $name }} for {{ $team->name }}?</h1>
        <p class="ix-lede">This is what happens when you confirm. Nothing is charged until you pay on the next page.</p>

        @if (! $open)
            <p class="ix-hint" data-plan-not-open><strong>Paid plans are not on sale yet.</strong> Nothing can be bought or charged here until InfoDot starts taking payments.</p>
        @endif

        <ul class="ix-plat__terms" data-confirm-terms>
            <li><strong>{{ CompanyCatalogue::priceOf($chosen) }}</strong>, charged now and then every {{ $every }} until you stop it.</li>
            <li>You pay on Paystack's page, through Dot.Finance. InfoDot never sees or keeps your card.</li>
            <li>{{ $name }} opens on the paid plan once Dot.Finance confirms the payment. That usually takes a minute.</li>
            <li>Dot.Finance issues a tax invoice for each payment. You can see payments and invoices in your company's billing.</li>
            <li>You can stop the plan at any time. It then stays open until the end of the time already paid, and nothing is deleted.</li>
        </ul>

        @if ($plans->count() > 1)
            <p class="ix-hint" data-buy-plans>
                Other plans:
                @foreach ($plans->where('id', '!=', $chosen->id) as $other)
                    <a href="{{ route('platforms.buy.confirm', ['platform' => $key, 'plan' => $other->slug]) }}">{{ $other->name }}, {{ CompanyCatalogue::priceOf($other) }}</a>@if (! $loop->last), @endif
                @endforeach
            </p>
        @endif

        <form method="POST" action="{{ route('platforms.buy', ['platform' => $key]) }}" class="ix-actions" data-platform-confirm="buy">
            @csrf
            <input type="hidden" name="company" value="{{ $team->uuid }}">
            <input type="hidden" name="plan" value="{{ $chosen->slug }}">
            @if ($open)
                <button type="submit" class="ix-btn ix-btn--primary">Go to payment</button>
            @endif
            <a href="{{ route('platforms.show', ['platform' => $key]) }}" class="ix-btn ix-btn--ghost">{{ $open ? 'Cancel' : 'Back' }}</a>
        </form>
    </div>
</x-app-layout>
