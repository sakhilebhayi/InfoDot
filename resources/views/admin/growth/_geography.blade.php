        <section class="ix-panel ix-panel--clip" aria-label="Where businesses are registered">
            @if ($geography['rows'] === [])
                <p class="ix-hint ix-panel__body">No business has stated where it is registered yet.</p>
            @else
                <div class="ix-tablewrap">
                    <table class="ix-table ix-adm__table">
                        <thead><tr><th scope="col">Country</th><th scope="col" class="num">Businesses</th></tr></thead>
                        <tbody>
                            @foreach ($geography['rows'] as $row)
                                <tr><td class="title">{{ $row['country'] }}</td><td class="num">{{ number_format($row['businesses']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        <p class="ix-hint">{{ number_format($geography['unstated']) }} {{ $geography['unstated'] === 1 ? 'business has' : 'businesses have' }} not stated a country.</p>
