<x-public-layout title="Platform status" band="STATUS" crumb="Platform status" description="Whether each Dot platform is working right now, as set by InfoDot.">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Platform status</h1>
            <p class="ix-lede">Whether each platform is working right now, as InfoDot has it recorded. Checked {{ $checkedAt }} (South African time).</p>
        </div>
        <a class="ix-btn" href="{{ route('contact', ['about' => 'technical']) }}">Report a problem</a>
    </div>

    <ul class="ix-statuslist">
        @foreach ($platforms as $p)
            <li data-state="{{ $p['state'] }}">
                <span class="ix-statuslist__name">{{ $p['name'] }}</span>
                <span class="ix-statuslist__state">{{ $p['label'] }}</span>
                @if ($p['message'])<span class="ix-hint ix-statuslist__msg">{{ $p['message'] }}</span>@endif
            </li>
        @endforeach
    </ul>
    <p class="ix-hint">This page shows what InfoDot has set for each platform. It does not test them from outside. If something is not working for you and it says Working, <a href="{{ route('contact', ['about' => 'technical']) }}">tell us</a>.</p>
</x-public-layout>
