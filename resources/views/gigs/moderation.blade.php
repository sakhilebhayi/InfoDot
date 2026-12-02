<x-app-layout title="Gig reviews">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Gig reviews</h1>
            <p class="ix-lede">Delivered work in dispute, where you decide how the held payment is shared, and reports about gigs. You cannot decide a gig you are part of.</p>
        </div>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    <section class="ix-panel" aria-labelledby="disp-h">
        <div class="ix-panel__body">
            <h2 class="ix-h2" id="disp-h">Open reviews</h2>
            @forelse ($disputes as $d)
                @php($gig = $d->gig)
                <article class="ix-gig__applicant">
                    <h3><a href="{{ route('gigs.show', $gig) }}">{{ $gig->title }}</a></h3>
                    <p class="ix-hint">{{ $gig->team?->name }}. Price {{ \App\Models\Gig::money($gig->price_cents) }}, fee {{ \App\Models\Gig::money($gig->fee_cents) }}. Opened by the {{ $d->opened_by_side }}.</p>
                    <p><b>Why:</b> {{ $d->reason }}</p>
                    <p><b>The other side:</b> {{ $d->reply ?? 'No answer yet.' }}</p>
                    @if ($gig->delivery_note)<p><b>Handed in:</b> {{ $gig->delivery_note }} @if ($gig->delivery_link)<a href="{{ $gig->delivery_link }}" rel="noopener noreferrer nofollow" target="_blank">Open the work</a>@endif</p>@endif
                    <form class="ix-form" method="post" action="{{ route('moderation.gigs.decide', $gig) }}">
                        @csrf
                        <div class="ix-field"><label class="ix-label" for="share-{{ $d->id }}">Pay the earner (rand, 0 to {{ $gig->price_cents / 100 }})</label>
                            <input class="ix-input" id="share-{{ $d->id }}" name="earner_share" type="number" min="0" max="{{ $gig->price_cents / 100 }}" step="0.01" required>
                            <p class="ix-hint">The rest of the price goes back to the business. If the earner gets nothing, the fee is refunded too.</p></div>
                        <div class="ix-field"><label class="ix-label" for="note-{{ $d->id }}">Reason, shown to both sides</label><textarea class="ix-textarea" id="note-{{ $d->id }}" name="note" rows="3" required></textarea></div>
                        <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Decide</button></div>
                    </form>
                </article>
            @empty
                <p>No open reviews.</p>
            @endforelse
        </div>
    </section>

    <section class="ix-panel" aria-labelledby="rep-h">
        <div class="ix-panel__body">
            <h2 class="ix-h2" id="rep-h">Reports</h2>
            @forelse ($reports as $r)
                <article class="ix-gig__applicant">
                    <h3>@if ($r->gig)<a href="{{ route('gigs.show', $r->gig) }}">{{ $r->gig->title }}</a>@endif</h3>
                    <p class="ix-hint">About {{ strtolower(\App\Models\GigReport::ABOUT[$r->about] ?? $r->about) }}, {{ $r->gig?->team?->name }}.</p>
                    <p>{{ $r->reason }}</p>
                    <form class="ix-form" method="post" action="{{ route('moderation.gigs.resolve', $r->id) }}">
                        @csrf
                        <div class="ix-field"><label class="ix-label" for="rnote-{{ $r->id }}">Note</label><input class="ix-input" id="rnote-{{ $r->id }}" name="note" maxlength="500" required></div>
                        <div class="ix-actions">
                            <button class="ix-btn ix-btn--sm" name="outcome" value="actioned" type="submit">Take the gig down</button>
                            <button class="ix-btn ix-btn--ghost ix-btn--sm" name="outcome" value="dismissed" type="submit">Dismiss</button>
                        </div>
                    </form>
                </article>
            @empty
                <p>No open reports.</p>
            @endforelse
        </div>
    </section>
</x-app-layout>
