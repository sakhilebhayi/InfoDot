<x-app-layout title="Connections">
    @include('admin.platforms._tabs', ['current' => 'connections'])

    @php
        $name = fn (string $key) => $names[$key] ?? $key;
        $count = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
        // What a scope lets the caller do at the receiver, in words. An unknown scope is shown as it is written.
        $meaning = [
            'documents.read' => 'Open documents', 'documents.write' => 'Save documents', 'records.read' => 'Read records',
            'records.import' => 'Bring records in', 'summary.read' => 'Read summary figures', 'events.deliver' => 'Deliver people and company changes',
        ];
        $kinds = [
            'member.added' => 'Someone joined', 'member.removed' => 'Someone was removed', 'member.role_changed' => 'A role changed',
            'company.created' => 'Company created', 'company.updated' => 'Company details changed', 'company.closed' => 'Company closed',
            'person.active_business_changed' => 'Someone switched business',
        ];
    @endphp

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Connections</h1>
            <p class="ix-lede">How the platforms work together. One platform reaches another only with a short-lived pass that InfoDot issues, and only for a pair listed here. When a platform acts for a person, the pass carries that person’s role and the other platform applies their own permissions. This page counts passes and deliveries. It never shows a pass, a secret or anyone’s content.</p>
        </div>
        <span class="ix-chip {{ $enabled ? 'ix-chip--done' : '' }}" data-connect-state="{{ $enabled ? 'on' : 'off' }}">{{ $enabled ? 'Switched on' : 'Switched off' }}</span>
    </div>

    @include('admin.platforms._flash')

    @unless ($enabled)
        <p class="ix-hint ix-vgap">Dot Connect is switched off on this server, so no platform can ask for a pass and no change is sent. The pairs below are what will be allowed once it is switched on.</p>
    @endunless

    <section class="ix-panel ix-panel--clip ix-vgap" aria-labelledby="conn-pairs">
        <div class="ix-panel__head"><h2 id="conn-pairs">Who may call whom</h2><span class="ix-hint">Passes counted over the last {{ $days }} days</span></div>
        @if ($pairs->isEmpty())
            <p class="ix-hint ix-panel__body">No pair of platforms is connected yet.</p>
        @else
            <div class="ix-tablewrap">
                <table class="ix-table ix-adm__table" data-connections>
                    <thead><tr><th scope="col">From</th><th scope="col">To</th><th scope="col">Allowed to</th><th scope="col">Passes, last {{ $days }} days</th><th scope="col">Refused</th><th scope="col">Last pass</th></tr></thead>
                    <tbody>
                        @foreach ($pairs as $pair)
                            <tr data-pair="{{ $pair['caller'] }}>{{ $pair['receiver'] }}">
                                <td><span class="title">{{ $name($pair['caller']) }}</span> <span class="ix-ref">{{ $pair['caller'] }}</span></td>
                                <td data-label="To"><span class="title">{{ $name($pair['receiver']) }}</span> <span class="ix-ref">{{ $pair['receiver'] }}</span></td>
                                <td data-label="Allowed to">
                                    @if ($pair['scopes'] === [])
                                        <span class="ix-chip ix-chip--open">Not connected</span>
                                        <span class="ix-adm__fact">This pair is not in the list, or one of the two is switched off. Every request is refused.</span>
                                    @else
                                        {{ collect($pair['scopes'])->map(fn ($scope) => $meaning[$scope] ?? $scope)->implode(', ') }}
                                    @endif
                                </td>
                                <td data-label="Passes, last {{ $days }} days">
                                    @if ($pair['as_itself'] + $pair['for_people'] === 0)
                                        <span class="ix-adm__soft">None yet</span>
                                    @else
                                        {{ $pair['as_itself'] + $pair['for_people'] }}
                                        <span class="ix-adm__fact">{{ $pair['as_itself'] }} as itself, {{ $pair['for_people'] }} for a person</span>
                                    @endif
                                </td>
                                <td data-label="Refused">
                                    @if ($pair['refused'] === 0)
                                        <span class="ix-adm__soft">None</span>
                                    @else
                                        <span class="ix-chip ix-chip--open">{{ $pair['refused'] }} refused</span>
                                        <span class="ix-adm__fact">Last reason: {{ $pair['last_refusal'] }}{{ $pair['last_refused_at'] ? ', '.$when($pair['last_refused_at']) : '' }}</span>
                                    @endif
                                </td>
                                <td class="muted" data-label="Last pass">{{ $when($pair['last_issued_at']) ?? 'None recorded' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="ix-panel ix-vgap" aria-labelledby="conn-events">
        <div class="ix-panel__head"><h2 id="conn-events">People and company changes</h2></div>
        <div class="ix-panel__body">
                <p class="ix-hint" data-subscribers>
                    @if ($subscribers === [])
                        When someone joins or leaves a company, a role changes, a company is renamed or closed, or a person switches business, the platforms are told. No platform is set to receive these yet, so nothing is recorded.
                    @else
                        When someone joins or leaves a company, a role changes, a company is renamed or closed, or a person switches business, {{ $count(count($subscribers), 'platform is', 'platforms are') }} told: {{ collect($subscribers)->map($name)->implode(', ') }}. A company’s changes go only to the platforms it holds. A platform that cannot be reached is retried with growing delays.
                    @endif
                </p>
        </div>
    </section>

    <section class="ix-vgap" aria-label="Changes by delivery state">
        <nav class="ix-filters" aria-label="Delivery state">
            @foreach (['waiting' => 'Waiting', 'parked' => 'Parked', 'delivered' => 'Delivered'] as $value => $text)
                <a class="ix-pill" href="{{ route('admin.platforms.connections', ['state' => $value]) }}#conn-events" @if ($state === $value) aria-current="true" @endif>{{ $text }} <span class="ix-pill__n">{{ $counts[$value] }}</span></a>
            @endforeach
        </nav>

        <div class="ix-panel ix-panel--clip ix-vgap">
            @if ($events->isEmpty())
                <p class="ix-hint ix-panel__body">{{ ['waiting' => 'Nothing is waiting. Every change has been sent or parked.', 'parked' => 'Nothing is parked. No platform has refused a change.', 'delivered' => 'Nothing has been delivered yet.'][$state] }}</p>
            @else
                <div class="ix-tablewrap">
                    <table class="ix-table ix-adm__table" data-connect-events>
                        <thead><tr><th scope="col">Change</th><th scope="col">Platform</th><th scope="col">About</th><th scope="col" class="num">Attempts</th><th scope="col">{{ $state === 'delivered' ? 'Delivered' : 'Next attempt' }}</th><th scope="col">Last answer</th>@unless ($state === 'delivered')<th scope="col"><span class="ix-sr">Retry</span></th>@endunless</tr></thead>
                        <tbody>
                            @foreach ($events as $row)
                                @php
                                    $company = $companies[$row->order_key] ?? null;
                                    $person = $people[$row->order_key] ?? null;
                                    $at = $state === 'delivered' ? $row->sent_at : $row->next_attempt_at;
                                @endphp
                                <tr>
                                    <td>{{ $kinds[$row->type] ?? $row->type }} <span class="ix-ref">{{ \Illuminate\Support\Str::limit($row->event_id, 8, '') }}</span></td>
                                    <td data-label="Platform">{{ $name($row->platform_key) }}</td>
                                    <td data-label="About">
                                        @if ($company)<a class="title" href="{{ route('admin.platforms.company', $company) }}">{{ $company->name }}</a>
                                        @elseif ($person){{ $person->name }}
                                        @else<span class="muted">No longer exists</span>@endif
                                    </td>
                                    <td class="num" data-label="Attempts">{{ $row->attempts }}</td>
                                    <td class="muted" data-label="{{ $state === 'delivered' ? 'Delivered' : 'Next attempt' }}">{{ $state === 'parked' ? 'Not scheduled' : ($when($at) ?? 'Now') }}</td>
                                    <td class="ix-adm__soft" data-label="Last answer">{{ $row->last_error ?? ($state === 'delivered' ? 'Accepted' : 'Not tried yet') }}</td>
                                    @unless ($state === 'delivered')
                                        <td>
                                            <form method="post" action="{{ route('admin.platforms.connections.retry', $row->id) }}">
                                                @csrf
                                                <input type="hidden" name="state" value="{{ $state }}">
                                                <button type="submit" class="ix-btn ix-btn--sm">Retry now<span class="ix-sr"> {{ $kinds[$row->type] ?? $row->type }} for {{ $name($row->platform_key) }}</span></button>
                                            </form>
                                        </td>
                                    @endunless
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @include('partials.pager', ['pager' => $events, 'label' => 'Changes'])
    </section>

    <section class="ix-prose ix-vgap" aria-labelledby="conn-read">
        <h2 id="conn-read">How to read this</h2>
        <ul>
            <li><strong>A pass lasts five minutes</strong> and names one platform that may use it and one that will accept it. A platform asks again when it runs out, so the counts grow with use.</li>
            <li><strong>For a person</strong> means the platform was acting for someone who is signed in to it, belongs to the company, and may use both platforms. After “sign out everywhere” nothing can be done in that person’s name until they sign in again.</li>
            <li><strong>Refused</strong> is a request InfoDot turned down: a pair that is not connected, something outside what the pair is allowed, or a person who may not use one of the two platforms. The last reason is shown; no person is named.</li>
            <li><strong>Entitlement changes</strong> (a platform switched on, a trial ended) are sent separately and are under <a href="{{ route('admin.platforms.outbox') }}">Deliveries</a>.</li>
        </ul>
    </section>
</x-app-layout>
