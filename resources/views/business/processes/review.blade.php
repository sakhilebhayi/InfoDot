<x-app-layout title="Process templates review">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Process templates review</h1>
            <p class="ix-lede">No business sees a template until it is published here. Check every fact against its sources, that the steps can be followed as written, and that the Dot tools are named as places to keep the work, never as something that happens on its own.</p>
        </div>
    </div>
    @include('business.processes._flash')

    @foreach ($groups as $heading => $rows)
        <section class="ix-panel ix-panel--clip ix-vgap" aria-labelledby="tr-{{ $loop->index }}">
            <div class="ix-panel__body">
                <h2 class="ix-h2" id="tr-{{ $loop->index }}">{{ $heading }} ({{ $rows->count() }})</h2>
                @if ($loop->first && $rows->isNotEmpty())
                    <form method="post" action="{{ route('process-templates.review.publish-all') }}" class="ix-vgap"
                        data-confirm="Publish all {{ $rows->count() }} waiting templates? Every business will see them. {{ auth()->user()->isOfficialAccount() ? 'Templates without a source address stay here.' : 'Templates you drafted, or without a source address, stay here.' }}" data-confirm-label="Publish all">
                        @csrf
                        @foreach ($rows as $t)<input type="hidden" name="ids[]" value="{{ $t->id }}">@endforeach
                        <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit"><span class="material-symbols-rounded" aria-hidden="true">done_all</span>Publish all {{ $rows->count() }} waiting</button></div>
                    </form>
                @endif
            </div>
            @if ($rows->isNotEmpty())
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Template</th><th scope="col">Area</th><th scope="col">Journey level</th><th scope="col" class="num">Version</th><th scope="col">Last reviewed</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $t)
                                <tr>
                                    <td data-label="Template"><a class="title" href="{{ route('process-templates.review.edit', $t) }}">{{ $t->title }}</a></td>
                                    <td class="muted" data-label="Area">{{ $t->functionName() }}</td>
                                    <td class="muted" data-label="Journey level">{{ $t->journeyLevelName() ?? 'Not set' }}</td>
                                    <td class="num" data-label="Version">{{ $t->version }}</td>
                                    <td class="muted" data-label="Last reviewed">{{ $t->reviewed_at?->format('j M Y') ?? 'Never' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endforeach
</x-app-layout>
