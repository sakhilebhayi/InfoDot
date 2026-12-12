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

    <section class="ix-jset__top ix-vgap" aria-labelledby="jset-level-h">
        <div>
            <h2 class="ix-procsec" id="jset-level-h">Your level</h2>
            <p class="ix-hint">
                @if ($settings->chosen_level !== null && $settings->chosen_level === $current)
                    Chosen by the owner. Your answers point to level {{ $suggested }}, {{ $levels[$suggested]['name'] }}.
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

        @if ($templates->isEmpty())
            <div class="ix-empty ix-vgap">
                <h3>Nothing to answer here yet</h3>
                <p>The processes for this level are still being reviewed. They appear here once a moderator publishes them.</p>
            </div>
        @elseif ($canAnswer)
            <form method="POST" action="{{ route('business.journey.setup.answer', [$team, $level]) }}">
                @csrf
                <ol class="ix-jset">
                    @foreach ($templates as $t)
                        @php $mine = $answers->get($t->id); $picked = old("answers.$t->id", $mine?->answer); @endphp
                        <li class="ix-jset__row">
                            <div class="ix-jset__what">
                                <a class="ix-jset__name" href="{{ route('business.processes.template', [$team, $t]) }}">{{ $t->title }}</a>
                                <span class="ix-jset__area">{{ $t->functionName() }}</span>
                            </div>
                            <fieldset class="ix-jset__answers">
                                <legend class="ix-sr">{{ $t->title }}</legend>
                                @foreach (JourneyAnswer::ANSWERS as $key => $label)
                                    <label class="ix-jset__opt"><input type="radio" name="answers[{{ $t->id }}]" value="{{ $key }}" @checked($picked === $key)><span>{{ $label }}</span></label>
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
                <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">check</span>Save the answers for level {{ $level }}</button></div>
            </form>
        @else
            <ol class="ix-jset">
                @foreach ($templates as $t)
                    @php $mine = $answers->get($t->id); @endphp
                    <li class="ix-jset__row">
                        <div class="ix-jset__what">
                            <a class="ix-jset__name" href="{{ route('business.processes.template', [$team, $t]) }}">{{ $t->title }}</a>
                            <span class="ix-jset__area">{{ $t->functionName() }}</span>
                        </div>
                        <p class="ix-jset__said">{{ $mine ? JourneyAnswer::ANSWERS[$mine->answer] : 'Not answered yet' }}@if ($mine?->reason): {{ $mine->reason }}@endif</p>
                    </li>
                @endforeach
            </ol>
            <p class="ix-hint">The owner and administrators give these answers.</p>
        @endif
    </section>
</x-app-layout>
