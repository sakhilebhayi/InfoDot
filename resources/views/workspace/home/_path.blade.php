{{-- The way to a first paid job: five library processes, each marked from what the business has really done. --}}
@if ($path !== [])
    <section class="ix-hs-p ix-hs-wide" aria-labelledby="hs-path-h" data-first-job>
        <h2 id="hs-path-h">Your way to the first paid job</h2>
        <ol class="ix-hs-path">
            @foreach ($path as $p)
                <li class="is-{{ $p['state'] }}">
                    <a href="{{ $p['url'] }}" @if ($p['state'] === 'now') aria-current="step" @endif>{{ $p['name'] }}</a>
                    <span>{{ $p['state'] === 'done' ? 'Done' : ($p['state'] === 'now' ? 'You are here. ' : '').($p['state'] === 'done' ? '' : $p['about']) }}</span>
                </li>
            @endforeach
        </ol>
    </section>
@endif
