@props(['on', 'toast' => null])

<div x-data="{ shown: false, timeout: null }"
    x-init="@this.on('{{ $on }}', () => { clearTimeout(timeout); shown = true; timeout = setTimeout(() => { shown = false }, 2000); window.dispatchEvent(new CustomEvent('ix-toast', { detail: { label: 'Done', text: @js($toast ?? ($slot->isEmpty() ? 'Saved.' : trim(strip_tags((string) $slot)))), tone: 'ok' } })); })"
    x-show.transition.out.opacity.duration.1500ms="shown"
    x-transition:leave.opacity.duration.1500ms
    role="status"
    style="display: none; color: var(--ix-text-2);"
    {{ $attributes->merge(['class' => 'text-sm leading-6']) }}>
    {{ $slot->isEmpty() ? 'Saved.' : $slot }}
</div>
