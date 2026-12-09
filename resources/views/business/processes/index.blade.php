<x-app-layout :title="'Processes: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">How {{ $team->name }} does its work</h1>
            <p class="ix-lede">Each process is written once, approved by the owner or an administrator, then followed step by step. Changing one makes a new version; the old ones are kept.</p>
        </div>
        @if ($canDraft)
            <div class="ix-actions">
                <a class="ix-btn" href="{{ route('business.processes.templates', $team) }}">Start from a template</a>
                <a class="ix-btn ix-btn--primary" href="{{ route('business.processes.create', $team) }}"><span class="material-symbols-rounded" aria-hidden="true">add</span>New process</a>
            </div>
        @endif
    </div>

    @include('business.processes._tabs', ['here' => 'all'])
    @include('business.processes._flash')

    @if ($waiting->isNotEmpty())
        <section class="ix-panel ix-vgap" aria-labelledby="waiting-h">
            <div class="ix-panel__head"><h2 id="waiting-h">Waiting for your approval</h2></div>
            <div class="ix-panel__body">
                <ul class="ix-proclist">
                    @foreach ($waiting as $p)
                        <li><a href="{{ route('business.processes.draft', [$team, $p]) }}">{{ $p->name }}</a> <span class="ix-hint">version {{ $p->draft->number }}, sent {{ $p->draft->submitted_at->diffForHumans() }}</span></li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @if ($inUse->isEmpty() && $drafts->isEmpty() && $retired->isEmpty())
        <div class="ix-empty ix-vgap">
            <h2>No processes yet</h2>
            @if ($canDraft)
                <p>Write down how one piece of work is done, such as taking on a new client or paying a supplier. Or start from a checked template, or from a solution in the knowledge library with “Make this a process”.</p>
                <p class="ix-actions"><a class="ix-btn ix-btn--primary" href="{{ route('business.processes.create', $team) }}">Write the first process</a><a class="ix-btn" href="{{ route('business.processes.templates', $team) }}">Browse the templates</a></p>
            @else
                <p>When a manager writes a process and it is approved, it appears here, and any step given to you appears under My steps.</p>
            @endif
        </div>
    @else
        <section class="ix-vgap" aria-labelledby="inuse-h">
            <h2 class="ix-procsec" id="inuse-h">In use <span class="ix-count">{{ $inUse->count() }}</span></h2>
            @if ($inUse->isEmpty())
                <p class="ix-hint">None approved yet.</p>
            @else
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Process</th><th scope="col">Owner</th><th scope="col" class="num">Steps</th><th scope="col" class="num">Open runs</th><th scope="col">Next review</th></tr></thead>
                        <tbody>
                            @foreach ($inUse as $p)
                                <tr>
                                    <td>
                                        <a class="title" href="{{ route('business.processes.show', [$team, $p]) }}">{{ $p->name }}</a>
                                        <p class="sub">Version {{ $p->currentVersion?->number }}@if ($p->category), {{ $p->category }}@endif @if ($p->draft) <span class="ix-chip ix-chip--info">New version being written</span>@endif</p>
                                    </td>
                                    <td class="muted">{{ $p->owner?->name ?? 'Nobody yet' }}</td>
                                    <td class="num">{{ count($p->currentVersion?->stepsForLevel() ?? []) }}</td>
                                    <td class="num">{{ $p->open_runs_count }}</td>
                                    <td class="muted">
                                        @if ($p->reviewIsDue())<span class="ix-chip ix-chip--open">Due now</span>
                                        @elseif ($p->next_review_on){{ $p->next_review_on->format('j M Y') }}
                                        @else Not set @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($drafts->isNotEmpty())
            <section class="ix-vgap" aria-labelledby="drafts-h">
                <h2 class="ix-procsec" id="drafts-h">Drafts <span class="ix-count">{{ $drafts->count() }}</span></h2>
                <p class="ix-hint">Not approved yet, so nobody can start them. Only the writer and the people who approve see a draft.</p>
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Process</th><th scope="col">Written by</th><th scope="col">State</th></tr></thead>
                        <tbody>
                            @foreach ($drafts as $p)
                                <tr>
                                    <td><a class="title" href="{{ route('business.processes.draft', [$team, $p]) }}">{{ $p->name }}</a></td>
                                    <td class="muted">{{ $p->owner?->name }}</td>
                                    <td>@if ($p->draft?->submitted_at)<span class="ix-chip ix-chip--open">Waiting for approval</span>@else<span class="ix-chip">Being written</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($retired->isNotEmpty())
            <details class="ix-vgap ix-disclose">
                <summary>Retired processes ({{ $retired->count() }})</summary>
                <ul class="ix-proclist">
                    @foreach ($retired as $p)
                        <li><a href="{{ route('business.processes.show', [$team, $p]) }}">{{ $p->name }}</a> <span class="ix-hint">retired {{ $p->retired_at?->format('j M Y') }}</span></li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endif
</x-app-layout>
