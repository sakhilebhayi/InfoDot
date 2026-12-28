{{-- What a way of finding customers has on top of a process (customer acquisition C1), after the steps it belongs to. --}}
@php
    $extra = collect(\App\Support\Processes\ProcessShape::EXTRA_SECTIONS)->filter(fn (string $field): bool => filled($template->getAttribute($field)));
@endphp
@if ($extra->isNotEmpty())
    <section class="ix-vgap" aria-labelledby="extra-h">
        <h2 class="ix-procsec" id="extra-h">Putting it into practice</h2>
        <dl class="ix-procabout">
            @foreach ($extra as $field)
                <div><dt>{{ \App\Models\ProcessTemplate::SECTIONS[$field] }}</dt><dd class="ix-procpre">{{ $template->getAttribute($field) }}</dd></div>
            @endforeach
        </dl>
    </section>
@endif
