@push('meta')
    @if ($refresh)<meta http-equiv="refresh" content="{{ $refresh }}">@endif
@endpush
<x-app-layout :title="$name.' payment'">
    <div class="ix-plat ix-plat--confirm" data-plan-return="{{ $waiting ? 'waiting' : $order->status }}">
        @if (! $waiting && $order->status === 'paid')
            <h1 class="ix-h1">{{ $name }} is paid for</h1>
            <p class="ix-lede">Dot.Finance confirmed the payment. {{ $name }} is open for {{ $team->name }} on the {{ $order->plan?->name }} plan.</p>
        @elseif ($result === 'failed')
            <h1 class="ix-h1">The payment did not go through</h1>
            <p class="ix-lede">Nothing was charged and nothing changed for {{ $team->name }}. You can try again from the {{ $name }} page.</p>
        @else
            <h1 class="ix-h1">Waiting for Dot.Finance to confirm the payment</h1>
            <p class="ix-lede">{{ $name }} opens as soon as Dot.Finance confirms it. This page checks again by itself. Paying again is not needed.</p>
        @endif
        <div class="ix-actions"><a href="{{ route('platforms.show', ['platform' => $order->platform_key]) }}" class="ix-btn ix-btn--ghost">Back to {{ $name }}</a></div>
    </div>
</x-app-layout>
