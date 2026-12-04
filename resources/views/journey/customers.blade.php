<x-app-layout title="Find customers">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Find customers and understand your income</h1>
            <p class="ix-lede">Five parts, with practical actions. A tick means InfoDot can see it was done; an action without a tick is for you to judge. Nothing here promises customers or income.</p>
        </div>
    </div>

    @foreach ($parts as $part)
        <section class="ix-panel ix-vgap" aria-labelledby="part-{{ $part['key'] }}" data-part="{{ $part['key'] }}">
            <div class="ix-panel__body">
                <h2 class="ix-h2" id="part-{{ $part['key'] }}">{{ $part['title'] }}</h2>
                <p class="ix-hint">{{ $part['intro'] }}</p>
                <ul class="ix-list">
                    @foreach ($part['items'] as $item)
                        <li @class(['is-done' => $item['done'] === true])>
                            <strong>{{ $item['title'] }}@if ($item['done'] === true) <span class="ix-sr"> (done)</span>@endif</strong>
                            <span class="ix-hint">{{ $item['detail'] }}</span>
                            @if ($item['done'] === true)<span class="ix-start__done">Done</span>@else<a class="ix-btn ix-btn--sm" href="{{ $item['url'] }}">{{ $item['action'] }}</a>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endforeach
</x-app-layout>
