@php
    $steps = array_values(array_filter(old('steps', $template->steps), fn ($s) => is_array($s)));
    $statusNames = ['in_review' => 'Waiting for review', 'published' => 'Published', 'withdrawn' => 'Withdrawn'];
    $wide = ['purpose', 'prerequisites', 'required_information', 'involved', 'resources', 'documents', 'expected_outcome', 'completion_criteria', 'measures', 'common_mistakes', 'sources'];
@endphp
<x-app-layout :title="'Review: '.$template->title">
    <a class="ix-back" href="{{ route('process-templates.review') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>Process templates</a>
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $template->title }}</h1>
            <p class="ix-procstate">
                <span class="ix-chip @if ($template->status === 'published') ix-chip--done @endif">{{ $statusNames[$template->status] ?? $template->status }}</span>
                <span>Version {{ $template->version }}</span>
                @if ($template->based_on)<span>Drafted from {{ $template->based_on }}</span>@endif
            </p>
            @if ($template->review_note)<p class="ix-hint">Last review note: {{ $template->review_note }}</p>@endif
        </div>
    </div>

    @include('business.processes._flash')

    <form method="POST" action="{{ route('process-templates.review.update', $template) }}" class="ix-form ix-procform"
          x-data="{
              add() {
                  const tpl = this.$refs.blank.content.firstElementChild.cloneNode(true);
                  this.$refs.list.appendChild(tpl);
                  this.renumber();
                  tpl.querySelector('input[type=text]').focus();
              },
              move(row, by) {
                  const sib = by < 0 ? row.previousElementSibling : row.nextElementSibling;
                  if (! sib) return;
                  by < 0 ? row.parentNode.insertBefore(row, sib) : row.parentNode.insertBefore(sib, row);
                  this.renumber();
                  row.querySelector('[data-move=' + (by < 0 ? 'up' : 'down') + ']')?.focus();
              },
              drop(row) {
                  if (this.$refs.list.children.length < 2) return;
                  row.remove();
                  this.renumber();
              },
              renumber() {
                  [...this.$refs.list.children].forEach((row, i) => {
                      row.querySelector('[data-n]').textContent = String(i + 1).padStart(2, '0');
                      row.querySelectorAll('[name^=steps]').forEach(el => el.name = el.name.replace(/^steps\[\d+\]/, 'steps[' + i + ']'));
                      row.querySelectorAll('[id^=step-]').forEach(el => el.id = el.id.replace(/^step-\d+/, 'step-' + i));
                      row.querySelectorAll('[for^=step-]').forEach(el => el.htmlFor = el.htmlFor.replace(/^step-\d+/, 'step-' + i));
                  });
              },
          }">
        @csrf
        <fieldset class="ix-procform__about">
            <legend class="ix-procsec">About the template</legend>
            <div class="ix-field">
                <label class="ix-label" for="t-title">Title</label>
                <input class="ix-input" id="t-title" name="title" type="text" maxlength="120" required value="{{ old('title', $template->title) }}">
                @error('title')<p class="ix-error">{{ $message }}</p>@enderror
            </div>
            <div class="ix-procform__pair">
                <div class="ix-field">
                    <label class="ix-label" for="t-function">Area of the business</label>
                    <select class="ix-select" id="t-function" name="function">
                        @foreach (\App\Models\ProcessTemplate::FUNCTIONS as $key => $label)
                            <option value="{{ $key }}" @selected(old('function', $template->function) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ix-field">
                    <label class="ix-label" for="t-stage">Stage</label>
                    <select class="ix-select" id="t-stage" name="stage">
                        @foreach (\App\Support\Processes\ProcessShape::STAGES as $key => $st)
                            <option value="{{ $key }}" @selected(old('stage', $template->stage ?? (\App\Support\Processes\ProcessShape::STAGE_OF_MATURITY[$template->maturity] ?? 'manage')) === $key)>{{ $st['name'] }}: {{ $st['about'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ix-field">
                    <label class="ix-label" for="t-journey-level">Journey level</label>
                    <select class="ix-select" id="t-journey-level" name="journey_level" aria-describedby="t-journey-level-hint">
                        @if ($template->journey_level === null)<option value="">Not set</option>@endif
                        @foreach (\App\Support\Processes\ProcessShape::JOURNEY_LEVELS as $number => $lv)
                            <option value="{{ $number }}" @selected((int) old('journey_level', $template->journey_level) === $number)>{{ $number }}. {{ $lv['name'] }}</option>
                        @endforeach
                    </select>
                    <p class="ix-hint" id="t-journey-level-hint">Where it sits on a business's journey. Changing it does not take a published template back to review.</p>
                </div>
            </div>
            <div class="ix-field">
                <label class="ix-label" for="t-summary">What it is, in one or two sentences</label>
                <textarea class="ix-textarea ix-textarea--short" id="t-summary" name="summary" maxlength="400" required>{{ old('summary', $template->summary) }}</textarea>
                @error('summary')<p class="ix-error">{{ $message }}</p>@enderror
            </div>
            @foreach (\App\Models\ProcessTemplate::SECTIONS as $field => $label)
                <div class="ix-field">
                    <label class="ix-label" for="t-{{ $field }}">{{ $label }}</label>
                    @if (in_array($field, $wide, true))
                        <textarea class="ix-textarea" id="t-{{ $field }}" name="{{ $field }}" rows="4" maxlength="{{ $field === 'sources' ? 4000 : 1000 }}" @required($field === 'sources')>{{ old($field, $template->getAttribute($field)) }}</textarea>
                        @if ($field === 'sources')<p class="ix-hint">One source per line, written as the page's name, a colon, then its address.</p>@endif
                    @else
                        <input class="ix-input" id="t-{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ $field === 'dot_tools' ? 500 : (\App\Support\Processes\ProcessShape::SECTIONS[$field]['max'] ?? 255) }}" value="{{ old($field, $template->getAttribute($field)) }}">
                    @endif
                    @error($field)<p class="ix-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            @include('business.processes._measures-platforms', ['indicators' => (array) old('indicators', $template->indicators ?? []), 'chosenPlatforms' => (array) old('platforms', $template->platforms ?? [])])
            <div class="ix-field">
                <label class="ix-label" for="t-review">Suggest a review every</label>
                <select class="ix-select" id="t-review" name="review_months">
                    @foreach ([3, 6, 12, 24] as $months)
                        <option value="{{ $months }}" @selected((int) old('review_months', $template->review_months) === $months)>{{ $months }} months</option>
                    @endforeach
                </select>
            </div>
        </fieldset>

        <fieldset class="ix-procform__steps">
            <legend class="ix-procsec">Steps</legend>
            @error('steps')<p class="ix-error">{{ $message }}</p>@enderror
            <ol class="ix-psteps" x-ref="list">
                @foreach ($steps as $i => $s)
                    @include('business.processes._step-row', ['i' => $i, 's' => $s])
                @endforeach
            </ol>
            <template x-ref="blank">@include('business.processes._step-row', ['i' => 999, 's' => []])</template>
            <p><button type="button" class="ix-btn ix-btn--ghost" x-cloak x-show="true" @click="add()"><span class="material-symbols-rounded" aria-hidden="true">add</span>Add a step</button></p>
        </fieldset>

        <div class="ix-actions ix-procform__acts">
            <button type="submit" class="ix-btn">Save changes</button>
        </div>
        <p class="ix-hint">Saving a change makes the next version and puts it back in the queue. A published template stays hidden until it is published again.</p>
    </form>

    <section class="ix-procdecide ix-vgap" aria-labelledby="decide-h">
        <h2 class="ix-procsec" id="decide-h">Decide</h2>
        @if ($template->status !== 'published')
            <form class="ix-form" method="POST" action="{{ route('process-templates.review.publish', $template) }}">
                @csrf
                <div class="ix-field"><label class="ix-label" for="note">Review note <span class="ix-hint">(optional)</span></label><input class="ix-input" id="note" name="note" type="text" maxlength="1000"></div>
                <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit"><span class="material-symbols-rounded" aria-hidden="true">check</span>Publish version {{ $template->version }}</button></div>
            </form>
        @endif
        @if ($template->status !== 'withdrawn')
            <form class="ix-form" method="POST" action="{{ route('process-templates.review.withdraw', $template) }}">
                @csrf
                <div class="ix-field"><label class="ix-label" for="wnote">Why withdraw it</label><input class="ix-input" id="wnote" name="note" type="text" minlength="5" maxlength="1000" required></div>
                <div class="ix-actions"><button class="ix-btn ix-btn--ghost ix-btn--danger ix-btn--sm" type="submit">Withdraw</button></div>
            </form>
        @endif
    </section>
</x-app-layout>
