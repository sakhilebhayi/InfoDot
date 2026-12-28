@php
    $done = $run->steps->whereNotNull('done_at')->count();
    $total = $run->steps->count();
    $me = auth()->user();
@endphp
<x-app-layout :title="($run->label ?? 'Run').', '.$process->name">
    <a class="ix-back" href="{{ route('business.processes.show', [$team, $process]) }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>{{ $process->name }}</a>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $run->label ?? 'Run of '.$run->created_at->format('j M Y') }}</h1>
            <p class="ix-procstate">
                @if ($run->isOpen())<span class="ix-chip ix-chip--info">Open</span>
                @elseif ($run->status === 'done')<span class="ix-chip ix-chip--done">Finished {{ $run->completed_at?->format('j M Y') }}</span>
                @else<span class="ix-chip">Cancelled {{ $run->cancelled_at?->format('j M Y') }}</span>@endif
                <span>Following version {{ $run->version->number }}</span>
                <span>Started {{ $run->created_at->format('j M Y') }}@if ($run->starter) by {{ $run->starter->name }}@endif</span>
            </p>
            @if (\App\Services\Enquiries\EnquiryProcesses::startedFrom($run))
                <p class="ix-hint">Started from a customer enquiry.@if ($enquiry) <a href="{{ route('business.inbox.show', [$team, $enquiry]) }}">Open the enquiry</a>.@endif</p>
            @elseif ($run->source !== null)
                <p class="ix-hint">Started by a new copy of the form {{ $run->source_label }} in Dot.Forms.@if ($run->source_url) <a href="{{ $run->source_url }}" rel="noopener">See the copies in Dot.Forms</a>.@endif</p>
            @endif
        </div>
        <p class="ix-proctally" aria-label="{{ $done }} of {{ $total }} steps done"><b>{{ $done }}</b> of {{ $total }} done</p>
    </div>

    @include('business.processes._flash')

    @if ($trying)
        @include('business.processes._try')
    @endif

    @if ($worked && $worked['may'])
        @include('results._ask', ['said' => $worked['said'], 'action' => route('business.processes.run.worked', [$team, $run]), 'onlyMe' => false, 'steps' => $run->steps])
    @elseif ($worked && $worked['said'])
        <p class="ix-hint">{{ $worked['said']->words() }}, the business said on {{ $worked['said']->updated_at->format('j F Y') }}.</p>
    @endif

    @if ($stopped)
        @include('business.processes._try-stopped')
    @endif
    @if ($run->status === 'done' && app(\App\Services\Week\WeekFeature::class)->available())
        @if ($process->repeats)
            <p class="ix-hint ix-u-mb-24">It comes round {{ \App\Support\Processes\Rhythm::LABELS[$process->repeats] }}. The next one is on {{ $process->repeats_next_on->format('j F Y') }}.</p>
        @elseif ($process->isApproved() && $access->approves($me, $team) && ($usual = \App\Services\Week\Repeats::suggestion($process)))
            <p class="ix-alert">This usually comes round {{ \App\Support\Processes\Rhythm::LABELS[$usual['rhythm']] }}. <a href="{{ route('business.processes.show', [$team, $process]) }}#repeat">Set the next date</a> and it is offered again when it is due.</p>
        @endif
    @endif

    @if ($next !== null)
        @include('business.processes._next', ['next' => $next])
    @endif

    <ol class="ix-legs ix-proclegs ix-runlegs">
        @foreach ($run->steps as $step)
            @php
                $canTick = $access->canTick($me, $step);
                $held = $work->heldElsewhere($step);
                $sending = $work->isSending($step);
                $where = $step->platform ? $work->label($step->platform) : null;
            @endphp
            <li @class(['ix-leg', 'is-done' => $step->isDone(), 'is-late' => $step->isOverdue()]) id="step-{{ $step->position }}">
                <span class="ix-leg__no" aria-hidden="true"><span class="ix-leg__n">{{ str_pad((string) $step->position, 2, '0', STR_PAD_LEFT) }}</span><span class="material-symbols-rounded">check</span></span>
                <div class="ix-leg__body">
                    <h2 class="ix-leg__t"><span class="ix-sr">Step {{ $step->position }}: </span>{{ $step->title }}</h2>
                    @if ($step->instructions)<p class="ix-leg__line ix-procpre">{{ $step->instructions }}</p>@endif
                    <p class="ix-procfacts">
                        <span>{{ $step->assignee ? 'With '.$step->assignee->name : ($step->responsible_role ? 'Not given to anyone yet ('.mb_strtolower($roleNames[$step->responsible_role] ?? $step->responsible_role).')' : 'Not given to anyone yet') }}</span>
                        @if ($step->due_on)
                            @if ($step->isOverdue())<span class="ix-chip ix-chip--open">Overdue since {{ $step->due_on->format('j M') }}</span>@else<span>Due {{ $step->due_on->format('j M Y') }}</span>@endif
                        @endif
                        @if ($step->needs)<span>Have ready: {{ $step->needs }}</span>@endif
                        @if ($step->needs_approval)<span class="ix-chip ix-chip--info">Approval by the owner or an administrator</span>@endif
                    </p>

                    {{-- Phase C4, behind the journey desk switch: questions asked from this step, and "I'm stuck" while it is open. --}}
                    @if ($journeyDesk)
                        @php $asked = app(\App\Services\Journey\StuckQuestions::class)->asked($step); @endphp
                        @if ($asked->isNotEmpty())
                            <ul class="ix-jasked" aria-label="Questions asked about this step">
                                @foreach ($asked as $q)
                                    <li><a href="{{ route('questions.view', $q->id) }}">{{ $q->question }}</a> <span class="ix-hint">{{ \App\Services\Journey\StuckQuestions::standing($q) }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                    {{-- Phase C3, behind the journey desk switch: the Dot platform page this step opens. Opening it never ticks the step. --}}
                    @if ($journeyDesk && $run->isOpen() && ! $step->isDone())
                        <p class="ix-jaction">
                            @if ($action = \App\Support\Processes\PlatformActions::link($step->platform_action, $me, $team))
                                <a class="ix-btn ix-btn--ghost ix-btn--sm" href="{{ $action['url'] }}"><span class="material-symbols-rounded" aria-hidden="true">{{ $action['held'] ? 'open_in_new' : 'info' }}</span>{{ $action['text'] }}</a>
                            @endif
                            <a class="ix-btn ix-btn--ghost ix-btn--sm" href="{{ route('seek', ['step' => $step->id]) }}"><span class="material-symbols-rounded" aria-hidden="true">forum</span>I'm stuck, ask other businesses</a>
                        </p>
                    @endif

                    @if ($step->platform && ! $step->isDone())
                        @if ($sending && $before = $work->waitsFor($step))
                            <p class="ix-procwhere"><span class="ix-chip ix-chip--info">Waits for step {{ $before->position }}</span><span>Once that step is approved, {{ $where }} is asked for {{ \App\Services\Processes\StepWork::record($step->platform_kind) }}.</span></p>
                        @elseif ($sending)
                            <p class="ix-procwhere"><span class="ix-chip ix-chip--info">Sending to {{ $where }}</span>@if ($step->platform_note)<span>{{ $step->platform_note }}</span>@endif</p>
                        @elseif ($held)
                            <p class="ix-procwhere">
                                <span class="ix-chip ix-chip--info">{{ $step->platform_status === 'started' ? 'Started in '.$where : ucfirst(\App\Services\Processes\StepWork::record($step->platform_kind)).' in '.$where }}</span>
                                <span>Finishing it there ticks this step.</span>
                                @if ($step->platform_url)<a class="ix-btn ix-btn--ghost ix-btn--sm" href="{{ $step->platform_url }}" rel="noopener">Open in {{ $where }}<span class="material-symbols-rounded" aria-hidden="true">open_in_new</span></a>@endif
                            </p>
                        @elseif ($step->platform_note)
                            <p class="ix-procwhere"><span>{{ $step->platform_note }}</span></p>
                        @elseif (in_array($step->platform_status, ['open', 'started'], true))
                            <p class="ix-procwhere"><span>{{ $where }} is switched off for process steps, so this step is ticked here.</span></p>
                        @endif
                    @endif

                    @if ($step->isDone())
                        @if ($step->isNotApplicable())
                            <p class="ix-procdone">Not needed for this business, set aside by {{ $step->doer?->name ?? 'someone who has left' }}, {{ $step->done_at->format('j M Y') }}. Why: {{ $step->note }}</p>
                        @elseif ($step->platform_status === 'done')
                            <p class="ix-procdone">Finished in {{ $where }}@if ($step->doer) by {{ $step->doer->name }}@endif, {{ $step->done_at->format('j M Y, H:i') }}@if ($step->platform_url && $held). <a href="{{ $step->platform_url }}" rel="noopener">Open the {{ \App\Services\Processes\StepWork::noun($step->platform_kind) }}</a>@endif</p>
                        @else
                            <p class="ix-procdone">Done by {{ $step->doer?->name ?? 'someone who has left' }}, {{ $step->done_at->format('j M Y, H:i') }}@if ($step->note). Note: {{ $step->note }}@endif</p>
                        @endif
                        @if ($canTick)
                            <form method="POST" action="{{ route('business.processes.step.reopen', [$team, $run, $step]) }}">
                                @csrf
                                <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Reopen this step</button>
                            </form>
                        @endif
                    @elseif ($canTick)
                        <form method="POST" action="{{ route('business.processes.step.done', [$team, $run, $step]) }}" class="ix-procdo">
                            @csrf
                            <label class="ix-label" for="note-{{ $step->id }}">Note <span class="ix-hint">(optional)</span></label>
                            <input class="ix-input" id="note-{{ $step->id }}" name="note" type="text" maxlength="500">
                            <button type="submit" class="ix-btn ix-btn--primary ix-btn--sm"><span class="material-symbols-rounded" aria-hidden="true">check</span>{{ $step->needs_approval ? 'Approve and mark done' : 'Mark done' }}</button>
                        </form>
                    @elseif ($run->isOpen() && $step->needs_approval && $step->sign_off_asked_at === null && $journeyDesk && $access->canAskSignOff($me, $step))
                        <form method="POST" action="{{ route('business.processes.step.sign-off', [$team, $run, $step]) }}" class="ix-procdo">
                            @csrf
                            <p class="ix-hint">The owner or an administrator signs this step off.</p>
                            <button type="submit" class="ix-btn ix-btn--sm"><span class="material-symbols-rounded" aria-hidden="true">send</span>The work is done: ask for sign-off</button>
                        </form>
                    @elseif ($run->isOpen() && $step->needs_approval && $step->sign_off_asked_at === null)
                        <p class="ix-hint">Waiting for the owner or an administrator to approve.</p>
                    @endif

                    {{-- W5: a step waiting for information or blocked, with the reason, who said so and when. It stays open. --}}
                    @if ($step->isHeld())
                        <div class="ix-procwhere">
                            <span @class(['ix-chip', 'ix-chip--open' => $step->hold === \App\Models\ProcessRunStep::BLOCKED, 'ix-chip--info' => $step->hold !== \App\Models\ProcessRunStep::BLOCKED])>{{ \App\Models\ProcessRunStep::HOLDS[$step->hold] }}</span>
                            <span>{{ $step->hold_reason }} Said by {{ $step->holder?->name ?? 'someone who has left' }}, {{ $step->held_at?->format('j M Y') }}.</span>
                            @if ($journeyDesk && $access->canHold($me, $step))
                                <form method="POST" action="{{ route('business.processes.step.release', [$team, $run, $step]) }}">
                                    @csrf
                                    <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">{{ $step->hold === \App\Models\ProcessRunStep::BLOCKED ? 'It is no longer blocked' : 'The information arrived' }}</button>
                                </form>
                            @endif
                        </div>
                    @endif

                    @if (! $step->isDone() && $step->sign_off_asked_at !== null)
                        <p class="ix-procwhere"><span class="ix-chip ix-chip--info">Ready for sign-off</span><span>{{ $step->signOffAsker?->name ?? 'Someone who has left' }} said the work was done on {{ $step->sign_off_asked_at->format('j M Y') }}.</span></p>
                    @endif

                    @if ($journeyDesk && $access->canHold($me, $step))
                        <details class="ix-procgive">
                            <summary class="ix-btn ix-btn--ghost ix-btn--sm">{{ $step->isHeld() ? 'Change the reason' : 'Waiting or blocked?' }}</summary>
                            <form method="POST" action="{{ route('business.processes.step.hold', [$team, $run, $step]) }}" class="ix-procdo">
                                @csrf
                                <label class="ix-label" for="hold-{{ $step->id }}">This step is</label>
                                <select class="ix-select ix-select--auto" id="hold-{{ $step->id }}" name="hold">
                                    @foreach (\App\Models\ProcessRunStep::HOLDS as $value => $words)
                                        <option value="{{ $value }}" @selected($step->hold === $value)>{{ mb_strtolower($words) }}</option>
                                    @endforeach
                                </select>
                                <label class="ix-label" for="hold-why-{{ $step->id }}">Because</label>
                                <input class="ix-input" id="hold-why-{{ $step->id }}" name="reason" type="text" minlength="3" maxlength="500" required value="{{ $step->hold_reason }}" placeholder="The supplier has not sent the quote yet">
                                <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Save</button>
                            </form>
                        </details>
                    @endif

                    @if ($journeyDesk && $access->canMarkNotApplicable($me, $step))
                        <details class="ix-procgive">
                            <summary class="ix-btn ix-btn--ghost ix-btn--sm">Not needed for this business?</summary>
                            <form method="POST" action="{{ route('business.processes.step.not-applicable', [$team, $run, $step]) }}" class="ix-procdo">
                                @csrf
                                <label class="ix-label" for="na-{{ $step->id }}">Why it does not apply</label>
                                <input class="ix-input" id="na-{{ $step->id }}" name="reason" type="text" minlength="3" maxlength="500" required>
                                <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Set this step aside</button>
                            </form>
                        </details>
                    @endif

                    @if ($canManage && ! $step->isDone() && ! $held && ! $sending)
                        <form method="POST" action="{{ route('business.processes.step.assign', [$team, $run, $step]) }}" class="ix-procgive">
                            @csrf
                            <label class="ix-label" for="give-{{ $step->id }}">Give this step to</label>
                            <select class="ix-select ix-select--auto" id="give-{{ $step->id }}" name="assignee_id">
                                <option value="">Nobody</option>
                                @foreach ($members as $m)
                                    @if (! $step->needs_approval || $access->approves($m, $team))
                                        <option value="{{ $m->id }}" @selected((int) $step->assignee_id === (int) $m->id)>{{ $m->name }}</option>
                                    @endif
                                @endforeach
                            </select>
                            <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Give</button>
                        </form>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>

    {{-- Guided onboarding G1: a process that came from InfoDot's library says how far to trust it while it is being followed. --}}
    @if ($process->source_template_id !== null && app(\App\Services\Journey\JourneyFit::class)->on())<x-guidance.note class="ix-vgap" />@endif

    @if ($canManage)
        <form method="POST" action="{{ route('business.processes.run.cancel', [$team, $run]) }}" class="ix-procdanger" data-confirm="Cancel this run? Its steps and history are kept." data-confirm-label="Cancel the run" data-cancel-label="Keep it open">
            @csrf
            <button type="submit" class="ix-btn ix-btn--ghost ix-btn--danger ix-btn--sm">Cancel this run</button>
        </form>
    @endif
</x-app-layout>
