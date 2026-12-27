@php
    use App\Models\JourneyAnswer;
    use App\Models\JourneySetting;
    $levelInfo = $levels[$level];
    $currentName = $current.'. '.$levels[$current]['name'];
@endphp
<x-app-layout :title="'Business journey setup: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Where {{ $team->name }} stands</h1>
            <p class="ix-lede">Tell InfoDot what is already in place, so your business journey starts where you are. Answer one level at a time and change an answer whenever things change.</p>
        </div>
        <p class="ix-proctally" aria-label="Your level is {{ $currentName }}"><b>{{ $current }}</b> {{ $levels[$current]['name'] }}</p>
    </div>

    @include('business.processes._flash')

    <section class="ix-jset__top ix-vgap" aria-labelledby="{{ $kinds !== null ? 'jset-kind-h' : 'jset-level-h' }}">
        @if ($kinds !== null)
            <div data-journey-kind>
                <h2 class="ix-procsec" id="jset-kind-h">Kind of business</h2>
                @if ($kinds !== [])
                    <p><b>{{ implode(', ', array_column($kinds, 'name')) }}</b></p>
                    @foreach (array_filter(array_column($kinds, 'restricted')) as $restricted)<p class="ix-hint">{{ $restricted }}</p>@endforeach
                    @if ($waiting !== [])<p class="ix-hint">InfoDot's own process for {{ implode(' and ', array_map(\App\Support\SentenceStart::lower(...), $waiting)) }} is still being checked. Until then you have the general processes that fit this work.</p>@endif
                    @if (array_filter(array_column($kinds, 'start')) === [])<p class="ix-hint">InfoDot has no process written only for {{ count($kinds) === 1 ? 'this kind of business' : 'these kinds of business' }} yet. The general ones below were chosen for {{ count($kinds) === 1 ? 'it' : 'them' }}.</p>@endif
                @elseif ($words)
                    <p><b>{{ $words }}</b></p>
                    <p class="ix-hint">Not in the list yet, so this is the general journey.</p>
                @else
                    <p class="ix-hint">Not said yet, so this is the general journey. Once InfoDot knows, it leaves out what does not apply.</p>
                @endif
                @if ($canAnswer)<a class="ix-btn ix-btn--ghost ix-btn--sm" href="{{ route('business.journey.kind', $team) }}">{{ $kinds === [] ? 'Say what kind it is' : 'Change' }}</a>@endif
            </div>
        @endif
        <div>
            <h2 class="ix-procsec" id="jset-level-h">Your level</h2>
            <p class="ix-hint">
                @if ($settings->chosen_level !== null && $settings->chosen_level === $current)
                    Chosen by the owner. Your answers point to level {{ $suggested }}, {{ $levels[$suggested]['name'] }}.
                @elseif ($kinds !== null && $stage !== null)
                    You said: “{{ config('onboarding.stages.'.$stage) }}”. From there, your answers decide.
                @elseif ($kinds !== null)
                    From your answers. <a href="{{ route('journey.discovery') }}#ask-stage">Say where the business is now</a> to start at the right level.
                @else
                    From your answers: the first level with a process that is not yet in place.
                @endif
            </p>
            @if ($canAnswer)
                <form method="POST" action="{{ route('business.journey.setup.level', $team) }}" class="ix-procgive">
                    @csrf
                    <label class="ix-label" for="jset-choose">Work on level</label>
                    <select class="ix-select ix-select--auto" id="jset-choose" name="level">
                        <option value="" @selected($settings->chosen_level === null)>Follow my answers (level {{ $suggested }})</option>
                        @foreach ($levels as $n => $lv)
                            <option value="{{ $n }}" @selected($settings->chosen_level === $n)>{{ $n }}. {{ $lv['name'] }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Save</button>
                </form>
            @endif
        </div>

        <div>
            <h2 class="ix-procsec" id="jset-staff-h">Do you employ people?</h2>
            @if ($canAnswer)
                <form method="POST" action="{{ route('business.journey.setup.employs', $team) }}">
                    @csrf
                    <fieldset class="ix-choice" aria-labelledby="jset-staff-h">
                        @foreach (JourneySetting::EMPLOYS as $key => $label)
                            <label class="ix-choice__opt">
                                <input type="radio" name="employs" value="{{ $key }}" @checked($settings->employs === $key) required>
                                <span>{{ $label }}@if ($key === JourneySetting::NONE)<span class="ix-hint">The staff level stays hidden until this changes.</span>@endif</span>
                            </label>
                        @endforeach
                    </fieldset>
                    @error('employs')<p class="ix-error">{{ $message }}</p>@enderror
                    <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Save</button>
                </form>
            @else
                <p>{{ JourneySetting::EMPLOYS[$settings->employs] ?? 'Not answered yet.' }}</p>
            @endif
        </div>
    </section>

    {{-- Guided onboarding G1: a business that starts further on is asked about what it must have from the levels before, all at once. --}}
    @if ($earlier->isNotEmpty())
        <section class="ix-vgap" aria-labelledby="jset-early-h" data-journey-earlier>
            <h2 class="ix-procsec" id="jset-early-h">Check these first</h2>
            <p class="ix-hint">You start at level {{ $current }}. {{ $earlier->count() === 1 ? 'This one is' : 'These '.$earlier->count().' are' }} from earlier levels, and a business like yours needs {{ $earlier->count() === 1 ? 'it' : 'them' }}. Tick what is already in place. The rest stays on this list until it is.</p>
            <form method="POST" action="{{ route('business.journey.setup.earlier', $team) }}">
                @csrf
                <ul class="ix-jset">
                    @foreach ($earlier as $item)
                        <li class="ix-jearly">
                            @if ($canAnswer)<input type="checkbox" id="early-{{ $item['template']->id }}" name="in_place[]" value="{{ $item['template']->id }}"><input type="hidden" name="listed[]" value="{{ $item['template']->id }}">@endif
                            <div class="ix-jset__what">
                                <label class="ix-jset__name" for="early-{{ $item['template']->id }}">{{ $item['template']->title }}</label>
                                <x-journey.why :fit="$item" :template="$item['template']" />
                            </div>
                            <a class="ix-hint" href="{{ route('business.processes.template', [$team, $item['template']]) }}">Open<span class="ix-sr"> {{ $item['template']->title }}</span></a>
                        </li>
                    @endforeach
                </ul>
                @error('in_place')<p class="ix-error">{{ $message }}</p>@enderror
                @if ($canAnswer)<div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">check</span>Save the ticked ones</button>@if ($earlier->count() > 1)<button type="submit" name="all" value="1" class="ix-btn ix-btn--ghost">All {{ $earlier->count() }} are in place</button>@endif</div>@endif
            </form>
        </section>
    @endif

    <nav class="ix-filters ix-vgap" aria-label="Journey levels">
        @foreach ($levels as $n => $lv)
            <a class="ix-pill" href="{{ route('business.journey.setup', [$team, 'level' => $n]) }}" @if ($n === $level) aria-current="page" @endif>
                {{ $n }}. {{ $lv['name'] }}
                <span class="ix-pill__n" aria-label="{{ $counts[$n]['answered'] }} of {{ $counts[$n]['total'] }} answered">{{ $counts[$n]['answered'] }}/{{ $counts[$n]['total'] }}</span>
            </a>
        @endforeach
    </nav>

    <section class="ix-vgap" aria-labelledby="jset-list-h">
        <h2 class="ix-procsec" id="jset-list-h">{{ $level }}. {{ $levelInfo['name'] }}</h2>
        <p class="ix-hint">{{ $levelInfo['about'] }}</p>

        @if ($groups->isEmpty())
            <div class="ix-empty ix-vgap">
                <h3>Nothing to answer here yet</h3>
                <p>The processes for this level are still being reviewed. They appear here once a moderator publishes them.</p>
            </div>
        @elseif ($canAnswer)
            <form method="POST" action="{{ route('business.journey.setup.answer', [$team, $level]) }}">
                @csrf
                @foreach ($groups as $label => $group)
                @if ($label !== '')<x-journey.group :$label :count="$group->count()" />@endif
                <ol class="ix-jset" @if ($label !== '') data-fit="{{ $label }}" @endif>
                    @foreach ($group as $t)
                        @php $mine = $answers->get($t->id); $picked = old("answers.$t->id", $mine?->answer); @endphp
                        <li class="ix-jset__row">
                            <div class="ix-jset__what">
                                <a class="ix-jset__name" href="{{ route('business.processes.template', [$team, $t]) }}">{{ $t->title }}</a>
                                @if ($fit = $fits[$t->id] ?? null)
                                    <x-journey.why :fit="$fit" :template="$t" />
                                @else
                                    <span class="ix-jset__area">{{ $t->functionName() }}</span>
                                @endif
                            </div>
                            <fieldset class="ix-jset__answers">
                                <legend class="ix-sr">{{ $t->title }}</legend>
                                @foreach (JourneyAnswer::ANSWERS as $key => $says)
                                    <label class="ix-jset__opt"><input type="radio" name="answers[{{ $t->id }}]" value="{{ $key }}" @checked($picked === $key)><span>{{ $says }}</span></label>
                                @endforeach
                            </fieldset>
                            <div class="ix-jset__why">
                                <label class="ix-label" for="why-{{ $t->id }}">Why it is not for you</label>
                                <input class="ix-input" id="why-{{ $t->id }}" name="reasons[{{ $t->id }}]" type="text" maxlength="300" value="{{ old("reasons.$t->id", $mine?->reason) }}">
                                @error("reasons.$t->id")<p class="ix-error">{{ $message }}</p>@enderror
                            </div>
                        </li>
                    @endforeach
                </ol>
                @endforeach
                <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">check</span>Save the answers for level {{ $level }}</button></div>
            </form>
        @else
            @foreach ($groups as $label => $group)
            @if ($label !== '')<x-journey.group :$label :count="$group->count()" />@endif
            <ol class="ix-jset" @if ($label !== '') data-fit="{{ $label }}" @endif>
                @foreach ($group as $t)
                    @php $mine = $answers->get($t->id); @endphp
                    <li class="ix-jset__row">
                        <div class="ix-jset__what">
                            <a class="ix-jset__name" href="{{ route('business.processes.template', [$team, $t]) }}">{{ $t->title }}</a>
                            @if ($fit = $fits[$t->id] ?? null)
                                <x-journey.why :fit="$fit" :template="$t" />
                            @else
                                <span class="ix-jset__area">{{ $t->functionName() }}</span>
                            @endif
                        </div>
                        <p class="ix-jset__said">{{ $mine ? JourneyAnswer::ANSWERS[$mine->answer] : 'Not answered yet' }}@if ($mine?->reason): {{ $mine->reason }}@endif</p>
                    </li>
                @endforeach
            </ol>
            @endforeach
            <p class="ix-hint">The owner and administrators give these answers.</p>
        @endif

        @if ($leftOut->isNotEmpty())
            <details class="ix-jdesk__aside ix-vgap" data-journey-left-out>
                <summary>Left out for this business ({{ $leftOut->count() }})</summary>
                <ul class="ix-kinds">
                    @foreach ($leftOut as $t)
                        <li>
                            <span class="ix-jset__what"><a class="ix-jset__name" href="{{ route('business.processes.template', [$team, $t]) }}">{{ $t->title }}</a><x-journey.why :fit="$fits[$t->id]" :template="$t" /></span>
                            @if ($canAnswer)
                                <form method="POST" action="{{ route('business.journey.setup.answer', [$team, $level]) }}">
                                    @csrf
                                    <input type="hidden" name="answers[{{ $t->id }}]" value="{{ JourneyAnswer::NOT_YET }}">
                                    <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Bring back<span class="ix-sr"> {{ $t->title }}</span></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </section>

    @if ($kinds !== null)<x-guidance.note class="ix-vgap" />@endif
</x-app-layout>
