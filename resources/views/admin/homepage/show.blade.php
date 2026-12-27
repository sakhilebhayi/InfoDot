<x-app-layout title="Homepage">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Homepage</h1>
            <p class="ix-lede">Choose the homepage visitors see at infodot.co.za. Each picture is its first screen. The change shows straight away, and only this account can make it.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="ix-note" role="status"><p>{{ session('status') }}</p></div>
    @endif

    <form method="POST" action="{{ route('admin.homepage.update') }}" class="hv-switch"
        data-confirm="Change the homepage every visitor sees?" data-confirm-label="Show it">
        @csrf
        <fieldset class="hv-switch__set">
            <legend class="ix-sr">The homepages InfoDot has had, oldest first</legend>
            <ol class="hv-bays" role="list">
                @foreach ($versions as $key => $version)
                    @php($showing = $key === $current)
                    <li @class(['hv-bay', 'is-showing' => $showing])>
                        <label class="hv-bay__pick">
                            <input class="hv-bay__radio" type="radio" name="version" value="{{ $key }}" @checked($showing) required>
                            <span class="hv-bay__shot">
                                <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/home-'.$key.'-960.jpg') }}" width="960" height="600" alt="The first screen of {{ \Illuminate\Support\Str::lower($version['name']) }}" loading="lazy" decoding="async">
                                @if ($showing)<span class="hv-bay__now">Showing now</span>@endif
                                <span class="hv-bay__icon-tick material-symbols-rounded" aria-hidden="true">check_circle</span>
                            </span>
                            <span class="hv-bay__text">
                                <span class="hv-bay__plate" aria-hidden="true">{{ $loop->iteration }}</span>
                                <span class="hv-bay__name">{{ $version['name'] }}</span>
                                <span class="hv-bay__live">{{ $version['live'] === null ? 'New, not shown to visitors yet' : 'Live '.\Illuminate\Support\Str::lcfirst($version['live']) }}</span>
                                <span class="hv-bay__about">{{ $version['about'] }}</span>
                            </span>
                        </label>
                        <a class="hv-bay__look" href="{{ route('admin.homepage.preview', $key) }}" target="_blank" rel="noopener"><span class="material-symbols-rounded" aria-hidden="true">open_in_new</span>Look at the whole page<span class="ix-sr">: {{ \Illuminate\Support\Str::lower($version['name']) }}, opens in a new tab</span></a>
                    </li>
                @endforeach
            </ol>
        </fieldset>
        <div class="hv-switch__bar">
            <button type="submit" class="ix-btn ix-btn--primary">Show this homepage</button>
            <p class="hv-switch__hint">Pick a picture, then show it to visitors.</p>
        </div>
    </form>
</x-app-layout>
