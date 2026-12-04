<x-app-layout title="Business growth">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">How {{ $team->name }} is doing</h1>
            <p class="ix-lede">Only what InfoDot can count is shown here. Figures held by other Dot platforms are not estimated; each says how to see them.</p>
        </div>
    </div>

    @if ($recommendations !== [])
        <section class="ix-panel ix-vgap" aria-labelledby="rec-h" data-recommendations>
            <div class="ix-panel__body">
                <h2 class="ix-h2" id="rec-h">Worth doing next</h2>
                <ul class="ix-list">
                    @foreach ($recommendations as $r)
                        <li data-rec="{{ $r['key'] }}">
                            <strong>{{ $r['title'] }}</strong>
                            <span class="ix-hint">{{ $r['why'] }}</span>
                            <a class="ix-btn ix-btn--sm" href="{{ $r['url'] }}">{{ $r['action'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @else
        <p class="ix-alert" role="status" data-no-recommendations>Nothing needs your attention here right now.</p>
    @endif

    <section class="ix-panel ix-vgap" aria-labelledby="count-h" data-facts>
        <div class="ix-panel__body">
            <h2 class="ix-h2" id="count-h">What InfoDot can see</h2>
            <x-progress.bar label="Business page essentials" :value="$f['essentials']['done']" :max="$f['essentials']['total']" :value-text="$f['essentials']['done'].' of '.$f['essentials']['total'].' in'" size="sm" />
            <x-progress.bar label="Platforms switched on" :value="$f['platforms']" :max="max(1, $f['switchable'])" :value-text="$f['platforms'].' of '.$f['switchable'].' you could switch on'" size="sm" />
            <dl class="ix-facts">
                <div><dt>People in the business</dt><dd>{{ $f['people'] }}{{ $f['pending_invites'] > 0 ? ', plus '.$f['pending_invites'].' invited' : '' }}</dd></div>
                <div><dt>Enquiries received</dt><dd>{{ $f['enquiries']['total'] }} ({{ $f['enquiries']['last_30_days'] }} in the last 30 days)</dd></div>
                <div><dt>Enquiries replied to</dt><dd>{{ $f['enquiries']['answered'] }}</dd></div>
                <div><dt>Waiting for a first reply</dt><dd>{{ $f['enquiries']['waiting'] }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="ix-panel ix-vgap" aria-labelledby="other-h" data-not-here>
        <div class="ix-panel__body">
            <h2 class="ix-h2" id="other-h">Not shown here</h2>
            <p>Tasks, project progress, sales, revenue and financial activity live in other Dot platforms, and InfoDot does not read them yet, so no figure is shown rather than a guess. Switch on the platform that holds them and look there: <a href="{{ route('onboarding.recommendations') }}">platforms that fit</a>.</p>
            <p><a href="{{ route('journey.customers') }}">Customer guide: find customers and understand your income</a></p>
        </div>
    </section>
</x-app-layout>
