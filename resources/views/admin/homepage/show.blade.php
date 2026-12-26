<x-app-layout title="Homepage">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Homepage</h1>
            <p class="ix-lede">Choose the homepage visitors see at infodot.co.za. The change shows straight away. Only this account can make it.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="ix-note" role="status"><p>{{ session('status') }}</p></div>
    @endif

    <form method="POST" action="{{ route('admin.homepage.update') }}">
        @csrf
        <fieldset class="ix-choice">
            <legend class="ix-h2">Homepages</legend>
            @foreach ($versions as $key => $version)
                <label class="ix-choice__opt">
                    <input type="radio" name="version" value="{{ $key }}" @checked($key === $current) required>
                    <span>
                        <strong>{{ $version['name'] }}@if ($key === $current) <span class="ix-chip ix-chip--info">Showing now</span>@endif</strong>
                        <span class="ix-hint">Live {{ $version['live'] }}. {{ $version['about'] }}</span>
                        <a href="{{ route('admin.homepage.preview', $key) }}" target="_blank" rel="noopener">Look at {{ \Illuminate\Support\Str::lower($version['name']) }}<span class="ix-sr"> (opens in a new tab)</span></a>
                    </span>
                </label>
            @endforeach
        </fieldset>
        <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary">Show this homepage</button></div>
    </form>
</x-app-layout>
