@php
    $editing = $draft !== null;
    $canEdit = $canEdit ?? true;
    $source = $draft ?? null;
    $steps = old('steps', $source?->steps ?? [['title' => '', 'instructions' => '', 'needs' => '', 'role' => '', 'due_days' => '', 'approval' => false]]);
    $steps = array_values(array_filter($steps, fn ($s) => is_array($s)));
    $action = $editing ? route('business.processes.draft.save', [$team, $process]) : route('business.processes.store', $team);
    $title = $editing ? ($process->current_version_id ? 'New version of '.$process->name : $process->name) : 'New process';
    $shape = \App\Support\Processes\ProcessShape::class;
    $level = old('level', $source?->level ?? $shape::ESSENTIAL);
    $chosenPlatforms = (array) old('platforms', $source?->platforms ?? []);
    $indicators = (array) old('indicators', $source?->indicators ?? []);
@endphp
<x-app-layout :title="$title">
    @if ($editing && $process->current_version_id)
        <a class="ix-back" href="{{ route('business.processes.show', [$team, $process]) }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>{{ $process->name }}</a>
    @endif
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $title }}</h1>
            <p class="ix-lede">
                @if (! $editing)
                    Write the steps the way the work is really done. It stays a draft until the owner or an administrator approves it.
                @elseif ($draft->submitted_at)
                    Version {{ $draft->number }}, sent for approval {{ $draft->submitted_at->diffForHumans() }}. Saving a change takes it back until it is sent again.
                @else
                    Version {{ $draft->number }}, a draft. @if ($process->current_version_id) Version {{ $current?->number }} stays in use until this one is approved. @endif
                @endif
            </p>
        </div>
        @if ($editing && ($approves ?? false))
            <form method="POST" action="{{ route('business.processes.draft.approve', [$team, $process]) }}" class="ix-actions">
                @csrf
                <button type="submit" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">check</span>Approve version {{ $draft->number }}</button>
            </form>
        @endif
    </div>

    @include('business.processes._flash')

    @if ($editing && ! $canEdit)
        <p class="ix-hint">You can read this draft. Only the person who wrote it and the people who approve can change it.</p>
    @endif

    @if ($editing && $process->sourceSolution)
        <p class="ix-hint">Made from the solution <a href="{{ route('solutions.view', ['id' => $process->source_solution_id]) }}">{{ $process->sourceSolution->solution_title }}</a>. Changing this process never changes the solution.</p>
    @endif

    @if ($editing && $process->sourceTemplate)
        <p class="ix-hint">Copied from the template @if ($process->sourceTemplate->isPublished())<a href="{{ route('business.processes.template', [$team, $process->sourceTemplate]) }}">{{ $process->sourceTemplate->title }}</a>@else{{ $process->sourceTemplate->title }}@endif, version {{ $process->source_template_version }}. This copy belongs to {{ $team->name }}: changing it never changes the template.</p>
    @endif

    <form method="POST" action="{{ $action }}" class="ix-form ix-procform" id="process-form"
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
        <fieldset class="ix-procform__about" @disabled(! $canEdit)>
            <legend class="ix-procsec">About the process</legend>
            <div class="ix-field">
                <label class="ix-label" for="p-name">Name</label>
                <input class="ix-input" id="p-name" name="name" type="text" maxlength="120" required value="{{ old('name', $source?->name) }}" placeholder="Taking on a new client">
                @error('name')<p class="ix-error">{{ $message }}</p>@enderror
            </div>
            <div class="ix-field">
                <label class="ix-label" for="p-purpose">What it is for</label>
                <textarea class="ix-textarea ix-textarea--short" id="p-purpose" name="purpose" maxlength="1000">{{ old('purpose', $source?->purpose) }}</textarea>
            </div>
            <div class="ix-procform__pair">
                <div class="ix-field">
                    <label class="ix-label" for="p-trigger">When it starts</label>
                    <input class="ix-input" id="p-trigger" name="trigger" type="text" maxlength="255" value="{{ old('trigger', $source?->trigger) }}" placeholder="A client signs the quote">
                </div>
                @unless ($editing && $process->current_version_id)
                    <div class="ix-field">
                        <label class="ix-label" for="p-category">Area of the business <span class="ix-hint">(optional)</span></label>
                        <input class="ix-input" id="p-category" name="category" type="text" maxlength="60" value="{{ old('category', $process?->category) }}" placeholder="Sales">
                    </div>
                @endunless
            </div>
            <div class="ix-field">
                <label class="ix-label" for="p-level">Level</label>
                <select class="ix-select" id="p-level" name="level" aria-describedby="p-level-hint">
                    @foreach ($shape::LEVELS as $key => $l)
                        <option value="{{ $key }}" @selected($level === $key)>{{ $l['name'] }}</option>
                    @endforeach
                </select>
                <p class="ix-hint" id="p-level-hint">Runs the steps up to this level. @foreach ($shape::LEVELS as $l){{ $l['name'] }}: {{ mb_strtolower(mb_substr($l['about'], 0, 1)).mb_substr($l['about'], 1) }} @endforeach</p>
                @error('level')<p class="ix-error">{{ $message }}</p>@enderror
            </div>
        </fieldset>

        <fieldset class="ix-procform__about" @disabled(! $canEdit)>
            <legend class="ix-procsec">Before it starts</legend>
            @foreach ([['prerequisites', 'required_information'], ['resources', 'involved'], ['approvers', 'duration'], ['documents']] as $pair)
                <div class="ix-procform__pair">
                    @foreach ($pair as $field)
                        @include('business.processes._section-field', ['field' => $field, 'value' => old($field, $source?->getAttribute($field))])
                    @endforeach
                </div>
            @endforeach
        </fieldset>

        <fieldset class="ix-procform__steps" @disabled(! $canEdit)>
            <legend class="ix-procsec">Steps</legend>
            <p class="ix-hint">In the order they are done. Say who does each one and, if it has a deadline, how many days after the start it is due.</p>
            @error('steps')<p class="ix-error">{{ $message }}</p>@enderror
            <ol class="ix-psteps" x-ref="list">
                @foreach ($steps as $i => $s)
                    @include('business.processes._step-row', ['i' => $i, 's' => $s])
                @endforeach
            </ol>
            <template x-ref="blank">@include('business.processes._step-row', ['i' => 999, 's' => []])</template>
            @if ($canEdit)
                <p><button type="button" class="ix-btn ix-btn--ghost" x-cloak x-show="true" @click="add()"><span class="material-symbols-rounded" aria-hidden="true">add</span>Add a step</button></p>
            @endif
        </fieldset>

        <fieldset class="ix-procform__about" @disabled(! $canEdit)>
            <legend class="ix-procsec">When it is done</legend>
            @foreach ([['expected_outcome', 'completion_criteria'], ['measures', 'common_mistakes']] as $pair)
                <div class="ix-procform__pair">
                    @foreach ($pair as $field)
                        @include('business.processes._section-field', ['field' => $field, 'value' => old($field, $source?->getAttribute($field))])
                    @endforeach
                </div>
            @endforeach

            @include('business.processes._measures-platforms', ['indicators' => $indicators, 'chosenPlatforms' => $chosenPlatforms])
        </fieldset>

        @if ($editing && $process->current_version_id)
            <div class="ix-field">
                <label class="ix-label" for="p-change">What changed from version {{ $current?->number }}</label>
                <input class="ix-input" id="p-change" name="change_summary" type="text" maxlength="500" value="{{ old('change_summary', $draft->change_summary) }}" @disabled(! $canEdit)>
            </div>
        @endif

        @if ($canEdit)
            <div class="ix-actions ix-procform__acts">
                <button type="submit" class="ix-btn ix-btn--primary">Save draft</button>
                @if (! ($approves ?? false) && ! ($draft?->submitted_at))
                    <button type="submit" class="ix-btn" name="then" value="submit">Save and send for approval</button>
                @endif
                @if (! $editing)
                    <a class="ix-btn ix-btn--ghost" href="{{ route('business.processes', $team) }}">Cancel</a>
                @endif
            </div>
        @endif
    </form>

    @if ($editing && $canEdit)
        <form method="POST" action="{{ route('business.processes.draft.discard', [$team, $process]) }}" class="ix-procdanger"
              data-confirm="{{ $process->current_version_id ? 'Discard this draft? The version in use stays as it is.' : 'Delete this draft process? This cannot be undone.' }}" data-confirm-label="{{ $process->current_version_id ? 'Discard it' : 'Delete it' }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="ix-btn ix-btn--ghost ix-btn--danger ix-btn--sm"><span class="material-symbols-rounded" aria-hidden="true">delete</span>{{ $process->current_version_id ? 'Discard this draft' : 'Delete this draft' }}</button>
        </form>
    @endif
</x-app-layout>
