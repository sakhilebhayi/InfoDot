<x-app-layout :title="$department->label().' settings: '.$team->name">
    @php($inside = $department->joined_to ? $on->get($department->joined_to) : null)
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $department->label() }} settings</h1>
            <p class="ix-procstate">
                {{ $listed['about'] }}
                @if ($department->private || $inside?->private)<span class="ix-chip ix-chip--info">Private</span>@else<span class="ix-chip">The whole business sees its work</span>@endif
            </p>
        </div>
        <div class="ix-actions"><a class="ix-btn" href="{{ route('business.departments', $team) }}">All departments</a><a class="ix-btn" href="{{ route('business.departments.show', [$team, $department->key]) }}">Open the department</a></div>
    </div>

    @include('business.processes._flash')

    <div class="ix-procpage">
        <div class="ix-procpage__main ix-depts">
            <section aria-labelledby="people-h">
                <h2 class="ix-procsec" id="people-h">People <span class="ix-count">{{ $people->count() }}</span></h2>
                @if ($people->isEmpty())
                    <p class="ix-hint">Nobody yet. Add the people who do this work; someone can be in more than one department.</p>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table" data-department-people>
                            <thead><tr><th scope="col">Person</th><th scope="col"><span class="sr-only">Changes</span></th></tr></thead>
                            <tbody>
                                @foreach ($people as $p)
                                    @php($name = $members->get($p->user_id)->name)
                                    <tr>
                                        <td><span class="title">{{ $name }}</span> @if ($p->is_head)<span class="ix-chip ix-chip--done">Head</span>@endif</td>
                                        <td class="ix-depts__do">
                                            <div class="ix-actions">
                                                <form method="POST" action="{{ route('business.departments.person', [$team, $department->key]) }}">
                                                    @csrf
                                                    <input type="hidden" name="user_id" value="{{ $p->user_id }}">
                                                    <input type="hidden" name="head" value="{{ $p->is_head ? 0 : 1 }}">
                                                    <button type="submit" class="ix-btn ix-btn--sm" aria-label="{{ $p->is_head ? $name.' is no longer the head' : 'Make '.$name.' the head' }}">{{ $p->is_head ? 'No longer head' : 'Make head' }}</button>
                                                </form>
                                                <form method="POST" action="{{ route('business.departments.person.remove', [$team, $department->key, $p->user_id]) }}" data-confirm="Take {{ $name }} out of {{ $department->label() }}? They stay in the business.@if ($department->private) They will no longer see this department's work.@endif" data-confirm-label="Take out">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ix-btn ix-btn--sm" aria-label="Take {{ $name }} out">Take out</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($others->isNotEmpty())
                    <form method="POST" action="{{ route('business.departments.person', [$team, $department->key]) }}" class="ix-form ix-vgap">
                        @csrf
                        <div class="ix-field">
                            <label class="ix-label" for="d-person">Add someone</label>
                            <select class="ix-select" id="d-person" name="user_id" required>
                                <option value="">Choose a person</option>
                                @foreach ($others as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach
                            </select>
                            @error('user_id')<p class="ix-error">{{ $message }}</p>@enderror
                        </div>
                        <label class="ix-check"><input type="checkbox" name="head" value="1"><span class="ix-check__text">They head the department</span></label>
                        <div class="ix-actions"><button type="submit" class="ix-btn">Add to the department</button></div>
                    </form>
                @else
                    <p class="ix-hint">Everyone in the business is here. <a href="{{ route('people') }}">Invite someone new</a>.</p>
                @endif
            </section>

            <section aria-labelledby="work-h">
                <h2 class="ix-procsec" id="work-h">Processes and goals <span class="ix-count">{{ $processes->count() + $goals->count() }}</span></h2>
                @if ($processes->isEmpty() && $goals->isEmpty())
                    <p class="ix-hint">Nothing here yet. Processes you copy from the <a href="{{ route('business.processes.templates', $team) }}">templates</a> are placed for you.</p>
                @else
                    @include('business.departments._place')
                @endif
            </section>
        </div>

        <aside class="ix-procpage__side" aria-labelledby="settings-h">
            <h2 class="ix-procsec" id="settings-h">Name and privacy</h2>
            <form method="POST" action="{{ route('business.departments.update', [$team, $department->key]) }}" class="ix-form ix-procside__form">
                @csrf
                <div class="ix-field">
                    <label class="ix-label" for="d-name">What you call it</label>
                    <input class="ix-input" id="d-name" name="name" type="text" maxlength="60" value="{{ old('name', $department->name ?? $listed['name']) }}"@if ($usual && $usual !== $department->name) aria-describedby="d-name-usual"@endif>
                    @if ($usual && $usual !== $department->name)<p class="ix-hint" id="d-name-usual">Businesses like yours often call it {{ $usual }}.</p>@endif
                    @error('name')<p class="ix-error">{{ $message }}</p>@enderror
                </div>
                @if ($holds->isEmpty())
                    <div class="ix-field">
                        <label class="ix-label" for="d-join">Run it inside</label>
                        <select class="ix-select" id="d-join" name="joined_to">
                            <option value="">Nothing, it stands on its own</option>
                            @foreach ($joinable as $key => $d)<option value="{{ $key }}" @selected(old('joined_to', $department->joined_to) === $key)>{{ $d->label() }}</option>@endforeach
                        </select>
                        @error('joined_to')<p class="ix-error">{{ $message }}</p>@enderror
                    </div>
                @else
                    <p class="ix-hint">{{ $holds->map->label()->join(', ', ' and ') }} {{ $holds->count() === 1 ? 'is' : 'are' }} run inside this one.</p>
                @endif
                <label class="ix-check">
                    <input type="checkbox" name="private" value="1" @checked(old('_token') !== null ? old('private') : $department->private) aria-describedby="d-private-help">
                    <span class="ix-check__text">Keep its work private<span class="ix-hint" id="d-private-help">Only its people, the owner and administrators see its processes and goals. Someone given a step sees that step's run while it is open. Work already sent to another Dot platform follows that platform's own access.</span></span>
                </label>
                @if (! $department->private && $inside?->private)
                    <p class="ix-hint">{{ $inside->label() }} is private, so this work is private too.</p>
                @endif
                <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary">Save settings</button></div>
            </form>

            @if ($holds->isEmpty())
                <form method="POST" action="{{ route('business.departments.disable', [$team, $department->key]) }}" class="ix-procside__form" data-confirm="Switch off {{ $department->label() }}? Its people, processes and goals are kept{{ $department->private ? ' and stay private' : '' }}. You can switch it on again." data-confirm-label="Switch off">
                    @csrf
                    <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--sm">Switch off this department</button></div>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
