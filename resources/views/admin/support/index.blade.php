<x-app-layout title="Support desk">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Support desk</h1>
            <p class="ix-lede">Enquiries from the contact page. Everything you do here is recorded on the enquiry.</p>
        </div>
    </div>
    @include('admin.platforms._tabs', ['current' => 'support'])

    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($notSent > 0)<p class="ix-alert" role="note">{{ $notSent }} {{ $notSent === 1 ? 'enquiry has' : 'enquiries have' }} not been emailed to a department (the mail failed, or no mailbox is set for that team). {{ $notSent === 1 ? 'It is' : 'They are' }} safe here. Open {{ $notSent === 1 ? 'it' : 'them' }} and press Send again once the mail settings are fixed.</p>@endif

    <ul class="ix-chips" aria-label="Status counts">
        @foreach ($statuses as $key => $label)
            <li><a href="{{ route('admin.support', ['status' => $key]) }}" @if (($f['status'] ?? null) === $key) aria-current="true" @endif>{{ $label }} ({{ $counts[$key] ?? 0 }})</a></li>
        @endforeach
    </ul>

    <form class="ix-gigs__filter" method="get" action="{{ route('admin.support') }}" role="search">
        <div><label class="ix-label" for="s-q">Reference, name, email or subject</label><input class="dsr-filter" id="s-q" name="q" type="search" value="{{ $f['q'] ?? '' }}" maxlength="80"></div>
        <div><label class="ix-label" for="s-d">Department</label>
            <select class="ix-select" id="s-d" name="department"><option value="">All</option>@foreach ($departments as $k => $d)<option value="{{ $k }}" @selected(($f['department'] ?? '') === $k)>{{ $d['label'] }}</option>@endforeach</select></div>
        <div><label class="ix-label" for="s-p">Platform</label>
            <select class="ix-select" id="s-p" name="platform"><option value="">All</option>@foreach ($platforms as $k => $n)<option value="{{ $k }}" @selected(($f['platform'] ?? '') === $k)>{{ $n }}</option>@endforeach</select></div>
        <div><label class="ix-label" for="s-s">Status</label>
            <select class="ix-select" id="s-s" name="status"><option value="">All</option>@foreach ($statuses as $k => $n)<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $n }}</option>@endforeach</select></div>
        <div><label class="ix-label" for="s-a">Assigned</label>
            <select class="ix-select" id="s-a" name="assigned"><option value="">Anyone</option><option value="me" @selected(($f['assigned'] ?? '') === 'me')>To me</option><option value="none" @selected(($f['assigned'] ?? '') === 'none')>Unassigned</option></select></div>
        <button class="ix-btn ix-btn--sm" type="submit">Filter</button>
    </form>

    @if ($enquiries->isEmpty())
        <div class="ix-empty"><h2 class="ix-h2">No enquiries match.</h2><p>Change the filters, or clear them to see everything.</p></div>
    @else
        <table class="ix-table">
            <caption class="ix-sr">Enquiries</caption>
            <thead><tr><th scope="col">Reference</th><th scope="col">From</th><th scope="col">Department</th><th scope="col">Platform</th><th scope="col">Status</th><th scope="col">Assigned</th><th scope="col">Last activity</th></tr></thead>
            <tbody>
                @foreach ($enquiries as $e)
                    <tr>
                        <td><a href="{{ route('admin.support.show', $e) }}">{{ $e->reference }}</a><br><span class="ix-hint">{{ \Illuminate\Support\Str::limit($e->title(), 50) }}</span></td>
                        <td>{{ $e->name }}<br><span class="ix-hint">{{ $e->email }}</span></td>
                        <td>{{ $e->departmentLabel() }}</td>
                        <td>{{ $e->platformLabel() ?? 'None' }}</td>
                        <td>{{ $e->statusLabel() }}@if (in_array($e->department_mail, ['failed', 'unrouted'], true))<br><span class="ix-hint">not emailed to a department</span>@endif</td>
                        <td>{{ $e->assignee?->name ?? 'Unassigned' }}</td>
                        <td>{{ $e->last_activity_at?->diffForHumans() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $enquiries->links() }}
    @endif
</x-app-layout>
