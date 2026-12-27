<x-app-layout :title="'Departments: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Departments in {{ $team->name }}</h1>
            <p class="ix-lede">Switch on the departments the business has, even if one person runs several. Each keeps its own people, processes and goals together.</p>
        </div>
    </div>

    @include('business.processes._tabs', ['here' => 'departments'])
    @include('business.processes._flash')

    <div class="ix-depts ix-vgap">
    <section aria-labelledby="on-h">
        <h2 class="ix-procsec" id="on-h">In the business <span class="ix-count">{{ $on->count() }}</span></h2>
        @if ($on->isEmpty())
            @if ($has->isNotEmpty())
                <p class="ix-hint">None are switched on. Switch one on below.</p>
            @else
                <form method="GET" action="{{ route('business.departments', $team) }}" class="ix-form" data-departments-size>
                    <div class="ix-field">
                        <label class="ix-label" for="d-employees">How many people does the business employ?</label>
                        <input class="ix-input ix-input--narrow" id="d-employees" name="employees" type="number" inputmode="numeric" min="0" max="1000000" step="1" required value="{{ $employees }}" aria-describedby="d-employees-help">
                        <p class="ix-hint" id="d-employees-help">Leave yourself out. Enter 0 if you work alone.</p>
                    </div>
                    <div class="ix-actions"><button type="submit" class="ix-btn {{ $suggested === [] ? 'ix-btn--primary' : '' }}">{{ $suggested === [] ? 'Suggest departments' : 'Suggest again' }}</button></div>
                </form>
                @if ($suggested !== [])
                    @php($listed = \App\Support\Departments::all())
                    @php($called = fn (string $key) => $listed[$key][$suggested[$key]['plain'] ? 'plain_name' : 'name'])
                    <p class="ix-vgap">A starting point {{ $employees === 0 ? 'for someone working alone' : 'for a business that employs '.number_format($employees, 0, '.', ' ').' '.($employees === 1 ? 'person' : 'people') }}. You can rename, move or switch off any of them later.</p>
                    <div class="ix-tablewrap">
                        <table class="ix-table" data-departments-suggested>
                            <thead><tr><th scope="col">Department</th><th scope="col">Also looks after</th></tr></thead>
                            <tbody>
                                @foreach ($suggested as $key => $as)
                                    @continue($as['joined_to'] !== null)
                                    @php($inside = collect($suggested)->filter(fn ($o) => $o['joined_to'] === $key)->keys()->map(fn ($k) => $listed[$k]['name'])->join(', '))
                                    <tr>
                                        <td><span class="title">{{ $called($key) }}</span><p class="sub">{{ $listed[$key]['about'] }}</p></td>
                                        <td class="muted" @if ($inside !== '') data-label="Also looks after" @endif>{{ $inside }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <form method="POST" action="{{ route('business.departments.start', $team) }}" class="ix-vgap">
                        @csrf
                        <input type="hidden" name="employees" value="{{ $employees }}">
                        <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary">Switch these on</button></div>
                    </form>
                @endif
            @endif
        @else
            <div class="ix-tablewrap">
                <table class="ix-table" data-departments>
                    <thead><tr><th scope="col">Department</th><th scope="col">Head</th><th scope="col" class="num">People</th><th scope="col" class="num">Processes</th><th scope="col" class="num">Goals</th><th scope="col">Who sees its work</th><th scope="col"><span class="sr-only">Settings</span></th></tr></thead>
                    <tbody>
                        @foreach ($on as $key => $d)
                            @php($head = $d->people->firstWhere('is_head', true))
                            @php($inside = $d->joined_to ? $has->get($d->joined_to) : null)
                            <tr>
                                <td>
                                    <a class="title" href="{{ route('business.departments.show', [$team, $key]) }}">{{ $d->label() }}</a>
                                    <p class="sub">{{ $inside ? 'Run inside '.$inside->label().'.' : \App\Support\Departments::all()[$key]['about'] }}</p>
                                </td>
                                <td class="muted" data-label="Head">{{ $head ? $people->get($head->user_id)?->name ?? 'Nobody yet' : 'Nobody yet' }}</td>
                                <td class="num" data-label="People">{{ $d->people->whereIn('user_id', $people->keys())->count() }}</td>
                                <td class="num" data-label="Processes">{{ $processCounts[$key] ?? 0 }}</td>
                                <td class="num" data-label="Goals">{{ $goalCounts[$key] ?? 0 }}</td>
                                <td>@if ($d->private || $inside?->private)<span class="ix-chip ix-chip--info">Private</span>@else<span class="ix-chip">Whole business</span>@endif</td>
                                <td class="ix-depts__do"><a class="ix-btn ix-btn--sm" href="{{ route('business.departments.settings', [$team, $key]) }}" aria-label="Settings for {{ $d->label() }}">Settings</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($on->isNotEmpty() && ($processes->isNotEmpty() || $goals->isNotEmpty()))
        <section aria-labelledby="unplaced-h">
            <h2 class="ix-procsec" id="unplaced-h">Not placed yet <span class="ix-count">{{ $processes->count() + $goals->count() }}</span></h2>
            <p class="ix-hint">The whole business sees these until they are in a private department.</p>
            @include('business.departments._place')
        </section>
    @endif

    @if ($off->isNotEmpty())
        <section aria-labelledby="off-h">
            <h2 class="ix-procsec" id="off-h">{{ $on->isEmpty() ? 'Or choose them yourself' : 'Ready to switch on' }} <span class="ix-count">{{ $off->count() }}</span></h2>
            <div class="ix-tablewrap">
                <table class="ix-table" data-departments-off>
                    <thead><tr><th scope="col">Department</th><th scope="col"><span class="sr-only">Switch on</span></th></tr></thead>
                    <tbody>
                        @foreach ($off as $key => $listed)
                            @php($name = $has->get($key)?->label() ?? $listed['name'])
                            @php($kept = ($processCounts[$key] ?? 0) + ($goalCounts[$key] ?? 0))
                            <tr>
                                <td>
                                    <span class="title">{{ $name }}</span>
                                    <p class="sub">{{ $listed['about'] }}@if ($kept > 0) {{ $kept }} {{ $kept === 1 ? 'process or goal already belongs' : 'processes and goals already belong' }} here.@endif @if ($has->get($key)?->private) Its work is still private.@endif</p>
                                </td>
                                <td class="ix-depts__do">
                                    <form method="POST" action="{{ route('business.departments.enable', [$team, $key]) }}">
                                        @csrf
                                        <button type="submit" class="ix-btn ix-btn--sm" aria-label="Switch on {{ $name }}">Switch on</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
    </div>
</x-app-layout>
