<x-app-layout :title="$goal->title.': '.$team->name">
    @php($latest = $goal->latest())
    @php($share = $goal->share())
    @php($F = fn ($v) => \App\Models\BusinessGoal::figure($v))
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $goal->title }}</h1>
            <p class="ix-procstate">
                From {{ $F($goal->start_value) }} to {{ $F($goal->target_value) }} {{ $goal->unit }} by {{ $goal->due_on->format('j F Y') }}.
                Owner: {{ $goal->owner?->name ?? 'nobody yet' }}.
                @if ($goal->status === \App\Models\BusinessGoal::ACHIEVED)
                    <span class="ix-chip ix-chip--done">Reached</span>
                @elseif ($goal->status === \App\Models\BusinessGoal::CLOSED)
                    <span class="ix-chip">Closed</span>
                @elseif ($goal->due_on->lt(\App\Support\Processes\Rhythm::today()))
                    <span class="ix-chip ix-chip--open">Past its date</span>
                @endif
            </p>
        </div>
        <div class="ix-actions"><a class="ix-btn" href="{{ route('business.goals', $team) }}">All goals</a></div>
    </div>

    @include('business.processes._flash')

    @unless ($goal->isOpen())
        <p class="ix-alert">Closed by {{ $goal->closer?->name ?? 'someone no longer here' }} on {{ $goal->closed_at?->format('j F Y') }}.@if ($goal->closed_note) “{{ $goal->closed_note }}”@endif</p>
    @endunless

    <div class="ix-procpage">
        <div class="ix-procpage__main">
            <section aria-labelledby="progress-h">
                <h2 class="ix-procsec" id="progress-h">Progress</h2>
                @if ($latest === null)
                    <p class="ix-hint">No figure entered yet. Progress is measured from the figures you enter.</p>
                @else
                    <ul class="ix-meter" data-goal-progress>
                        <li>
                            <span>Latest: {{ $F($latest->value) }} {{ $goal->unit }}, for {{ $latest->recorded_on->format('j F Y') }}</span>
                            <span class="ix-meter__bar" aria-hidden="true"><span style="width: {{ $share ?? 0 }}%"></span></span>
                            <b>{{ $share ?? 0 }}%</b>
                        </li>
                    </ul>
                    <p class="ix-hint">How far the latest figure has moved from the starting figure towards the target. It is worked out only from the figures entered here.</p>
                @endif

                @if ($canRecord && $goal->isOpen())
                    <form method="POST" action="{{ route('business.goals.record', [$team, $goal]) }}" class="ix-panel ix-form ix-vgap">
                        <div class="ix-panel__head"><h3 id="record-h">Enter a figure</h3></div>
                        <div class="ix-panel__body">
                            @csrf
                            <div class="ix-field">
                                <label class="ix-label" for="f-value">The figure, in {{ $goal->unit }}</label>
                                <input class="ix-input ix-input--narrow" id="f-value" name="value" type="number" step="0.01" required inputmode="decimal" value="{{ old('value') }}">
                                @error('value')<p class="ix-error">{{ $message }}</p>@enderror
                            </div>
                            <div class="ix-field">
                                <label class="ix-label" for="f-on">For the day</label>
                                <input class="ix-input ix-input--narrow" id="f-on" name="recorded_on" type="date" required max="{{ \App\Support\Processes\Rhythm::today()->toDateString() }}" value="{{ old('recorded_on', \App\Support\Processes\Rhythm::today()->toDateString()) }}">
                                @error('recorded_on')<p class="ix-error">{{ $message }}</p>@enderror
                            </div>
                            <div class="ix-field">
                                <label class="ix-label" for="f-note">Where it comes from <span class="ix-hint">(optional)</span></label>
                                <input class="ix-input" id="f-note" name="note" type="text" maxlength="500" value="{{ old('note') }}" placeholder="November management accounts">
                            </div>
                            <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary">Save the figure</button></div>
                        </div>
                    </form>
                @endif

                @if ($goal->entries->isNotEmpty())
                    <div class="ix-tablewrap ix-vgap">
                        <table class="ix-table" data-goal-entries>
                            <caption class="ix-hint">Every figure entered, newest first. Figures are never changed or removed.</caption>
                            <thead><tr><th scope="col">For</th><th scope="col" class="num">Figure</th><th scope="col">Where it comes from</th><th scope="col">Entered by</th></tr></thead>
                            <tbody>
                                @foreach ($goal->entries as $e)
                                    <tr>
                                        <td>{{ $e->recorded_on->format('j M Y') }}</td>
                                        <td class="num">{{ $F($e->value) }}</td>
                                        <td class="muted">{{ $e->note ?? '' }}</td>
                                        <td class="muted">{{ $e->enterer?->name ?? 'Someone no longer here' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="ix-vgap" aria-labelledby="processes-h">
                <h2 class="ix-procsec" id="processes-h">Processes that support it</h2>
                @if ($facts === [])
                    <p class="ix-hint">None linked yet.@if ($canSet) Link the processes that help reach the goal, below.@endif</p>
                @else
                    <p class="ix-hint">What InfoDot knows from your processes since the goal was set. It shows the work done, not what caused the figures.</p>
                    <ul class="ix-ws-list" data-goal-processes>
                        @foreach ($facts as $f)
                            <li>
                                @if ($f['process'])
                                    <a class="ix-ws-list__name" href="{{ route('business.processes.show', [$team, $f['process']]) }}">{{ $f['template']->title }}</a>
                                @else
                                    <a class="ix-ws-list__name" href="{{ route('business.processes.template', [$team, $f['template']]) }}">{{ $f['template']->title }}</a>
                                @endif
                                <span class="ix-ws-list__why">
                                    @if (! $f['process'])
                                        {{ $f['in_place'] ? 'You said this is in place.' : ($f['gap'] === null ? 'Not adopted yet.' : $f['gap'].'.') }}
                                    @elseif (! $f['adopted'])
                                        Adopted as a draft, not approved yet.
                                    @else
                                        {{ $f['finished'] }} {{ \Illuminate\Support\Str::plural('run', $f['finished']) }} finished since the goal was set, {{ $f['on_time'] }} with every step done by its date.@if ($f['late_steps'] > 0) {{ $f['late_steps'] }} {{ \Illuminate\Support\Str::plural('step', $f['late_steps']) }} late now.@endif
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($platforms !== [])
                    <p class="ix-hint">The work for this goal is usually done in {{ \Illuminate\Support\Arr::join($platforms, ', ', ' and ') }}.</p>
                @endif
            </section>
        </div>

        @if ($canSet)
            <aside class="ix-procpage__side" aria-label="Manage this goal">
                <section aria-labelledby="link-h">
                    <h2 class="ix-procsec" id="link-h">Linked processes</h2>
                    <form method="POST" action="{{ route('business.goals.link', [$team, $goal]) }}" class="ix-form ix-procside__form">
                        @csrf
                        @foreach ($goal->templates as $t)
                            <label class="ix-check"><input type="checkbox" name="templates[]" value="{{ $t->id }}" checked><span class="ix-check__text">{{ $t->title }}</span></label>
                        @endforeach
                        @foreach ($suggested as $t)
                            <label class="ix-check"><input type="checkbox" name="templates[]" value="{{ $t->id }}"><span class="ix-check__text">{{ $t->title }} <span class="ix-hint">(suggested)</span></span></label>
                        @endforeach
                        <div class="ix-field">
                            <label class="ix-label" for="l-add">Add another from the library</label>
                            <select class="ix-select" id="l-add" name="templates[]">
                                <option value="">None</option>
                                @foreach ($library as $t)
                                    @unless ($goal->templates->contains('id', $t->id) || $suggested->contains('id', $t->id))
                                        <option value="{{ $t->id }}">{{ $t->title }}</option>
                                    @endunless
                                @endforeach
                            </select>
                        </div>
                        <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--sm">Save</button></div>
                    </form>
                </section>

                <section class="ix-vgap" aria-labelledby="settings-h">
                    <h2 class="ix-procsec" id="settings-h">Owner and date</h2>
                    <form method="POST" action="{{ route('business.goals.update', [$team, $goal]) }}" class="ix-form ix-procside__form">
                        @csrf
                        <div class="ix-field">
                            <label class="ix-label" for="s-title">The goal</label>
                            <input class="ix-input" id="s-title" name="title" type="text" required minlength="3" maxlength="160" value="{{ $goal->title }}">
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="s-owner">Owner</label>
                            <select class="ix-select" id="s-owner" name="owner_id">
                                <option value="">Nobody yet</option>
                                @foreach ($members as $m)
                                    <option value="{{ $m->id }}" @selected($goal->owner_id === $m->id)>{{ $m->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="s-due">By</label>
                            <input class="ix-input ix-input--narrow" id="s-due" name="due_on" type="date" required value="{{ $goal->due_on->toDateString() }}">
                        </div>
                        <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--sm">Save</button></div>
                    </form>
                </section>

                <section class="ix-vgap" aria-labelledby="close-h">
                    @if ($goal->isOpen())
                        <h2 class="ix-procsec" id="close-h">Close the goal</h2>
                        <form method="POST" action="{{ route('business.goals.close', [$team, $goal]) }}" class="ix-form ix-procside__form">
                            @csrf
                            <fieldset class="ix-field">
                                <legend class="ix-label">Was it reached?</legend>
                                <label class="ix-check"><input type="radio" name="outcome" value="achieved" required><span class="ix-check__text">Yes, reached</span></label>
                                <label class="ix-check"><input type="radio" name="outcome" value="not_achieved"><span class="ix-check__text">No, closing it anyway</span></label>
                            </fieldset>
                            <div class="ix-field">
                                <label class="ix-label" for="c-note">A note <span class="ix-hint">(optional)</span></label>
                                <input class="ix-input" id="c-note" name="note" type="text" maxlength="500">
                            </div>
                            <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--sm">Close it</button></div>
                        </form>
                    @else
                        <h2 class="ix-procsec" id="close-h">Closed</h2>
                        <form method="POST" action="{{ route('business.goals.reopen', [$team, $goal]) }}" class="ix-procside__form">
                            @csrf
                            <button type="submit" class="ix-btn ix-btn--sm">Reopen it</button>
                        </form>
                    @endif
                </section>
            </aside>
        @endif
    </div>
</x-app-layout>
