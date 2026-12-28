@php
    $stateChip = match ($process->status) {
        'approved' => ['In use', 'ix-chip--done'],
        'retired' => ['Retired', ''],
        default => ['Draft', 'ix-chip--open'],
    };
@endphp
<x-app-layout :title="$process->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $process->name }}</h1>
            <p class="ix-procstate">
                <span class="ix-chip {{ $stateChip[1] }}">{{ $stateChip[0] }}</span>
                @if ($version)<span>Version {{ $version->number }}, approved {{ $version->approved_at?->format('j M Y') }}@if ($version->approver) by {{ $version->approver->name }}@endif</span>
                <span>{{ \App\Support\Processes\ProcessShape::levelName($version->level) }} level</span>@endif
                <span>Owner: {{ $process->owner?->name ?? 'nobody yet' }}</span>
                @if ($process->reviewIsDue())<span class="ix-chip ix-chip--open">Review due</span>@elseif ($process->next_review_on)<span>Next review {{ $process->next_review_on->format('j M Y') }}</span>@endif
                @if ($weekOn && $process->repeats)<span>Comes round {{ \App\Support\Processes\Rhythm::LABELS[$process->repeats] }}, next {{ $process->repeats_next_on->format('j M Y') }}</span>@endif
            </p>
        </div>
        <div class="ix-actions">
            @if ($canStartRun)
                <a class="ix-btn ix-btn--primary" href="#start">Start a run</a>
            @endif
            @if ($draft)
                <a class="ix-btn" href="{{ route('business.processes.draft', [$team, $process]) }}"><span class="material-symbols-rounded" aria-hidden="true">edit_note</span>Open the draft of version {{ $draft->number }}</a>
            @elseif ($canStartVersion)
                <form method="POST" action="{{ route('business.processes.draft.start', [$team, $process]) }}">
                    @csrf
                    <button type="submit" class="ix-btn"><span class="material-symbols-rounded" aria-hidden="true">edit</span>Change it</button>
                </form>
            @endif
        </div>
    </div>

    @include('business.processes._flash')

    @if ($process->isRetired())
        <p class="ix-alert">Retired {{ $process->retired_at?->format('j M Y') }}. Nobody can start a new run of it. Its versions and history are kept.</p>
    @endif
    @if ($draft && $draft->submitted_at && $approves)
        <p class="ix-alert">Version {{ $draft->number }} is waiting for your approval. <a href="{{ route('business.processes.draft', [$team, $process]) }}">Read it and approve it</a>.</p>
    @endif

    @if ($version === null)
        <div class="ix-empty ix-vgap">
            <h2>Not approved yet</h2>
            <p>This process is still a draft. <a href="{{ route('business.processes.draft', [$team, $process]) }}">Open the draft</a>.</p>
        </div>
    @else
        <div class="ix-procpage">
            <div class="ix-procpage__main">
                @php($running = $version->stepsForLevel())
                @include('business.processes._about', ['version' => $version, 'part' => 'before'])

                <section aria-labelledby="steps-h">
                    <h2 class="ix-procsec" id="steps-h">{{ count($running) }} {{ \Illuminate\Support\Str::plural('step', count($running)) }}</h2>
                    @if (count($running) < count($version->steps))
                        <p class="ix-hint">The {{ \App\Support\Processes\ProcessShape::levelName($version->level) }} steps. {{ count($version->steps) - count($running) }} more belong to a higher level and are not run.</p>
                    @endif
                    @include('business.processes._ledger', ['version' => $version, 'steps' => $running])
                </section>

                <div class="ix-vgap">@include('business.processes._about', ['version' => $version, 'part' => 'after'])</div>

                @if ($canStartRun)
                    <section class="ix-panel ix-vgap" id="start" aria-labelledby="start-h">
                        <div class="ix-panel__head"><h2 id="start-h">Start a run</h2></div>
                        <form method="POST" action="{{ route('business.processes.runs.start', [$team, $process]) }}" class="ix-panel__body ix-form">
                            @csrf
                            <div class="ix-field">
                                <label class="ix-label" for="run-label">What this run is for <span class="ix-hint">(optional)</span></label>
                                <input class="ix-input" id="run-label" name="label" type="text" maxlength="120" value="{{ old('label') }}" placeholder="New client: Mokoena Builders">
                            </div>
                            @if ($isWay)
                                <div class="fc-plan">@include('business.processes._try-plan', ['try' => $before, 'again' => $before !== null])</div>
                            @endif
                            <p class="ix-hint">Give each step to someone now, or leave it and give it later. Everyone given a step is told.</p>
                            <div class="ix-procassign">
                                @foreach ($running as $i => $s)
                                    <div class="ix-field">
                                        <label class="ix-label" for="assign-{{ $i }}">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }} {{ $s['title'] }}</label>
                                        <select class="ix-select" id="assign-{{ $i }}" name="assignees[{{ $i }}]">
                                            <option value="">Nobody yet</option>
                                            @foreach ($members as $m)
                                                @if (empty($s['approval']) || $access->approves($m, $team))
                                                    <option value="{{ $m->id }}" @selected((string) old("assignees.$i") === (string) $m->id)>{{ $m->name }}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                        @error("assignees.$i")<p class="ix-error">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                            <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary">Start the run</button></div>
                        </form>
                    </section>
                @endif

                @if ($linked)
                    @include('knowledge._about-process', ['linked' => $linked])
                @endif

                <section class="ix-vgap" aria-labelledby="runs-h">
                    <h2 class="ix-procsec" id="runs-h">Runs</h2>
                    @if ($openRuns->isEmpty() && $pastRuns->isEmpty())
                        <p class="ix-hint">Not run yet.</p>
                    @else
                        <div class="ix-tablewrap">
                            <table class="ix-table">
                                <thead><tr><th scope="col">Run</th><th scope="col">Started</th><th scope="col" class="num">Done</th><th scope="col">State</th></tr></thead>
                                <tbody>
                                    @foreach ($openRuns->concat($pastRuns) as $run)
                                        @php($late = $run->isOpen() ? $run->steps->filter(fn ($st) => $st->isOverdue())->count() : 0)
                                        <tr>
                                            <td><a class="title" href="{{ route('business.processes.run', [$team, $run]) }}">{{ $run->label ?? 'Run of '.$run->created_at->format('j M Y') }}</a></td>
                                            <td class="muted">{{ $run->created_at->format('j M Y') }}</td>
                                            <td class="num">@if ($run->isOpen()){{ $run->steps->whereNotNull('done_at')->count() }} of {{ $run->steps->count() }}@endif</td>
                                            <td>
                                                @if ($run->isOpen())
                                                    @if ($late > 0)<span class="ix-chip ix-chip--open">{{ $late }} overdue</span>@else<span class="ix-chip ix-chip--info">Open</span>@endif
                                                @elseif ($run->status === 'done')<span class="ix-chip ix-chip--done">Finished {{ $run->completed_at?->format('j M') }}</span>
                                                @else<span class="ix-chip">Cancelled</span>@endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>

            <aside class="ix-procpage__side" aria-label="About this process">
                <section aria-labelledby="versions-h">
                    <h2 class="ix-procsec" id="versions-h">Versions</h2>
                    <ol class="ix-procversions">
                        @foreach ($versions as $v)
                            <li>
                                <a href="{{ route('business.processes.version', [$team, $process, $v->number]) }}">Version {{ $v->number }}</a>
                                @if ($v->id === $process->current_version_id)<span class="ix-chip ix-chip--done">In use</span>@endif
                                <span class="ix-hint">{{ $v->approved_at?->format('j M Y') }}@if ($v->change_summary): {{ \Illuminate\Support\Str::limit($v->change_summary, 80) }}@endif</span>
                            </li>
                        @endforeach
                    </ol>
                    @if ($process->sourceTemplate)
                        <p class="ix-hint">Copied from the template @if ($process->sourceTemplate->isPublished())<a href="{{ route('business.processes.template', [$team, $process->sourceTemplate]) }}">{{ $process->sourceTemplate->title }}</a>@else{{ $process->sourceTemplate->title }}@endif, version {{ $process->source_template_version }}.</p>
                    @endif
                    @if ($process->sourceSolution)
                        <p class="ix-hint">Made from the solution <a href="{{ route('solutions.view', ['id' => $process->source_solution_id]) }}">{{ $process->sourceSolution->solution_title }}</a>.</p>
                    @endif
                </section>

                @php($docHere = $document !== null && $document->id === $version->id)
                @if ($process->files_document_url || $documentsOn)
                    <section aria-labelledby="document-h" class="ix-vgap">
                        <h2 class="ix-procsec" id="document-h">Procedure document</h2>
                        @if ($docHere && $document->files_status === \App\Services\Processes\ProcessDocuments::SENDING)
                            <p class="ix-hint">Saving version {{ $version->number }} to the business's Dot.Files library. It should be there within a minute.</p>
                        @elseif ($docHere && $document->files_status === \App\Services\Processes\ProcessDocuments::FILED)
                            <p class="ix-hint">Version {{ $version->number }} is saved in the business's Dot.Files library, in the Procedures folder. Each approved version is added there as the next version of the same document.</p>
                        @elseif ($docHere && in_array($document->files_status, [\App\Services\Processes\ProcessDocuments::REFUSED, \App\Services\Processes\ProcessDocuments::UNREACHABLE], true))
                            <p class="ix-alert">{{ $document->files_note }}</p>
                        @else
                            <p class="ix-hint">Version {{ $version->number }} is not in Dot.Files.@if ($process->files_document_url) The document there holds an earlier version.@endif</p>
                        @endif
                        @if ($process->files_document_url)
                            <p class="ix-procside__form"><a class="ix-btn ix-btn--ghost ix-btn--sm" href="{{ $process->files_document_url }}" rel="noopener">Open in Dot.Files<span class="material-symbols-rounded" aria-hidden="true">open_in_new</span></a></p>
                        @endif
                        @if ($approves && $documentsOn && $process->isApproved() && ! ($docHere && in_array($document->files_status, [\App\Services\Processes\ProcessDocuments::SENDING, \App\Services\Processes\ProcessDocuments::FILED], true)))
                            <form method="POST" action="{{ route('business.processes.document', [$team, $process]) }}" class="ix-procside__form">
                                @csrf
                                <button type="submit" class="ix-btn ix-btn--sm"><span class="material-symbols-rounded" aria-hidden="true">description</span>{{ $docHere ? 'Try again' : 'Save it to Dot.Files' }}</button>
                            </form>
                        @endif
                    </section>
                @endif

                @if ($process->start_form_id !== null || ($formStartsOn && $approves && $process->isApproved()))
                    <section aria-labelledby="form-start-h" class="ix-vgap">
                        <h2 class="ix-procsec" id="form-start-h">Started by a form</h2>
                        @if ($process->start_form_id !== null)
                            <p class="ix-hint">Each new copy of {{ $process->start_form_title }} in Dot.Forms starts a run of this process. InfoDot gets a link to the copy, never the answers.@if (! $formStartsOn) Starting runs from forms is switched off for now, so copies start nothing.@endif</p>
                        @else
                            <p class="ix-hint">Choose one of the business's forms in Dot.Forms. Each new copy of it will start a run of this process in your name.</p>
                        @endif
                        @error('form_id')<p class="ix-alert">{{ $message }}</p>@enderror
                        @if ($approves && $formStartsOn && $process->isApproved())
                            @if ($choosingForm && $startForms === null)
                                <p class="ix-alert">Dot.Forms could not be asked for the forms. Try again in a minute.</p>
                            @elseif ($choosingForm && $startForms === [])
                                <p class="ix-hint">You have no published forms in Dot.Forms that you can manage. Publish one there first.</p>
                            @elseif ($choosingForm)
                                <form method="POST" action="{{ route('business.processes.form', [$team, $process]) }}" class="ix-form ix-procside__form">
                                    @csrf
                                    <div class="ix-field">
                                        <label class="ix-label" for="start-form">Form</label>
                                        <select class="ix-select" id="start-form" name="form_id" required>
                                            @foreach ($startForms as $f)<option value="{{ $f['id'] }}" @selected($f['id'] === $process->start_form_id)>{{ $f['title'] }}</option>@endforeach
                                        </select>
                                    </div>
                                    <button type="submit" class="ix-btn ix-btn--sm">Link this form</button>
                                </form>
                            @else
                                <p class="ix-procside__form"><a class="ix-btn ix-btn--ghost ix-btn--sm" href="{{ route('business.processes.show', [$team, $process]) }}?form=choose#form-start-h">{{ $process->start_form_id !== null ? 'Choose another form' : 'Choose a form' }}</a></p>
                            @endif
                        @endif
                        @if ($approves && $process->start_form_id !== null)
                            <form method="POST" action="{{ route('business.processes.form.unlink', [$team, $process]) }}" class="ix-procside__form" data-confirm="Stop this form starting the process? Runs it already started are kept." data-confirm-label="Stop it">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Stop the form starting it</button>
                            </form>
                        @endif
                    </section>
                @endif

                @if ($canStartVersion && ! $draft && $process->isApproved())
                    <section aria-labelledby="level-h" class="ix-vgap">
                        <h2 class="ix-procsec" id="level-h">Level</h2>
                        <p class="ix-hint">Runs at {{ \App\Support\Processes\ProcessShape::levelName($version->level) }}. Another level starts a new draft; this version stays in use until the draft is approved.</p>
                        <form method="POST" action="{{ route('business.processes.draft.start', [$team, $process]) }}" class="ix-form ix-procside__form">
                            @csrf
                            <div class="ix-field">
                                <label class="ix-label" for="s-level">Level</label>
                                <select class="ix-select" id="s-level" name="level">
                                    @foreach (\App\Support\Processes\ProcessShape::LEVELS as $key => $l)<option value="{{ $key }}" @selected($version->level === $key)>{{ $l['name'] }}: {{ $l['about'] }}</option>@endforeach
                                </select>
                            </div>
                            <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--sm">Make a draft at this level</button></div>
                        </form>
                    </section>
                @endif

                @if ($weekOn && $approves && $process->isApproved())
                    @include('business.processes._repeat')
                @endif

                @if ($approves || ((int) $process->owner_id === (int) auth()->id() && $process->reviewIsDue()))
                    <section aria-labelledby="settings-h" class="ix-vgap">
                        <h2 class="ix-procsec" id="settings-h">Owner and review</h2>
                        @if ($process->isApproved() && $process->review_months)
                            <form method="POST" action="{{ route('business.processes.reviewed', [$team, $process]) }}" class="ix-procside__form">
                                @csrf
                                <p class="ix-hint">Reviewed and still right? The next review moves on {{ $process->review_months }} months.</p>
                                <button type="submit" class="ix-btn ix-btn--sm"><span class="material-symbols-rounded" aria-hidden="true">check</span>Mark as reviewed</button>
                            </form>
                        @endif
                        @if ($approves)
                            <form method="POST" action="{{ route('business.processes.settings', [$team, $process]) }}" class="ix-form ix-procside__form">
                                @csrf
                                <div class="ix-field">
                                    <label class="ix-label" for="s-owner">Owner</label>
                                    <select class="ix-select" id="s-owner" name="owner_id">
                                        <option value="">Nobody</option>
                                        @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) $process->owner_id === (int) $o->id)>{{ $o->name }}</option>@endforeach
                                    </select>
                                    @error('owner_id')<p class="ix-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="ix-field">
                                    <label class="ix-label" for="s-review">Review it every</label>
                                    <select class="ix-select" id="s-review" name="review_months">
                                        <option value="">No review</option>
                                        @foreach (\App\Models\BusinessProcess::REVIEW_MONTHS as $m)<option value="{{ $m }}" @selected((int) $process->review_months === $m)>{{ $m }} months</option>@endforeach
                                    </select>
                                </div>
                                <div class="ix-field">
                                    <label class="ix-label" for="s-cat">Area of the business</label>
                                    <input class="ix-input" id="s-cat" name="category" type="text" maxlength="60" value="{{ $process->category }}">
                                </div>
                                <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--sm">Save</button></div>
                            </form>
                            @if ($process->isApproved())
                                <form method="POST" action="{{ route('business.processes.retire', [$team, $process]) }}" class="ix-procside__form" data-confirm="Retire this process? Open runs can still be finished, but no new run can start." data-confirm-label="Retire it">
                                    @csrf
                                    <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Retire the process</button>
                                </form>
                            @elseif ($process->isRetired())
                                <form method="POST" action="{{ route('business.processes.restore', [$team, $process]) }}" class="ix-procside__form">
                                    @csrf
                                    <button type="submit" class="ix-btn ix-btn--sm">Bring it back into use</button>
                                </form>
                            @endif
                        @endif
                    </section>
                @endif

                <section aria-labelledby="history-h" class="ix-vgap">
                    <h2 class="ix-procsec" id="history-h">History</h2>
                    <ol class="ix-prochistory">
                        @foreach ($events as $e)
                            <li>
                                <span>{{ $e->user?->name ?? 'Someone who has left' }}: {{ mb_strtolower(mb_substr($e->label(), 0, 1)).mb_substr($e->label(), 1) }}@if (isset($e->detail['version'])) (version {{ $e->detail['version'] }})@endif @if (isset($e->detail['step'])) (step {{ $e->detail['step'] }})@endif</span>
                                <time class="ix-hint" datetime="{{ $e->created_at->toIso8601String() }}">{{ $e->created_at->format('j M Y, H:i') }}</time>
                            </li>
                        @endforeach
                    </ol>
                </section>
            </aside>
        </div>
    @endif
</x-app-layout>
