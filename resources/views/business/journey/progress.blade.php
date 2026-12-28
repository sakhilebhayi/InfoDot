@php
    $p = $progress;
    $missing = array_keys(array_filter($p['essentials']));
@endphp
<x-app-layout :title="'Progress: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">How far {{ $team->name }} has come</h1>
            <p class="ix-lede">What the business has established, what it is working on and what is still outstanding, level by level. This shows how far the business has developed, not whether it will succeed. Processes you set aside as not for you never count against it.</p>
        </div>
        <p class="ix-proctally" aria-label="{{ $p['established'] }} of {{ $p['counted'] }} processes established"><b>{{ $p['established'] }}</b> of {{ $p['counted'] }} established</p>
    </div>

    <div class="ix-jprog" data-journey-progress>
        <section class="ix-jprog__now" aria-labelledby="jprog-now-h">
            <h2 class="ix-procsec" id="jprog-now-h">What to prioritise</h2>
            {{-- Phase D: library processes recommended from what the business said about itself, each with its reason. --}}
            @if ($recommended !== null)
                @if ($recommended['items'] !== [])
                    @foreach (collect($recommended['items'])->groupBy('priority') as $priority => $items)
                        <h3 class="ix-jprog__sub">{{ $items->first()['priority_label'] }}</h3>
                        <ul class="ix-ws-list" data-recommended="{{ $priority }}">
                            @foreach ($items as $item)
                                <li><a class="ix-ws-list__name" href="{{ $item['url'] }}">{{ $item['template']->title }}</a><span class="ix-ws-list__why">{{ $item['reason'] }}</span></li>
                            @endforeach
                        </ul>
                    @endforeach
                @endif
                @if ($recommended['questions'] !== [])
                    <h3 class="ix-jprog__sub">To recommend more, tell us</h3>
                    <ul class="ix-ws-list" data-recommend-questions>
                        @foreach ($recommended['questions'] as $q)
                            <li>
                                @if ($canManage)
                                    <a class="ix-ws-list__name" href="{{ $q['where'] === 'business' ? route('business.edit', $team) : route('journey.discovery').'#ask-'.$q['fact'] }}">{{ $q['ask'] }}</a>
                                @else
                                    <span class="ix-ws-list__name">{{ $q['ask'] }}</span>
                                @endif
                                <span class="ix-ws-list__why">The answer decides whether to suggest {{ $q['for_words'] }}.@unless ($canManage) The owner or an administrator can answer it.@endunless</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($recommended['items'] === [] && $recommended['questions'] === [])
                    <p class="ix-hint">Nothing to recommend from what the business has told us. Every process that fits is already in place, being worked on or set aside.</p>
                @endif
                <h3 class="ix-jprog__sub">Next at your level</h3>
            @endif
            @if ($p['focus'])
                <p class="ix-jprog__focus" data-progress-focus><a href="{{ $p['focus']['url'] }}">{{ $p['focus']['title'] }}</a> <span>the next process outstanding in {{ $p['focus']['level'] }}</span></p>
            @else
                <p class="ix-hint">Every process at your level and beyond is established, being worked on or set aside.</p>
            @endif
            @if ($p['attention'] !== [])
                <h3 class="ix-jprog__sub">Needs attention</h3>
                <ul class="ix-ws-list" data-progress-attention>
                    @foreach ($p['attention'] as $item)
                        <li class="is-urgent"><a class="ix-ws-list__name" href="{{ $item['url'] }}">{{ $item['title'] }}</a><span class="ix-ws-list__why">{{ $item['why'] }}</span></li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Phase E: the business's open goals, each with the latest figure entered. --}}
        @if ($goals !== null)
            <section aria-labelledby="jprog-goals-h">
                <h2 class="ix-procsec" id="jprog-goals-h">Goals <a class="ix-hint" href="{{ route('business.goals', $team) }}">All goals</a></h2>
                @if ($goals->isEmpty())
                    <p class="ix-hint">No open goals.@if ($canManage) <a href="{{ route('business.goals.create', $team) }}">Set one</a>, such as increasing monthly sales, and link the processes that support it.@endif</p>
                @else
                    <ul class="ix-meter" data-progress-goals>
                        @foreach ($goals as $g)
                            <li>
                                <span><a href="{{ route('business.goals.show', [$team, $g]) }}">{{ $g->title }}</a></span>
                                <span class="ix-meter__bar" aria-hidden="true"><span style="width: {{ $g->share() ?? 0 }}%"></span></span>
                                <b>{{ $g->latest() ? $g->share().'%' : 'No figure yet' }}</b>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @if ($milestones !== null)
            <section aria-labelledby="jprog-milestones-h" data-milestones>
                <h2 class="ix-procsec" id="jprog-milestones-h">Milestones <a class="ix-hint" href="{{ route('business.activity', $team) }}">Whole history</a></h2>
                @if ($milestones->isEmpty())
                    <p class="ix-hint">None yet. The first time you finish a process, confirm that one worked, reach a goal or finish a level, it is kept here.</p>
                @else
                    <ul class="ix-ws-list">
                        @foreach ($milestones->take(8) as $m)
                            <li data-known="{{ $m->known }}"><span class="ix-ws-list__name">{{ $m->title }}</span><span class="ix-ws-list__why">{{ \App\Models\BusinessMilestone::KNOWN[$m->known] }}, <time datetime="{{ $m->reached_at->toDateString() }}">{{ $m->reached_at->format('j F Y') }}</time></span></li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <section aria-labelledby="jprog-levels-h">
            <h2 class="ix-procsec" id="jprog-levels-h">Level by level</h2>
            <ol class="ix-jprog__levels">
                @foreach ($p['levels'] as $n => $level)
                    <li data-progress-level="{{ $n }}" @if ($n === $p['current']) aria-current="step" @endif>
                        <details @if ($n === $p['current']) open @endif>
                            <summary>
                                <span class="ix-jprog__name"><span class="ix-jdesk__lvl">{{ $n }}</span> {{ $level['name'] }}@if ($n === $p['current']) <span class="ix-chip ix-chip--info">Your level</span>@endif</span>
                                <span class="ix-jprog__tally">{{ count($level['established']) }} established, {{ count($level['working']) }} in progress, {{ count($level['outstanding']) }} outstanding{{ $level['set_aside'] > 0 ? ', '.$level['set_aside'].' set aside' : '' }}{{ $level['optional'] > 0 ? ', '.$level['optional'].' optional' : '' }}</span>
                            </summary>
                            <p class="ix-hint">{{ $level['about'] }}</p>
                            @if ($s = $standing[$n] ?? null)
                                <p data-level-standing>
                                    @if ($s['finished'])
                                        <strong>This level is finished.</strong> Everything it needs is settled, and you confirmed that it worked.@if ($n === $p['current'] && isset($p['levels'][$n + 1])) <a href="{{ route('business.journey.setup', $team) }}">Move to level {{ $n + 1 }}, {{ $p['levels'][$n + 1]['name'] }}</a> when you are ready.@endif
                                    @else
                                        To finish this level: {{ implode(', and ', $s['asks']) }}.
                                    @endif
                                </p>
                            @endif
                            <div class="ix-jprog__cols">
                                @foreach (['established' => 'Established', 'working' => 'Working on', 'outstanding' => 'Outstanding'] as $key => $label)
                                    <div>
                                        <h3 class="ix-jprog__sub">{{ $label }}</h3>
                                        @if ($level[$key] === [])
                                            <p class="ix-hint">None.</p>
                                        @else
                                            <ul>
                                                @foreach ($level[$key] as $item)
                                                    <li><a href="{{ $item['url'] }}">{{ $item['title'] }}</a>@if (($item['note'] ?? '') !== '')<span>{{ $item['note'] }}</span>@endif</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    </li>
                @endforeach
            </ol>
            <p class="ix-hint"><a href="{{ route('business.journey.setup', $team) }}">Change what is already in place</a>, or set a process aside if it does not apply to the business.</p>
        </section>

        <section aria-labelledby="jprog-found-h">
            <h2 class="ix-procsec" id="jprog-found-h">Foundations</h2>
            <dl class="ix-jprog__found">
                <div>
                    <dt>Company page</dt>
                    <dd>
                        @if ($missing === [])
                            Complete: a description, an industry, a way to contact it and a logo.
                        @else
                            Still to add: {{ implode(', ', $missing) }}.
                            @if ($canManage) <a href="{{ route('business.edit', $team) }}">Edit the business page</a>@endif
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>People</dt>
                    <dd>{{ $p['people'] }} {{ \Illuminate\Support\Str::plural('person', $p['people']) }} in the company.</dd>
                </div>
                <div>
                    <dt>Dot platforms in use</dt>
                    <dd>{{ $p['platforms'] === [] ? 'None yet. Only switch on what the business needs.' : implode(', ', $p['platforms']).'.' }}</dd>
                </div>
            </dl>
        </section>
    </div>
</x-app-layout>
