{{-- Digital office: the platform's official mark, or the InfoDot plate for InfoDot's own work. Decorative: the name is always written beside it. --}}
@if ($logo)
    <img class="{{ $class }}" src="{{ \Illuminate\Support\Facades\Vite::asset($logo) }}" alt="" width="64" height="52" loading="lazy">
@else
    <span class="{{ $class }} ix-office__plate" aria-hidden="true">ID</span>
@endif
