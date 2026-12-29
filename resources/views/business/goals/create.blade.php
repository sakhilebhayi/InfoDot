<x-app-layout :title="'New goal: '.$team->name">
    @php($chosen = $starter !== null ? $starters[$starter] : $measure)
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Set a goal</h1>
            <p class="ix-lede">Start from <a href="#starters-h">a common goal</a> or write your own. The starting figure and the target stay fixed once set, so every figure entered later is measured the same way.</p>
        </div>
        <div class="ix-actions"><a class="ix-btn" href="{{ route('business.goals', $team) }}">Back to goals</a></div>
    </div>

    @include('business.processes._flash')

    <div class="ix-procpage">
        <div class="ix-procpage__main">
            <form method="POST" action="{{ route('business.goals.store', $team) }}" class="ix-panel ix-form">
                <div class="ix-panel__body">
                    @csrf
                    <input type="hidden" name="starter" value="{{ $starter }}">
                    <div class="ix-field">
                        <label class="ix-label" for="g-title">The goal</label>
                        <input class="ix-input" id="g-title" name="title" type="text" required minlength="3" maxlength="160" value="{{ old('title', $chosen['title'] ?? '') }}" placeholder="Increase monthly sales">
                        @error('title')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="g-unit">Measured in</label>
                        <input class="ix-input" id="g-unit" name="unit" type="text" required maxlength="40" value="{{ old('unit', $chosen['unit'] ?? '') }}" placeholder="rand a month">
                        @error('unit')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="g-start">The figure today</label>
                        <input class="ix-input ix-input--narrow" id="g-start" name="start_value" type="number" step="0.01" required value="{{ old('start_value', $chosen['from'] ?? '') }}" inputmode="decimal">
                        <p class="ix-hint">{{ $measure !== null && $starter === null ? $measure['how'] : 'Where the business is now, from your own records.' }}</p>
                        @error('start_value')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="g-target">The target</label>
                        <input class="ix-input ix-input--narrow" id="g-target" name="target_value" type="number" step="0.01" required value="{{ old('target_value', $chosen['to'] ?? '') }}" inputmode="decimal">
                        @if ($chosen)<p class="ix-hint">{{ $chosen['direction'] === 'down' ? 'For this goal a lower figure is better.' : 'For this goal a higher figure is better.' }}</p>@endif
                        @error('target_value')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="g-due">By</label>
                        <input class="ix-input ix-input--narrow" id="g-due" name="due_on" type="date" required min="{{ \App\Support\Processes\Rhythm::today()->addDay()->toDateString() }}" value="{{ old('due_on') }}">
                        @error('due_on')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="g-owner">Owner</label>
                        <select class="ix-select" id="g-owner" name="owner_id">
                            <option value="">Nobody yet</option>
                            @foreach ($members as $m)
                                <option value="{{ $m->id }}" @selected((string) old('owner_id', $me->id) === (string) $m->id)>{{ $m->name }}</option>
                            @endforeach
                        </select>
                        @error('owner_id')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                    @if ($departments !== [])
                        <div class="ix-field">
                            <label class="ix-label" for="g-department">Department</label>
                            <select class="ix-select" id="g-department" name="department">
                                <option value="">The whole business</option>
                                @foreach ($departments as $key => $name)
                                    <option value="{{ $key }}" @selected((string) old('department', $department) === $key)>{{ $name }}</option>
                                @endforeach
                            </select>
                            <p class="ix-hint">Everyone who can open the department sees the goal.</p>
                            @error('department')<p class="ix-error">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    @if ($starter !== null && $chosen['templates']->isNotEmpty())
                        <fieldset class="ix-field">
                            <legend class="ix-label">Processes that support it</legend>
                            <p class="ix-hint">From the library. The ones you link move up your list, after anything the law requires. You can change them later.</p>
                            @foreach ($chosen['templates'] as $t)
                                <label class="ix-check">
                                    <input type="checkbox" name="templates[]" value="{{ $t->id }}" @checked(in_array((string) $t->id, (array) old('templates', old('_token') === null ? $chosen['templates']->pluck('id')->map(fn ($id) => (string) $id)->all() : []), true))>
                                    <span class="ix-check__text">{{ $t->title }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                    <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary">Set the goal</button></div>
                </div>
            </form>
        </div>
        <aside class="ix-procpage__side" aria-labelledby="starters-h">
            <h2 class="ix-procsec" id="starters-h">Common goals</h2>
            <ul class="ix-ws-list">
                @foreach ($starters as $key => $s)
                    <li>
                        <a class="ix-ws-list__name" href="{{ route('business.goals.create', [$team, 'starter' => $key, 'department' => $department]) }}" @if ($key === $starter) aria-current="true" @endif>{{ $s['title'] }}</a>
                        <span class="ix-ws-list__why">Measured in {{ $s['unit'] }}@if ($s['platforms'] !== []). Work done in {{ \Illuminate\Support\Arr::join($s['platforms'], ', ', ' and ') }}@endif.</span>
                    </li>
                @endforeach
            </ul>
            @if ($chosen !== null)<p class="ix-hint"><a href="{{ route('business.goals.create', [$team, 'department' => $department]) }}">Write your own instead</a></p>@endif
        </aside>
    </div>
</x-app-layout>
