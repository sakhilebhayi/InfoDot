<x-app-layout title="Business packs review">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Business packs review</h1>
            <p class="ix-lede">Every pack is read and corrected here before anyone sees it. Check the prices are labelled as examples, nothing promises income, and the legal and tax notes are right.</p>
        </div>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif

    @foreach ([['Waiting for review', $waiting], ['Published', $published], ['Withdrawn', $withdrawn]] as [$heading, $rows])
        <section class="ix-panel ix-panel--clip" aria-labelledby="rv-{{ $loop->index }}">
            <div class="ix-panel__body"><h2 class="ix-h2" id="rv-{{ $loop->index }}">{{ $heading }} ({{ $rows->count() }})</h2></div>
            @if ($rows->isNotEmpty())
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Pack</th><th scope="col" class="num">Version</th><th scope="col">Last reviewed</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $pack)
                                <tr>
                                    <td class="title" data-label="Pack"><a class="title" href="{{ route('earn.review.edit', $pack) }}">{{ $pack->title }}</a></td>
                                    <td class="num" data-label="Version">{{ $pack->version }}</td>
                                    <td data-label="Last reviewed">{{ $pack->reviewed_at?->format('j M Y') ?? 'Never' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endforeach

    <section class="ix-panel" aria-labelledby="sug-h">
        <div class="ix-panel__body">
            <h2 class="ix-h2" id="sug-h">Suggestions from readers</h2>
            @forelse ($suggestions as $s)
                <article class="ix-gig__applicant">
                    <h3><a href="{{ route('earn.review.edit', $s->pack) }}">{{ $s->pack?->title }}</a></h3>
                    <p>{{ $s->suggestion }}</p>
                    <form method="post" action="{{ route('earn.review.suggestion', $s->id) }}" class="ix-actions">@csrf
                        <button class="ix-btn ix-btn--sm" name="status" value="used" type="submit">Used it</button>
                        <button class="ix-btn ix-btn--ghost ix-btn--sm" name="status" value="dismissed" type="submit">Dismiss</button>
                    </form>
                </article>
            @empty
                <p>No open suggestions.</p>
            @endforelse
        </div>
    </section>
</x-app-layout>
