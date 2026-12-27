{{-- Business Operating System R2: the departments, for people who do not set them up. A private one is named and says so, and nothing more. --}}
<x-app-layout :title="'Departments: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Departments in {{ $team->name }}</h1>
            <p class="ix-lede">Open one to see who works there, what is under way and what needs attention.</p>
        </div>
    </div>

    @include('business.processes._tabs', ['here' => 'departments'])

    @if ($on->isEmpty())
        <div class="ix-empty ix-vgap">
            <h2>No departments yet</h2>
            <p>The owner or an administrator switches them on. They will be listed here.</p>
        </div>
    @else
        <div class="ix-tablewrap ix-vgap ix-depts">
            <table class="ix-table" data-departments-list>
                <thead><tr><th scope="col">Department</th><th scope="col">Head</th></tr></thead>
                <tbody>
                    @foreach ($on as $key => $d)
                        @php($shut = in_array($key, $hidden, true))
                        @php($head = $shut ? null : $d->people->firstWhere('is_head', true))
                        @php($inside = $d->joined_to ? $on->get($d->joined_to) : null)
                        <tr>
                            <td>
                                @if ($shut)<span class="title">{{ $d->label() }}</span>@else<a class="title" href="{{ route('business.departments.show', [$team, $key]) }}">{{ $d->label() }}</a>@endif
                                @if ($d->hasPerson($me))<span class="ix-chip ix-chip--done">You work here</span>@endif
                                <p class="sub">{{ $inside ? 'Part of '.$inside->label().'.' : \App\Support\Departments::all()[$key]['about'] }}</p>
                            </td>
                            <td class="muted" data-label="{{ $shut ? 'Work' : 'Head' }}">@if ($shut)<span class="ix-chip ix-chip--info">Private</span>@else{{ $head ? $people->get($head->user_id)?->name ?? 'Nobody yet' : 'Nobody yet' }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
