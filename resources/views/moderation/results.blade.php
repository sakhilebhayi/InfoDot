<x-app-layout>
    @include('livewire.moderation._tabs', ['current' => 'results'])
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Did it work?</h1>
            <p class="ix-lede">What businesses said after using a guide or a process, the ones that worked least often first. Something is listed once {{ $least }} different businesses have answered about it. No business, person or written answer is shown.</p>
        </div>
    </div>
    @if ($lines->isEmpty())
        <section class="ix-empty">
            <h2>Not enough answers yet</h2>
            <p>Nothing has answers from {{ $least }} businesses.</p>
        </section>
    @else
        <div class="ix-tablewrap" tabindex="0" role="region" aria-label="Results by guide and process">
            <table class="ix-table">
                <thead><tr><th scope="col">Guide or process</th><th scope="col">Kind</th><th scope="col" class="num">Businesses</th><th scope="col" class="num">Worked</th><th scope="col" class="num">Partly</th><th scope="col" class="num">Did not</th></tr></thead>
                <tbody>
                    @foreach ($lines as $l)
                        <tr><td><a class="title" href="{{ $l['url'] }}">{{ $l['title'] }}</a></td><td>{{ $l['kind'] }}</td><td class="num">{{ $l['businesses'] }}</td><td class="num">{{ $l['worked'] }}</td><td class="num">{{ $l['partly'] }}</td><td class="num">{{ $l['failed'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
