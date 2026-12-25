{{-- Processes and goals with the department each belongs to, saved together. --}}
<form method="POST" action="{{ route('business.departments.place', $team) }}">
    @csrf
    <div class="ix-tablewrap">
        <table class="ix-table" data-department-place>
            <thead><tr><th scope="col">Work</th><th scope="col">Kind</th><th scope="col">Department</th></tr></thead>
            <tbody>
                @foreach (['process' => $processes, 'goal' => $goals] as $kind => $items)
                    @foreach ($items as $item)
                        @php($title = $kind === 'process' ? $item->name : $item->title)
                        <tr>
                            <td><a class="title" href="{{ route($kind === 'process' ? 'business.processes.show' : 'business.goals.show', [$team, $item]) }}">{{ $title }}</a></td>
                            <td class="muted">{{ $kind === 'process' ? 'Process' : 'Goal' }}</td>
                            <td>
                                <select class="ix-select" name="{{ $kind }}[{{ $item->id }}]" aria-label="Department for {{ $title }}">
                                    <option value="">Not placed</option>
                                    @foreach ($on as $key => $d)<option value="{{ $key }}" @selected($item->department === $key)>{{ $d->label() }}</option>@endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="ix-actions ix-vgap"><button type="submit" class="ix-btn">Save departments</button></div>
</form>
