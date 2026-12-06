<x-app-layout title="Growth Centre">
    <nav class="ix-mod__tabs" aria-label="Growth Centre views">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('admin.growth', ['tab' => $key, 'from' => $from, 'to' => $to]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Growth Centre</h1>
            <p class="ix-lede">Every figure is counted from records InfoDot keeps. Where InfoDot cannot know a figure yet, it says so.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="ix-note" role="status"><p>{{ session('status') }}</p></div>
    @endif

    @if (in_array($tab, ['overview', 'funnel', 'channels'], true))
        <form method="GET" class="ix-filters" aria-label="Date range">
            <label>From <input class="ix-input" type="date" name="from" value="{{ $from }}"></label>
            <label>To <input class="ix-input" type="date" name="to" value="{{ $to }}"></label>
            <button class="ix-btn ix-btn--ghost">Apply</button>
        </form>
    @endif

    @if ($tab === 'overview')
        <section class="ix-panel" aria-label="Overview">
            <div class="ix-panel__body">
                <dl class="ix-biz__facts">
                    <div><dt>Accounts</dt><dd><strong>{{ number_format($overview['accounts']) }}</strong> in all, {{ number_format($overview['new_accounts']) }} in the range shown</dd></div>
                    <div><dt>Email confirmed</dt><dd><strong>{{ number_format($overview['verified']) }}</strong></dd></div>
                    <div><dt>Businesses</dt><dd><strong>{{ number_format($overview['businesses']) }}</strong> in all, {{ number_format($overview['new_businesses']) }} in the range shown</dd></div>
                    <div><dt>People who opened a platform</dt><dd><strong>{{ number_format($overview['platform_openers']) }}</strong></dd></div>
                </dl>
            </div>
        </section>
        <section class="ix-panel ix-vgap" aria-label="Not yet measured">
            <div class="ix-panel__head"><h2>Not yet measured</h2></div>
            <div class="ix-panel__body">
                <dl class="ix-biz__facts">
                    @foreach ($unmeasured as $name => $why)
                        <div><dt>{{ $name }}</dt><dd>Not yet measured. {{ $why }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </section>
    @elseif ($tab === 'funnel')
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
            <div class="ix-tablewrap">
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

        {{-- R-80: what the homepage does for its visitors. Counts of events, not people: nothing about a visitor is kept. --}}
        <section class="ix-panel ix-panel--clip ix-vgap" aria-label="Homepage activity" data-homepage-events>
            <div class="ix-panel__head"><h2>Homepage activity</h2></div>
            <div class="ix-tablewrap">
                <table class="ix-table ix-adm__table">
                    <thead><tr><th scope="col">What happened</th><th scope="col" class="num">Times</th></tr></thead>
                    <tbody>
                        @foreach ($homepage as $row)
                            <tr><td class="title">{{ \Illuminate\Support\Str::of($row['event'])->replaceMatches('/^hero_cta_q(\d+)$/', 'Hero button pressed under question $1')->replace(['hero_explore', 'close_cta', 'close_explore'], ['Hero "Explore" pressed', 'Closing button pressed', 'Closing "Explore" pressed'])->replaceMatches('/^reach_(\w+)$/', 'Read as far as: $1') }}</td><td class="num">{{ number_format($row['count']) }}</td></tr>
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

    @elseif ($tab === 'channels')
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
    @elseif ($tab === 'geography')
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
    @elseif ($tab === 'platforms')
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
    @elseif ($tab === 'emails')
        <section class="ix-panel" aria-labelledby="jm-h" data-journey-mail>
            <div class="ix-panel__head"><h2 id="jm-h">Journey emails</h2></div>
            <div class="ix-panel__body">
                <p class="ix-hint">
                    @if (config('journey_mail.enabled')) Sending is on. @else Sending is switched off (JOURNEY_MAIL_ENABLED). Nothing below has been sent yet. @endif
                    Counts are emails recorded by the engine. Opens and clicks are not tracked: we do not use tracking pixels. People who asked to stop guidance emails: {{ number_format($journeyMail['opted_out']) }}. Suppressed addresses: {{ number_format($journeyMail['suppressed']) }}.
                </p>
                @if ($journeyMail['rows'] === [])
                    <p>No journey email has been recorded yet.</p>
                @else
                    <table class="ix-table">
                        <thead><tr><th scope="col">Sequence</th><th scope="col">Email</th><th scope="col">Sent</th><th scope="col">Failed</th></tr></thead>
                        <tbody>
                            @foreach ($journeyMail['rows'] as $row)
                                <tr><td>{{ $row['label'] }}</td><td>{{ $row['step'] }}</td><td>{{ number_format($row['sent']) }}</td><td>{{ number_format($row['failed']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </section>

        <form method="POST" action="{{ route('admin.growth.emails') }}" class="ix-panel ix-vgap" data-mail-settings>
            @csrf
            <div class="ix-panel__head"><h2>Change the emails</h2></div>
            <div class="ix-panel__body">
                <p class="ix-hint">Switch a sequence or one email off, change how many hours after its trigger it is due, or change the words. Plain text only, and no links: the button carries the one link. Leave a field as it is to keep the built-in wording. Changes apply from the next hourly run.</p>
                @foreach ($mailForms as $seq)
                    <fieldset class="ix-choice">
                        <legend class="ix-label">{{ $seq['label'] }}{{ $seq['transactional'] ? ' (reminders to confirm an address; people cannot opt out of these)' : '' }}</legend>
                        <input type="hidden" name="sequences[{{ $seq['key'] }}][enabled]" value="0">
                        <label class="ix-choice__opt"><input type="checkbox" name="sequences[{{ $seq['key'] }}][enabled]" value="1" @checked($seq['enabled'])><span><b>Send this sequence</b></span></label>
                        @foreach ($seq['steps'] as $st)
                            <div class="ix-field" data-step="{{ $st['step'] }}">
                                <input type="hidden" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][enabled]" value="0">
                                <label class="ix-choice__opt"><input type="checkbox" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][enabled]" value="1" @checked($st['form']['enabled'])><span><b>{{ $st['step'] }}</b></span></label>
                                @if ($st['hours'])
                                    <label class="ix-label" for="h-{{ $st['step'] }}">Hours after the trigger</label>
                                    <input id="h-{{ $st['step'] }}" class="ix-input" type="number" min="1" max="2160" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][after_hours]" value="{{ $st['form']['after_hours'] }}">
                                @endif
                                <label class="ix-label" for="s-{{ $st['step'] }}">Subject</label>
                                <input id="s-{{ $st['step'] }}" class="ix-input" type="text" maxlength="120" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][subject]" value="{{ $st['form']['subject'] }}">
                                <label class="ix-label" for="g-{{ $st['step'] }}">Heading</label>
                                <input id="g-{{ $st['step'] }}" class="ix-input" type="text" maxlength="120" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][heading]" value="{{ $st['form']['heading'] }}">
                                <label class="ix-label" for="b-{{ $st['step'] }}">Text (a blank line starts a new paragraph)</label>
                                <textarea id="b-{{ $st['step'] }}" class="ix-textarea" rows="4" maxlength="2000" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][body]">{{ $st['form']['body'] }}</textarea>
                            </div>
                        @endforeach
                        @if ($seq['steps'] === [])
                            <p class="ix-hint">Written from each person's real situation (their next step, or what they named), so only the on and off switch applies.</p>
                        @endif
                    </fieldset>
                @endforeach
                <button class="ix-btn ix-btn--primary">Save changes</button>
            </div>
        </form>
    @elseif ($tab === 'referrals')
        <section class="ix-panel" aria-label="Referrals">
            <div class="ix-panel__body">
                <dl class="ix-biz__facts">
                    @foreach (['registered' => 'Registered', 'verified' => 'Verified', 'activated' => 'Activated', 'reversed' => 'Reversed', 'refused' => 'Refused'] as $key => $label)
                        <div><dt>{{ $label }}</dt><dd><strong>{{ number_format($referrals['states'][$key] ?? 0) }}</strong></dd></div>
                    @endforeach
                    @foreach (['held' => 'Rewards held', 'due' => 'Rewards due', 'sent' => 'Rewards sent', 'reversed' => 'Rewards reversed'] as $key => $label)
                        <div><dt>{{ $label }}</dt><dd><strong>{{ number_format($referrals['rewards'][$key] ?? 0) }}</strong></dd></div>
                    @endforeach
                </dl>
                <p class="ix-hint">Rewards are not sent to the points ledger until the Dot.Dopemine contract is confirmed; due rewards wait.</p>
            </div>
        </section>
        <form method="POST" action="{{ route('admin.growth.tiers') }}" class="ix-panel ix-vgap">
            @csrf
            <div class="ix-panel__head"><h2>Reward tiers</h2></div>
            <div class="ix-panel__body">
                @foreach ($referrals['tiers'] as $tier)
                    <div class="ix-field">
                        <label for="tier-{{ $tier->id }}">{{ $tier->referrals_required }} activated referrals earn (points)</label>
                        <input id="tier-{{ $tier->id }}" class="ix-input" type="number" min="1" name="tiers[{{ $tier->id }}][points]" value="{{ $tier->points }}" required>
                        <label><input type="checkbox" name="tiers[{{ $tier->id }}][active]" value="1" @checked($tier->active)> On</label>
                    </div>
                @endforeach
                <button class="ix-btn ix-btn--primary">Save tiers</button>
            </div>
        </form>
    @else
        <form method="POST" action="{{ route('admin.growth.targets') }}" class="ix-panel">
            @csrf
            <div class="ix-panel__head"><h2>Targets</h2></div>
            <div class="ix-panel__body">
                <p class="ix-hint">A target is a plan. It is shown beside the figure counted today and never replaces it. Leave a value empty to remove the target.</p>
                @foreach ($targets as $metric => $t)
                    <div class="ix-field">
                        <label for="t-{{ $metric }}">{{ $t['label'] }}: {{ number_format($t['actual']) }} today</label>
                        <input id="t-{{ $metric }}" class="ix-input" type="number" min="1" name="targets[{{ $metric }}][value]" value="{{ $t['target'] }}" placeholder="No target">
                        <input class="ix-input" type="date" name="targets[{{ $metric }}][date]" value="{{ $t['target_date'] ? \Illuminate\Support\Carbon::parse($t['target_date'])->toDateString() : '' }}" aria-label="Target date for {{ $t['label'] }}">
                        @if ($t['progress'] !== null)<p class="ix-hint">{{ $t['progress'] }}% of the way{{ $t['target_date'] ? ', for '.$t['target_date'] : '' }}.</p>@endif
                    </div>
                @endforeach
                <button class="ix-btn ix-btn--primary">Save targets</button>
            </div>
        </form>
    @endif
</x-app-layout>
