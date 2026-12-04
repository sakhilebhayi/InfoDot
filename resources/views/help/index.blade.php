<x-public-layout title="Help centre" band="HELP" crumb="Help centre" description="Step-by-step answers to common problems: signing in, your account, your company, platforms, payments and errors.">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Help centre</h1>
            <p class="ix-lede">Step-by-step answers to the problems people write to us about. Find yours here, and if it does not solve it, we are one click away.</p>
        </div>
        <a class="ix-btn ix-btn--primary" href="{{ route('contact') }}">Contact us</a>
    </div>

    <form class="ix-helpsearch" method="get" action="{{ route('help') }}" role="search">
        <label class="ix-label" for="help-q">Search the help centre</label>
        <div class="ix-helpsearch__row">
            <input class="ix-input" id="help-q" name="q" type="search" value="{{ $q }}" maxlength="80" placeholder="For example: password, invitation, upload, payment" autocomplete="off">
            <button class="ix-btn" type="submit">Search</button>
        </div>
    </form>

    @if ($q !== '')
        <p class="ix-hint" role="status">{{ $found }} {{ \Illuminate\Support\Str::plural('answer', $found) }} for “{{ $q }}”. <a href="{{ route('help') }}">Show all</a></p>
    @endif

    @forelse ($categories as $key => $label)
        @continue(! isset($grouped[$key]))
        <section class="ix-helpgroup" aria-labelledby="hc-{{ $key }}">
            <h2 id="hc-{{ $key }}" class="ix-h2">{{ $label }}</h2>
            <ul class="ix-helplist">
                @foreach ($grouped[$key] as $slug => $a)
                    <li><a href="{{ route('help.article', $slug) }}"><strong>{{ $a['title'] }}</strong><span>{{ $a['summary'] }}</span></a></li>
                @endforeach
            </ul>
        </section>
    @empty
    @endforelse

    @if ($found === 0)
        <div class="ix-empty">
            <h2 class="ix-h2">No answer matched “{{ $q }}”.</h2>
            <p>Try one or two simple words, such as “password” or “invite”. Or write to us and a person will help.</p>
            <p><a class="ix-btn ix-btn--primary" href="{{ route('contact') }}">Contact us</a> <a class="ix-btn" href="{{ route('help') }}">Show all answers</a></p>
        </div>
    @endif

    <p class="ix-hint">Is a platform not working? <a href="{{ route('status') }}">Check the platform status</a>.</p>
</x-public-layout>
