{{--
    Guided onboarding G5: did it work, and the help at once when it did not. $said is the answer so far or null, $action where the form goes,
    $public whether "it worked" is also shown to everyone, $steps the steps of a finished run to choose from (or none).
--}}
@php
    use App\Models\GuidanceResult;
    $steps ??= collect();
    $notYet = $steps->isNotEmpty() ? 'Too early to say' : GuidanceResult::RESULTS[GuidanceResult::NOT_YET];
    $chosen = old('result', $said?->result);
@endphp
<section class="ix-panel ix-worked" id="did-it-work" aria-labelledby="did-it-work-h" data-did-it-work>
    <div class="ix-panel__head"><h2 id="did-it-work-h">Did it work?</h2></div>
    <div class="ix-panel__body">
        @if (session('did-it-work'))<p role="status">{{ session('did-it-work') }}</p>@endif
        @if ($said)
            <p><strong>{{ $said->words() }}.</strong>@if ($said->problem) {{ $said->problem }}@endif</p>
            @if ($steps->isNotEmpty())<p class="ix-hint">{{ $said->step ? 'About the step “'.$said->step->title.'”. ' : '' }}Said{{ $said->sayer ? ' by '.$said->sayer->name : '' }} on {{ $said->updated_at->format('j F Y') }}.</p>@endif
            @if ($said->needsHelp() && $said->offered)
                <h3 class="ix-worked__h">What could help</h3>
                <ul class="ix-worked__help">
                    @foreach ($said->offered as $offer)
                        <li><span class="ix-hint">{{ \App\Services\Results\HelpNow::KINDS[$offer['kind']] ?? '' }}</span> <a href="{{ $offer['url'] }}">{{ $offer['title'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        @endif
        <details @if (! $said || $errors->hasAny(['result', 'problem', 'step'])) open @endif class="ix-worked__form">
            <summary @class(['ix-sr' => ! $said, 'ix-btn', 'ix-btn--ghost', 'ix-btn--sm'])>{{ $said ? 'Change the answer' : 'Answer' }}</summary>
            <form method="POST" action="{{ $action }}" x-data="{ result: @js($chosen) }">
                @csrf
                <fieldset>
                    <legend class="ix-sr">Did it work?</legend>
                    @foreach (GuidanceResult::RESULTS as $value => $words)
                        <label class="ix-worked__o"><input type="radio" name="result" value="{{ $value }}" required x-model="result" @checked($chosen === $value)>
                            <span>{{ $value === GuidanceResult::NOT_YET ? $notYet : $words }}@if ($value === GuidanceResult::WORKED && $public)<small>Your name is added under “Tried in practice” on this page, where everyone can see it.</small>@endif</span></label>
                    @endforeach
                </fieldset>
                @error('result')<p class="ix-error">{{ $message }}</p>@enderror
                <div x-show="result === 'partly' || result === 'failed'" class="ix-form">
                    @if ($steps->isNotEmpty())
                        <div class="ix-field">
                            <label class="ix-label" for="worked-step">Which step was the trouble? <span class="ix-hint">(optional)</span></label>
                            <select class="ix-select" id="worked-step" name="step">
                                <option value="">Not one step</option>
                                @foreach ($steps as $s)<option value="{{ $s->id }}" @selected((int) old('step', $said?->step_id) === (int) $s->id)>{{ $s->title }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    <div class="ix-field">
                        <label class="ix-label" for="worked-problem">What went wrong? <span class="ix-hint">(optional)</span></label>
                        <textarea class="ix-textarea" id="worked-problem" name="problem" rows="2" maxlength="500">{{ old('problem', $said?->problem) }}</textarea>
                        @error('problem')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="ix-actions">
                    <button type="submit" class="ix-btn ix-btn--primary ix-btn--sm">Save the answer</button>
                    <span class="ix-hint">{{ $public ? 'Any other answer is seen only by you.' : 'Seen only in your business.' }}</span>
                </div>
            </form>
        </details>
    </div>
</section>
