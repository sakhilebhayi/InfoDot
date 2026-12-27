{{-- One title, one description, the two ways in, one photograph and one real next step (owner, 2026-12-27: add imagery, declutter). The visitor
     sees six slides that change by themselves, or picks a theme and stays on it. The choice is a set of radio buttons, so it works without a script; titles, descriptions
     and steps each share one cell, so nothing moves when it changes. A signed-in person gets the same greeting as on the office page. --}}
@if ($first)
    @include('partials.home-hero')
@else
    @php
        $situations = \App\Support\NextSteps::get();
        // Without a published library there is nothing to choose, so the first title stands alone.
        $titles = $situations !== [] ? collect($situations)->keyBy('key')->all() : array_slice((array) config('homepage.next_steps'), 0, 1);
        $photo = fn (string $file): string => \Illuminate\Support\Facades\Vite::asset('resources/img/pages/next-'.$file);
        // The width of each photograph's larger copy; the smaller is 800 for all.
        $widths = ['starting' => 1400, 'operations' => 1400, 'growth' => 1400, 'knowledge' => 800, 'team' => 1297, 'opportunities' => 1400];
    @endphp
    <section @class(['nx', 'nx--one' => $situations === []]) id="next" data-hq data-nx data-hp-track="{{ url('/home/track') }}" aria-labelledby="hero-title">
        <div class="nx__text">
            {{-- One heading: each theme has its own title in the same place, and only the chosen one is shown or read out. --}}
            <h1 id="hero-title" class="nx__title">
                @foreach ($titles as $key => $title)
                    <span data-nx-for="{{ $key }}">{{ $title['headline'] }}</span>
                @endforeach
            </h1>
            <p class="nx__lead">
                @foreach ($titles as $key => $title)
                    <span data-nx-for="{{ $key }}">{{ $title['description'] }}</span>
                @endforeach
            </p>
            <div class="nx__actions">
                @auth
                    <a href="{{ route('dashboard') }}" class="ix-btn nx-btn nx-btn--ink">Go to your Home</a>
                    <a href="{{ route('process-library') }}" class="ix-btn nx-btn nx-btn--line">Browse the processes</a>
                @else
                    <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn nx-btn nx-btn--ink" data-nx-join>Create your account</a>
                    <a href="{{ route('login') }}" class="ix-btn nx-btn nx-btn--line">Sign in</a>
                @endauth
            </div>
            <p class="nx__calm">InfoDot gives you step-by-step business processes, researched answers and connected tools.</p>
        </div>

        {{-- Only the chosen photograph is drawn; the script fetches the others once the page has loaded. --}}
        <div class="nx__media" aria-hidden="true">
            @foreach ($titles as $key => $title)
                <picture data-nx-photo="{{ $key }}">
                    <source type="image/webp" srcset="{{ $widths[$key] > 800 ? $photo($key.'-800.webp').' 800w, ' : '' }}{{ $photo($key.'-'.$widths[$key].'.webp') }} {{ $widths[$key] }}w" sizes="(max-width: 900px) 100vw, 48vw">
                    <img src="{{ $photo($key.'-800.jpg') }}" alt="" width="800" height="686" decoding="async" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                </picture>
            @endforeach
        </div>

        {{-- The slides change and the photographs drift by themselves, so both can be stopped (WCAG 2.2.2). A checkbox, so it works without a script. --}}
        <label class="nx-still">
            <input type="checkbox" name="nx-still" autocomplete="off" aria-label="Pause the slides">
            <svg class="nx-still__stop" viewBox="0 0 14 14" aria-hidden="true"><path d="M2 1h3.5v12H2zM8.5 1H12v12H8.5z"/></svg>
            <svg class="nx-still__play" viewBox="0 0 14 14" aria-hidden="true"><path d="M3 1l10 6-10 6z"/></svg>
        </label>

        @if ($situations !== [])
            <fieldset class="nx-where">
                <legend>What are you working on?</legend>
                <div class="nx-where__row">
                    @foreach ($situations as $s)
                        <label class="nx-where__one">
                            <input type="radio" name="nx-where" value="{{ $s['key'] }}" data-stage="{{ $s['stage'] }}" @checked($loop->first)>
                            <span>{{ $s['says'] }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="nx-next">
                @foreach ($situations as $s)
                    <a class="nx-next__one" data-nx-for="{{ $s['key'] }}" href="{{ route('process-library.show', $s['slug']) }}">
                        <span class="nx-next__say">Your next step</span>
                        <strong>{{ $s['first'] }}</strong>
                        <span class="nx-next__all">See all {{ $s['total'] }} steps</span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
@endif
