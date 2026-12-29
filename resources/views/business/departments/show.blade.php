{{-- Business Operating System R2: one department at work, read by everyone who may see it. Lists only; each row opens the page that acts on it. --}}
<x-app-layout :title="$department->label().': '.$team->name">
    @php
        $name = $department->label();
        $attention = $stepsTotal + $waiting->count() + $reviews->count();
        $private = $department->private || $inside?->private;
    @endphp
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $name }}</h1>
            <p class="ix-procstate">
                {{ $listed['about'] }}
                @if ($private)<span class="ix-chip ix-chip--info">Private</span>@endif
            </p>
        </div>
        <div class="ix-actions">
            <a class="ix-btn" href="{{ route('business.departments', $team) }}">All departments</a>
            @if ($manages)<a class="ix-btn" href="{{ route('business.departments.settings', [$team, $department->key]) }}">Settings</a>@endif
        </div>
    </div>

    @include('business.processes._flash')

    <div class="ix-procpage ix-deptpage">
        <div class="ix-procpage__main ix-depts">
            <section aria-labelledby="attention-h">
                <h2 class="ix-procsec" id="attention-h">Needs attention <span class="ix-count">{{ $attention }}</span></h2>
                @if ($attention === 0)
                    <p class="ix-hint">Nothing is late, due today or waiting for a decision.</p>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table" data-department-attention>
                            <thead><tr><th scope="col">What</th><th scope="col">With</th><th scope="col">Why</th></tr></thead>
                            <tbody>
                                @foreach ($waiting as $p)
                                    <tr>
                                        <td><a class="title" href="{{ route('business.processes.draft', [$team, $p]) }}">{{ $p->name }}</a><p class="sub">Version {{ $p->draft->number }} of the process</p></td>
                                        <td class="muted" data-label="With">The owner or an administrator</td>
                                        <td><span class="ix-chip ix-chip--open">Waiting for approval</span></td>
                                    </tr>
                                @endforeach
                                @foreach ($steps as $s)
                                    <tr>
                                        <td><a class="title" href="{{ route('business.processes.run', [$team, $s->run]) }}#step-{{ $s->position }}">{{ $s->title }}</a><p class="sub">{{ $s->run->process->name }}@if ($s->run->label), {{ $s->run->label }}@endif</p></td>
                                        <td class="muted" data-label="With">{{ $s->assignee_id === $me->id ? 'You' : ($s->assignee?->name ?? 'Nobody yet') }}</td>
                                        <td>
                                            @if ($s->isOverdue())<span class="ix-chip ix-chip--open">Overdue since {{ $s->due_on->format('j M') }}</span>
                                            @elseif ($s->due_on?->isSameDay(\App\Support\Processes\Rhythm::today()))<span class="ix-chip ix-chip--info">Due today</span>@endif
                                            @if ($s->isHeld())<span class="ix-chip">{{ \App\Models\ProcessRunStep::HOLDS[$s->hold] }}</span>
                                            @elseif ($s->sign_off_asked_at)<span class="ix-chip">Waiting for sign-off</span>@endif
                                        </td>
                                    </tr>
                                @endforeach
                                @foreach ($reviews as $p)
                                    <tr>
                                        <td><a class="title" href="{{ route('business.processes.show', [$team, $p]) }}">{{ $p->name }}</a><p class="sub">Read it again and confirm it still fits how you work</p></td>
                                        <td class="muted" data-label="With">{{ $p->owner_id === $me->id ? 'You' : ($p->owner?->name ?? 'Nobody yet') }}</td>
                                        <td><span class="ix-chip ix-chip--open">Review due</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($stepsTotal > $steps->count())
                        <p class="ix-hint">The {{ $steps->count() }} most pressing of {{ $stepsTotal }} steps are shown. Open a run below to see all of its steps.</p>
                    @endif
                @endif
            </section>

            <section aria-labelledby="runs-h">
                <h2 class="ix-procsec" id="runs-h">Under way <span class="ix-count">{{ $runsTotal }}</span></h2>
                @if ($runs->isEmpty())
                    <p class="ix-hint">No process is running. Someone who runs processes starts one from its page.</p>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table" data-department-runs>
                            <thead><tr><th scope="col">Run</th><th scope="col">Started</th><th scope="col" class="num">Steps done</th></tr></thead>
                            <tbody>
                                @foreach ($runs as $r)
                                    <tr>
                                        <td><a class="title" href="{{ route('business.processes.run', [$team, $r]) }}">{{ $r->label ?: $r->process->name }}</a>@if ($r->label)<p class="sub">{{ $r->process->name }}</p>@endif</td>
                                        <td class="muted" data-label="Started">{{ $r->created_at->format('j M Y') }}</td>
                                        <td class="num" data-label="Steps done">{{ $r->getAttribute('done_count') }} of {{ $r->getAttribute('steps_count') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($runsTotal > $runs->count())<p class="ix-hint">The newest {{ $runs->count() }} are shown. The rest are on each process's page.</p>@endif
                @endif
            </section>

            @include('business.departments._measures')

            <section aria-labelledby="processes-h">
                <h2 class="ix-procsec" id="processes-h">Processes <span class="ix-count">{{ $processes->count() }}</span></h2>
                @if ($processes->isEmpty())
                    <p class="ix-hint">None in use yet.@if ($ready->isNotEmpty()) Copy one from the library below and change it to match how you work.@endif</p>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table" data-department-processes>
                            <thead><tr><th scope="col">Process</th><th scope="col">Owner</th><th scope="col" class="num">Steps</th></tr></thead>
                            <tbody>
                                @foreach ($processes as $p)
                                    <tr>
                                        <td><a class="title" href="{{ route('business.processes.show', [$team, $p]) }}">{{ $p->name }}</a>
                                            @if ($p->department !== $department->key && $holds->has($p->department))<p class="sub">{{ $holds[$p->department]->label() }}</p>@endif
                                            @if ($p->files_document_url)<p class="sub"><a href="{{ $p->files_document_url }}" rel="noopener" aria-label="The document for {{ $p->name }} in Dot.Files">Document in Dot.Files</a></p>@endif
                                        </td>
                                        <td class="muted" data-label="Owner">{{ $p->owner?->name ?? 'Nobody yet' }}</td>
                                        <td class="num" data-label="Steps">{{ count($p->currentVersion?->stepsForLevel() ?? []) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($drafts->isNotEmpty())
                    <details class="ix-disclose ix-vgap">
                        <summary>Being written ({{ $drafts->count() }})</summary>
                        <ul class="ix-proclist">
                            @foreach ($drafts as $p)
                                <li><a href="{{ route('business.processes.draft', [$team, $p]) }}">{{ $p->name }}</a> <span class="ix-hint">{{ $p->draft?->submitted_at ? 'waiting for approval' : 'not sent for approval yet' }}</span></li>
                            @endforeach
                        </ul>
                    </details>
                @endif

                @if ($ready->isNotEmpty())
                    <details class="ix-disclose ix-vgap" data-department-library @if ($processes->isEmpty() && $drafts->isEmpty()) open @endif>
                        <summary>Ready to copy from the library ({{ $ready->count() }})</summary>
                        <ul class="ix-proclist">
                            @foreach ($ready as $t)
                                <li><a href="{{ route('business.processes.template', [$team, $t]) }}">{{ $t->title }}</a></li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>

            @if ($goals !== null)
                <section aria-labelledby="goals-h">
                    <h2 class="ix-procsec" id="goals-h">Goals <span class="ix-count">{{ $goals->count() }}</span></h2>
                    @if ($goals->isEmpty())
                        <p class="ix-hint">No open goal belongs to this department.@if ($manages) <a href="{{ route('business.goals.create', [$team, 'department' => $department->key]) }}">Set a goal for {{ $name }}</a>.@endif</p>
                    @else
                        @include('business.goals._table', ['goals' => $goals])
                    @endif
                </section>
            @endif
        </div>

        <aside class="ix-procpage__side ix-depts" aria-label="People and platforms">
            <section aria-labelledby="people-h">
                <h2 class="ix-procsec" id="people-h">People <span class="ix-count">{{ $people->count() }}</span></h2>
                @if ($people->isEmpty())
                    <p class="ix-hint">Nobody has been added yet.@if ($manages) <a href="{{ route('business.departments.settings', [$team, $department->key]) }}">Say who works here</a>.@endif</p>
                @else
                    <ul class="ix-prochistory" data-department-people>
                        @foreach ($people as $p)
                            <li><span><a href="{{ route('profile.show', ['id' => $p->user_id]) }}">{{ $members[$p->user_id]->name }}</a>@if ($p->user_id === $me->id) (you)@endif @if ($p->is_head)<span class="ix-chip ix-chip--done">Head</span>@endif</span></li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($platforms->isNotEmpty())
                <section aria-labelledby="platforms-h">
                    <h2 class="ix-procsec" id="platforms-h">Where the work is done</h2>
                    <ul class="ix-prochistory" data-department-platforms>
                        @foreach ($platforms as $key => $row)
                            <li><a href="{{ route('platform.launch', ['platform' => $key]) }}">{{ $row['name'] }}</a><span class="ix-hint">{{ $row['tagline'] }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($inside !== null || $holds->isNotEmpty())
                <section aria-labelledby="joined-h">
                    <h2 class="ix-procsec" id="joined-h">Run together</h2>
                    <ul class="ix-prochistory" data-department-joined>
                        @if ($inside !== null)<li><span>Part of <a href="{{ route('business.departments.show', [$team, $inside->key]) }}">{{ $inside->label() }}</a></span></li>@endif
                        @foreach ($holds as $key => $d)
                            <li>@if (in_array($key, $hidden, true))<span>{{ $d->label() }} <span class="ix-chip ix-chip--info">Private</span></span>@else<a href="{{ route('business.departments.show', [$team, $key]) }}">{{ $d->label() }}</a>@endif</li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</x-app-layout>
