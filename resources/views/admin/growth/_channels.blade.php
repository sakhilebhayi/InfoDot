        <section class="ix-panel ix-panel--clip" aria-label="How people arrived">
            @if ($channels['rows'] === [])
                <p class="ix-hint ix-panel__body">No arrivals have been recorded in this range yet.</p>
            @else
                <div class="ix-tablewrap">
                    <table class="ix-table ix-adm__table">
                        <thead><tr><th scope="col">Channel</th><th scope="col" class="num">People</th><th scope="col" class="num">Share of recorded arrivals</th></tr></thead>
                        <tbody>
                            @foreach ($channels['rows'] as $row)
                                <tr><td class="title">{{ ucfirst(str_replace('_', ' ', $row['channel'])) }}</td><td class="num">{{ number_format($row['people']) }}</td><td class="num">{{ $row['share'] }}%</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        <p class="ix-hint">{{ number_format($channels['unknown']) }} {{ $channels['unknown'] === 1 ? 'account has' : 'accounts have' }} no recorded arrival and {{ $channels['unknown'] === 1 ? 'is' : 'are' }} not placed in any channel.</p>
