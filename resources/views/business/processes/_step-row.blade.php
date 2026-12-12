{{-- One step in the draft editor. Works without the script: an empty row at the end is ignored on save, and "Remove" drops a step. --}}
@php
    $n = $i === 999 ? 1 : $i + 1;
    $roleNames = \App\Http\Controllers\BusinessProcessController::roles();
    // Where a step can be done: InfoDot, or a Dot platform that takes process steps. A choice the step already makes stays listed.
    $work = app(\App\Services\Processes\StepWork::class);
    $chosen = \App\Services\Processes\StepWork::choiceOf($s);
    $tools = \App\Services\Processes\StepWork::choices($work->choosable());
    if ($chosen !== '' && ! isset($tools[$chosen])) {
        [$offPlatform, $offKind] = \App\Services\Processes\StepWork::parseChoice($chosen) ?? [$chosen, null];
        $tools[$chosen] = 'As '.\App\Services\Processes\StepWork::record($offKind).' in '.$work->label($offPlatform).' (switched off)';
    }
    $hasKinds = collect(array_keys($tools))->contains(fn ($key) => str_contains($key, ':'));
@endphp
<li class="ix-pstepedit">
    <span class="ix-pstepedit__n" aria-hidden="true" data-n>{{ str_pad((string) $n, 2, '0', STR_PAD_LEFT) }}</span>
    <div class="ix-pstepedit__body">
        <div class="ix-field">
            <label class="ix-label" for="step-{{ $i }}-title">Step</label>
            <input class="ix-input" id="step-{{ $i }}-title" name="steps[{{ $i }}][title]" type="text" maxlength="160" value="{{ $s['title'] ?? '' }}" placeholder="Send the welcome letter">
            @error("steps.$i.title")<p class="ix-error">{{ $message }}</p>@enderror
        </div>
        <div class="ix-field">
            <label class="ix-label" for="step-{{ $i }}-instructions">How to do it</label>
            <textarea class="ix-textarea ix-textarea--short" id="step-{{ $i }}-instructions" name="steps[{{ $i }}][instructions]" maxlength="2000">{{ $s['instructions'] ?? '' }}</textarea>
        </div>
        <div class="ix-pstepedit__facts">
            <div class="ix-field">
                <label class="ix-label" for="step-{{ $i }}-role">Who does it</label>
                <select class="ix-select" id="step-{{ $i }}-role" name="steps[{{ $i }}][role]">
                    <option value="">Anyone in the business</option>
                    @foreach ($roleNames as $key => $label)
                        <option value="{{ $key }}" @selected(($s['role'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ix-field">
                <label class="ix-label" for="step-{{ $i }}-due">Due, days after the start</label>
                <input class="ix-input ix-input--narrow" id="step-{{ $i }}-due" name="steps[{{ $i }}][due_days]" type="number" min="0" max="365" inputmode="numeric" value="{{ $s['due_days'] ?? '' }}">
                @error("steps.$i.due_days")<p class="ix-error">{{ $message }}</p>@enderror
            </div>
            <div class="ix-field">
                <label class="ix-label" for="step-{{ $i }}-level">Level</label>
                <select class="ix-select" id="step-{{ $i }}-level" name="steps[{{ $i }}][level]">
                    @foreach (\App\Support\Processes\ProcessShape::LEVELS as $key => $l)
                        <option value="{{ $key }}" @selected(\App\Support\Processes\ProcessShape::level($s['level'] ?? null) === $key)>{{ $key === 'essential' ? 'Essential, always done' : $l['name'].' and above' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ix-field">
                <label class="ix-label" for="step-{{ $i }}-needs">What to have ready</label>
                <input class="ix-input" id="step-{{ $i }}-needs" name="steps[{{ $i }}][needs]" type="text" maxlength="500" value="{{ $s['needs'] ?? '' }}" placeholder="The signed quote">
            </div>
            @if (($actions = \App\Support\Processes\PlatformActions::choices()) !== [])
                <div class="ix-field">
                    <label class="ix-label" for="step-{{ $i }}-action">Opens on a Dot platform</label>
                    <select class="ix-select" id="step-{{ $i }}-action" name="steps[{{ $i }}][action]" aria-describedby="step-{{ $i }}-action-hint">
                        <option value="">Nothing to open</option>
                        @foreach ($actions as $key => $label)
                            <option value="{{ $key }}" @selected(($s['action'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="ix-hint" id="step-{{ $i }}-action-hint">The step shows a link to this page. Opening it does not tick the step.</p>
                </div>
            @endif
            @if ($tools !== [])
                <div class="ix-field">
                    <label class="ix-label" for="step-{{ $i }}-tool">Where it is done</label>
                    <select class="ix-select" id="step-{{ $i }}-tool" name="steps[{{ $i }}][tool]" aria-describedby="step-{{ $i }}-tool-hint">
                        <option value="">Ticked here in InfoDot</option>
                        @foreach ($tools as $key => $label)
                            <option value="{{ $key }}" @selected($chosen === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="ix-hint" id="step-{{ $i }}-tool-hint">Finishing it there ticks the step here. An approval always stays in InfoDot.@if ($hasKinds) {{ 'For onboarding or offboarding, give the step to the person joining or leaving when the run starts.' }}@endif</p>
                </div>
            @endif
        </div>
        <div class="ix-pstepedit__foot">
            <label class="ix-check">
                <input type="hidden" name="steps[{{ $i }}][approval]" value="0">
                <input type="checkbox" id="step-{{ $i }}-approval" name="steps[{{ $i }}][approval]" value="1" @checked(filter_var($s['approval'] ?? false, FILTER_VALIDATE_BOOLEAN))>
                <span class="ix-check__text">An approval: only the owner or an administrator can mark it done</span>
            </label>
            <span class="ix-pstepedit__tools">
                <button type="button" class="ix-btn ix-btn--ghost ix-btn--icon ix-btn--sm" data-move="up" x-cloak x-show="true" @click="move($el.closest('li'), -1)" aria-label="Move this step up"><span class="material-symbols-rounded" aria-hidden="true">arrow_upward</span></button>
                <button type="button" class="ix-btn ix-btn--ghost ix-btn--icon ix-btn--sm" data-move="down" x-cloak x-show="true" @click="move($el.closest('li'), 1)" aria-label="Move this step down"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span></button>
                <button type="button" class="ix-btn ix-btn--ghost ix-btn--icon ix-btn--sm" x-cloak x-show="true" @click="drop($el.closest('li'))" aria-label="Remove this step"><span class="material-symbols-rounded" aria-hidden="true">close</span></button>
                <noscript><label class="ix-check"><input type="checkbox" name="steps[{{ $i }}][remove]" value="1"><span class="ix-check__text">Remove</span></label></noscript>
            </span>
        </div>
    </div>
</li>
