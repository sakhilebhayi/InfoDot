<x-app-layout title="Your enquiries">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Your enquiries</h1>
            <p class="ix-lede">What you have written to InfoDot, and what we answered. Only you can see this page.</p>
        </div>
        <a class="ix-btn ix-btn--primary" href="{{ route('contact') }}">Write a new message</a>
    </div>

    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif

    @if ($enquiries->isEmpty())
        <div class="ix-empty">
            <h2 class="ix-h2">Nothing here yet.</h2>
            <p>When you contact InfoDot while signed in, your message and our replies appear here. You can also look in the <a href="{{ route('help') }}">help centre</a>.</p>
        </div>
    @else
        <ul class="ix-helplist">
            @foreach ($enquiries as $e)
                <li>
                    <a href="{{ route('support.show', $e) }}">
                        <strong>{{ $e->title() }}</strong>
                        <span>{{ $e->reference }} · {{ $e->departmentLabel() }} · {{ $e->statusLabel() }} · {{ $e->created_at->timezone(config('app.display_timezone'))->format('j M Y') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $enquiries->links() }}
    @endif
</x-app-layout>
