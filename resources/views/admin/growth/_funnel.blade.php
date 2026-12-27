        @if ($dropOffs !== [])
            <section class="ix-panel" aria-labelledby="drop-h" data-drop-offs>
                <div class="ix-panel__body">
                    <h2 class="ix-h3" id="drop-h">Where most people stop</h2>
                    <ol>
                        @foreach ($dropOffs as $d)
                            <li>{{ $d['label'] }}: {{ number_format($d['lost']) }} {{ $d['lost'] === 1 ? 'person' : 'people' }} reached "{{ $d['parent'] }}" but not this step{{ $d['of_parent'] === null ? '' : ' ('.$d['of_parent'].'% went on)' }}.</li>
                        @endforeach
                    </ol>
                </div>
            </section>
        @endif
        <section class="ix-panel ix-panel--clip" aria-label="Onboarding funnel">
            <div class="ix-tablewrap">
                <table class="ix-table ix-adm__table">
                    <thead><tr><th scope="col">Step</th><th scope="col" class="num">People</th><th scope="col">Follows</th><th scope="col" class="num">Share of that step</th><th scope="col" class="num">Share of all who signed up</th></tr></thead>
                    <tbody>
                        @foreach ($funnel as $row)
                            <tr>
                                <td class="title">{{ $row['label'] }}</td>
                                <td class="num">{{ number_format($row['people']) }}</td>
                                <td class="muted">{{ $row['parent'] ?? 'None' }}</td>
                                <td class="num">{{ $row['of_parent'] === null ? 'None' : $row['of_parent'].'%' }}</td>
                                <td class="num">{{ $row['of_first'] === null ? 'None' : $row['of_first'].'%' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <p class="ix-hint">Steps are counted from the day recording began. People who joined earlier are not in these counts.</p>

        {{-- R-73: which homepage button people signed up from, and whether they then got going. People, not clicks. --}}
        <section class="ix-panel ix-panel--clip ix-vgap" aria-label="Sign-ups by homepage button">
            <div class="ix-panel__head"><h2>Sign-ups by homepage button</h2></div>
            <div class="ix-tablewrap" tabindex="0" role="region" aria-label="Sign-ups by homepage button, scrolls sideways">
                <table class="ix-table ix-adm__table">
                    <thead><tr><th scope="col">Came from</th><th scope="col" class="num">Accounts</th>@foreach (\App\Services\Growth\OnboardingFunnel::SOURCE_STEPS as $step)<th scope="col" class="num">{{ config('onboarding.steps.'.$step) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($sources as $row)
                            <tr><td class="title">{{ $row['label'] }}</td><td class="num">{{ number_format($row['accounts']) }}</td>@foreach ($row['steps'] as $people)<td class="num">{{ number_format($people) }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <p class="ix-hint">Recorded from the homepage's join buttons since R-73. "Anywhere else" is every other way people signed up.</p>

        {{-- Owner brief, 2026-12-27: the homepages beside each other. Presses are counts; accounts are people. --}}
        <section class="ix-panel ix-panel--clip ix-vgap" data-homepages-compared>
            <div class="ix-panel__head"><h2>Homepages compared</h2></div>
            <div class="ix-tablewrap" tabindex="0" role="region" aria-label="Homepages compared, scrolls sideways">
                <table class="ix-table ix-adm__table">
                    <thead><tr><th scope="col">Homepage</th><th scope="col" class="num">Times shown</th><th scope="col" class="num">Create account pressed</th><th scope="col" class="num">Accounts created</th><th scope="col" class="num">Accounts per 100 shown</th><th scope="col" class="num">Email confirmed</th><th scope="col" class="num">Business created</th><th scope="col" class="num">Sign in pressed</th><th scope="col" class="num">Signed in</th></tr></thead>
                    <tbody>
                        @foreach ($homepages as $key => $row)
                            <tr><td class="title">{{ \App\Support\HomepageVersions::VERSIONS[$key]['name'] }}</td><td class="num">{{ number_format($row['shown']) }}</td><td class="num">{{ number_format($row['join']) }}</td><td class="num">{{ number_format($row['accounts']) }}</td><td class="num">{{ $row['shown'] === 0 ? 'None' : number_format($row['accounts'] / $row['shown'] * 100, 1) }}</td><td class="num">{{ number_format($row['verified']) }}</td><td class="num">{{ number_format($row['business']) }}</td><td class="num">{{ number_format($row['signin']) }}</td><td class="num">{{ number_format($row['signedin']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <p class="ix-hint">Shown to visitors who are not signed in. Accounts and sign-ins are counted when they follow the homepage in the same visit. Compare homepages over the same number of days, and change only one thing at a time.</p>

        {{-- R-80: what the homepage does for its visitors. Counts of events, not people: nothing about a visitor is kept. --}}
        <section class="ix-panel ix-panel--clip ix-vgap" aria-label="Homepage activity" data-homepage-events>
            <div class="ix-panel__head"><h2>Homepage activity</h2></div>
            <div class="ix-tablewrap">
                <table class="ix-table ix-adm__table">
                    <thead><tr><th scope="col">What happened</th><th scope="col" class="num">Times</th></tr></thead>
                    <tbody>
                        @foreach ($homepage as $row)
                            <tr><td class="title">{{ \Illuminate\Support\Str::of($row['event'])->replaceMatches('/^hero_cta_q(\d+)$/', 'Hero button pressed under question $1')->replace(['hero_explore', 'close_cta', 'close_explore'], ['Hero "Explore" pressed', 'Closing button pressed', 'Closing "Explore" pressed'])->replaceMatches('/^reach_(\w+)$/', 'Read as far as: $1')->replaceMatches('/^pick_(\w+)$/', 'Next step page, situation chosen: $1') }}</td><td class="num">{{ number_format($row['count']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <p class="ix-hint">Counted since R-80, once per visit to the page for each line. Crawlers are left out.</p>

        <section class="ix-panel ix-panel--clip ix-vgap" aria-label="How companies were set up">
            <div class="ix-panel__head"><h2>How companies were set up</h2></div>
            <div class="ix-tablewrap">
                <table class="ix-table ix-adm__table">
                    <thead><tr><th scope="col">Way</th><th scope="col" class="num">Started</th><th scope="col" class="num">Confirmed</th><th scope="col" class="num">Still open</th></tr></thead>
                    <tbody>
                        @foreach ($capture as $row)
                            <tr><td class="title">{{ ['manual' => 'Typed by hand', 'website' => 'Read from a website', 'document' => 'Read from a document'][$row['source']] }}</td><td class="num">{{ number_format($row['started']) }}</td><td class="num">{{ number_format($row['confirmed']) }}</td><td class="num">{{ number_format($row['open']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @if ($insights)
            <section class="ix-panel ix-panel--clip ix-vgap" aria-label="Where people stopped">
                <div class="ix-panel__head"><h2>Where people stopped</h2></div>
                <div class="ix-tablewrap">
                    <table class="ix-table ix-adm__table">
                        <thead><tr><th scope="col">Last step reached</th><th scope="col" class="num">People</th></tr></thead>
                        <tbody>@foreach ($insights['stopped'] as $row)<tr><td class="title">{{ $row['label'] }}</td><td class="num">{{ number_format($row['people']) }}</td></tr>@endforeach</tbody>
                    </table>
                </div>
            </section>
            <p class="ix-hint">"Stopped" means the last step so far. Someone counted here may still carry on.</p>

            <section class="ix-panel ix-vgap" aria-label="Time to first company">
                <div class="ix-panel__head"><h2>Time from account to first company</h2></div>
                <div class="ix-panel__body">
                    @if ($insights['time']['median_minutes'] === null)
                        <p>Not yet. No one in this range has created a company.</p>
                    @else
                        @php($m = $insights['time']['median_minutes'])
                        <p>The middle time is <strong>{{ $m < 60 ? $m.' minutes' : ($m < 2880 ? round($m / 60, 1).' hours' : round($m / 1440, 1).' days') }}</strong>, from {{ number_format($insights['time']['people']) }} {{ \Illuminate\Support\Str::plural('person', $insights['time']['people']) }}.</p>
                    @endif
                </div>
            </section>

            <section class="ix-panel ix-panel--clip ix-vgap" aria-label="Reading a website">
                <div class="ix-panel__head"><h2>What reading a website found</h2></div>
                @if ($insights['website'] === [])
                    <div class="ix-panel__body"><p>Not yet. No company has been set up from a website.</p></div>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table ix-adm__table">
                            <thead><tr><th scope="col">Field</th><th scope="col" class="num">Found</th><th scope="col" class="num">Kept as found</th><th scope="col" class="num">Changed by the person</th></tr></thead>
                            <tbody>@foreach ($insights['website'] as $row)<tr><td class="title">{{ str_replace('_', ' ', $row['field']) }}</td><td class="num">{{ number_format($row['found']) }}</td><td class="num">{{ number_format($row['kept']) }}</td><td class="num">{{ number_format($row['changed']) }}</td></tr>@endforeach</tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="ix-panel ix-panel--clip ix-vgap" aria-label="People coming back">
                <div class="ix-panel__head"><h2>People coming back</h2></div>
                @if ($insights['retention']['since'] === null)
                    <div class="ix-panel__body"><p>Not yet. Sign-in days have not been recorded long enough.</p></div>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table ix-adm__table">
                            <thead><tr><th scope="col">Signed in again at least</th><th scope="col" class="num">Accounts old enough</th><th scope="col" class="num">Did</th><th scope="col" class="num">Share</th></tr></thead>
                            <tbody>@foreach ($insights['retention']['windows'] as $w)<tr><td class="title">{{ $w['days'] }} {{ \Illuminate\Support\Str::plural('day', $w['days']) }} after signing up</td><td class="num">{{ number_format($w['cohort']) }}</td><td class="num">{{ number_format($w['returned']) }}</td><td class="num">{{ $w['share'] === null ? 'Not yet' : $w['share'].'%' }}</td></tr>@endforeach</tbody>
                        </table>
                    </div>
                    <p class="ix-hint">Counted from the days people signed in, recorded since {{ $insights['retention']['since'] }}. Only accounts made since then are included, and a person who stays signed in without signing in again is not counted.</p>
                @endif
            </section>
        @endif

