@props(['desk', 'team'])
@php
    use App\Support\Processes\ProcessShape;
    $level = $desk['levels'][$desk['current']];
    $next = $desk['next'];
    $items = collect($desk['items']);
    $shown = $items->where('state', '!=', 'not_for_us');
    $notForUs = $items->where('state', 'not_for_us');
    $access = app(\App\Services\Processes\ProcessAccess::class);
@endphp
{{-- Business journey, Phase C2: the journey on the desk, behind the journey desk switch. The current level first, one step up next, and
     every process of the level in a ledger with where the company stands on it. --}}
<section class="ix-panel ix-jdesk" aria-labelledby="jdesk-h" data-journey-desk>
    <div class="ix-panel__body">
        <div class="ix-jdesk__head">
            <div>
                <h2 class="ix-h2" id="jdesk-h">Your business journey</h2>
                <p class="ix-hint">Level {{ $desk['current'] }} of {{ count(ProcessShape::JOURNEY_LEVELS) }}: {{ $level['about'] }}</p>
            </div>
            <p class="ix-proctally"><b>{{ $desk['current'] }}</b> {{ $level['name'] }}</p>
        </div>

        @if (! empty($desk['next_steps']))
            <section class="ix-jnext" aria-labelledby="jnext-h">
                <h3 class="ix-h3" id="jnext-h">Your next steps</h3>
                <ol class="ix-jnext__list">
                    @foreach ($desk['next_steps'] as $item)
                        <li data-next-kind="{{ $item['kind'] }}">
                            <a class="ix-jdesk__name" href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                            <span class="ix-jdesk__area">{{ $item['why'] }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        <x-progress.bar label="This level" :value="$level['done']" :max="max(1, $level['counted'])" :value-text="$level['done'].' of '.$level['counted'].' processes in place'" size="sm" />

        @if ($next)
            @php $run = $next->run; @endphp
            <div class="ix-jdesk__next" data-journey-next>
                <h3 class="ix-h3">Up next: {{ $next->title }}</h3>
                <p class="ix-hint">Step {{ $next->position }} of {{ $run->process->name }}{{ $next->assignee_id === auth()->id() ? ', given to you' : '' }}.</p>
                <div class="ix-actions">
                    @if ($access->canTick(auth()->user(), $next))
                        <form method="POST" action="{{ route('business.processes.step.done', [$team, $run, $next]) }}">
                            @csrf
                            <button type="submit" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">check</span>Mark done</button>
                        </form>
                    @endif
                    @if ($action = \App\Support\Processes\PlatformActions::link($next->platform_action, auth()->user(), $team))
                        <a class="ix-btn ix-btn--ghost" href="{{ $action['url'] }}"><span class="material-symbols-rounded" aria-hidden="true">{{ $action['held'] ? 'open_in_new' : 'info' }}</span>{{ $action['text'] }}</a>
                    @endif
                    <a class="ix-btn ix-btn--ghost" href="{{ route('business.processes.run', [$team, $run]) }}#step-{{ $next->position }}">Open the step</a>
                    <a class="ix-btn ix-btn--ghost" href="{{ route('seek', ['step' => $next->id]) }}"><span class="material-symbols-rounded" aria-hidden="true">forum</span>I'm stuck</a>
                </div>
            </div>
        @endif

        @if ($items->isEmpty())
            <p class="ix-jdesk__empty">No processes for this level are published in the library yet. <a href="{{ route('business.journey.setup', $team) }}">Choose another level</a>.</p>
        @elseif ($shown->isEmpty())
            <p class="ix-jdesk__empty">Every process of this level is set aside as not for you. <a href="{{ route('business.journey.setup', $team) }}">Check where you stand</a> to move on.</p>
        @else
            <ol class="ix-jdesk__list">
                @foreach ($shown as $item)
                    @php $t = $item['template']; $p = $item['process']; @endphp
                    <li class="ix-jdesk__row" data-journey-item="{{ $t->slug }}" data-state="{{ $item['state'] }}">
                        <div class="ix-jdesk__what">
                            <a class="ix-jdesk__name" href="{{ $p ? route('business.processes.show', [$team, $p]) : route('business.processes.template', [$team, $t]) }}">{{ $t->title }}</a>
                            <span class="ix-jdesk__area">{{ $t->functionName() }}</span>
                        </div>
                        <div class="ix-jdesk__state">
                            @if ($item['state'] === 'done')
                                    <span class="ix-chip ix-chip--done">Done</span>
                            @elseif ($item['state'] === 'in_place')
                                    <span class="ix-chip ix-chip--done">{{ $item['answer']->answer === 'informal' ? 'Done informally' : 'Already in place' }}</span>
                            @elseif ($item['state'] === 'running')
                                    <span class="ix-jdesk__count">{{ $item['steps_done'] }} of {{ $item['steps_total'] }} steps</span>
                                    <a class="ix-btn ix-btn--ghost ix-btn--sm" href="{{ route('business.processes.run', [$team, $item['run']]) }}">Continue</a>
                            @elseif ($item['state'] === 'ready')
                                    <span class="ix-chip ix-chip--info">Approved</span>
                                    <a class="ix-btn ix-btn--ghost ix-btn--sm" href="{{ route('business.processes.show', [$team, $p]) }}">Start a run</a>
                            @elseif ($item['state'] === 'draft')
                                    <span class="ix-chip ix-chip--open">{{ $p->draft?->submitted_at ? 'Waiting for approval' : 'Draft' }}</span>
                                    <a class="ix-btn ix-btn--ghost ix-btn--sm" href="{{ route('business.processes.draft', [$team, $p]) }}">Open</a>
                            @else
                                    @if ($desk['can_start'])
                                        <form method="POST" action="{{ route('business.journey.start', [$team, $t]) }}">
                                            @csrf
                                            <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Start this process</button>
                                        </form>
                                    @else
                                        <span class="ix-jdesk__count">Not started</span>
                                    @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($notForUs->isNotEmpty())
            <details class="ix-jdesk__aside">
                <summary>Not for this business ({{ $notForUs->count() }})</summary>
                <ul>
                    @foreach ($notForUs as $item)
                        <li>{{ $item['template']->title }}@if ($item['answer']?->reason): {{ $item['answer']->reason }}@endif</li>
                    @endforeach
                </ul>
            </details>
        @endif

        <ol class="ix-jdesk__levels" aria-label="Journey levels">
            @foreach ($desk['levels'] as $n => $lv)
                <li @if ($n === $desk['current']) aria-current="step" @endif>
                    <a href="{{ route('business.journey.setup', [$team, 'level' => $n]) }}"><span class="ix-jdesk__lvl">{{ $n }}</span> {{ $lv['name'] }}</a>
                    <span class="ix-jdesk__count">{{ $lv['done'] }} of {{ $lv['counted'] }}</span>
                </li>
            @endforeach
        </ol>
        <p class="ix-hint"><a href="{{ route('business.journey.progress', $team) }}" data-progress-link>How far the business has come</a>, level by level. <a href="{{ route('business.journey.setup', $team) }}">Where we stand</a>: change what is already in place, or choose another level.</p>
    </div>
</section>
