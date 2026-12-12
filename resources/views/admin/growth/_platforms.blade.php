        <section class="ix-panel ix-panel--clip" aria-label="Platforms in use">
            @if ($platforms === [])
                <p class="ix-hint ix-panel__body">No business holds a platform yet.</p>
            @else
                <div class="ix-tablewrap">
                    <table class="ix-table ix-adm__table">
                        <thead><tr><th scope="col">Platform</th><th scope="col" class="num">Businesses holding it</th></tr></thead>
                        <tbody>
                            @foreach ($platforms as $row)
                                <tr><td class="title">{{ config('ecosystem.platforms.'.$row['platform'].'.name', $row['platform']) }}</td><td class="num">{{ number_format($row['businesses']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
