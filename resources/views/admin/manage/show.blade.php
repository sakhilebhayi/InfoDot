@php
    use App\Models\MemberFollowUp;
    use App\Services\Manage\Members;
    use App\Services\Onboarding\Joining;
    $zone = (string) config('app.display_timezone', 'Africa/Johannesburg');
    $day = fn ($at) => $at->copy()->setTimezone($zone)->format($at->year === now()->year ? 'j M' : 'j M Y');
    $top = max(1, $today['members']);
@endphp
<x-app-layout title="Managing InfoDot">
    <nav class="ix-mod__tabs" aria-label="Managing InfoDot">
        <a href="{{ route('admin.manage') }}" aria-current="page">Today</a>
        <a href="{{ route('admin.growth') }}">Growth Centre</a>
        <a href="{{ route('admin.growth', ['tab' => 'emails']) }}">Emails</a>
        <a href="{{ route('admin.support') }}">Support desk</a>
        <a href="{{ route('dashboard', ['view' => 'business']) }}">Business desk</a>
    </nav>

    @if (session('status'))
        <p class="ix-alert" role="status">{{ session('status') }}</p>
    @endif

    <section class="ix-mg-sum" aria-label="Today">
        <div>
            <h1>{{ $today['headline'] }}</h1>
            <p>{{ implode(' ', $today['lines']) }}</p>
        </div>
        <dl class="ix-mg-nums">
            <div><dt>Members</dt><dd>{{ number_format($today['members']) }}</dd><dd class="ix-mg-sub">{{ number_format($today['joined']) }} new in 30 days, {{ number_format($today['joined_before']) }} before</dd></div>
            <div><dt>Came back</dt><dd>{{ number_format($today['back']) }}</dd><dd class="ix-mg-sub">of {{ number_format($today['known']) }} on record</dd></div>
            <div><dt>Seen this week</dt><dd>{{ number_format($today['week']) }}</dd><dd class="ix-mg-sub">{{ number_format($today['month']) }} in 30 days</dd></div>
            <div><dt>Closed accounts</dt><dd>{{ number_format($today['closed']) }}</dd><dd class="ix-mg-sub">counted from {{ $today['closed_since'] }}</dd></div>
        </dl>
    </section>

    <section class="ix-mg-sec" aria-labelledby="attention-h">
        <div class="ix-mg-head"><h2 id="attention-h">What needs your attention</h2><p>Most urgent first</p></div>
        @if ($advice === [])
            <div class="ix-mg-box ix-mg-none"><p>Nothing needs your attention today.</p></div>
        @else
            <ol class="ix-mg-box ix-mg-list">
                @foreach ($advice as $a)
                    <li class="ix-mg-att" data-advice="{{ $a['key'] }}">
                        <div>
                            <h3>{{ $a['title'] }}</h3>
                            <p>{{ $a['why'] }}</p>
                            <p class="ix-mg-do">{{ $a['do'] }}</p>
                            <a class="ix-btn {{ $loop->first ? 'ix-btn--primary' : '' }}" href="{{ $a['url'] }}">{{ $a['action'] }}</a>
                        </div>
                        <dl>
                            <div><dt>{{ $a['who_label'] }}</dt><dd>{{ $a['who'] }}</dd></div>
                            <div><dt>Possible cause, not confirmed</dt><dd>{{ $a['cause'] }}</dd></div>
                            <div><dt>How you will know it worked</dt><dd>{{ $a['measure'] }}</dd></div>
                        </dl>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    <section class="ix-mg-sec" id="people" aria-labelledby="people-h">
        <div class="ix-mg-head"><h2 id="people-h">People to follow up</h2><p>This list and the automatic emails follow the same rules</p></div>
        <nav class="ix-mg-pills" aria-label="Which people">
            @foreach ($filters as $key => $f)
                <a href="{{ route('admin.manage', $key === 'everyone' ? [] : ['show' => $key]) }}#people" @if ($show === $key) aria-current="true" @endif>{{ $f['label'] }} <span>{{ $f['n'] }}</span></a>
            @endforeach
        </nav>
        <div class="ix-mg-box ix-mg-box--people">
            @if ($people->isEmpty())
                <div class="ix-mg-none"><p>Nobody is on this list.</p></div>
            @else
                <table class="ix-table ix-mg-table">
                    <thead><tr><th scope="col">Person</th><th scope="col">Joined</th><th scope="col">Last seen</th><th scope="col">Where they stopped</th><th scope="col">What to do next</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($people as $m)
                            <tr>
                                <td><span class="title">{{ $m['name'] }}</span>
                                    @if ($m['business'] !== null)<a class="ix-mg-biz" href="{{ route('admin.platforms.company', $m['business']) }}">{{ $m['business']->name === Joining::NO_NAME ? 'Business without a name yet' : $m['business']->name }}</a>@else<span class="ix-mg-biz">No business yet</span>@endif</td>
                                <td data-label="Joined">{{ $day($m['joined']) }}</td>
                                <td data-label="Last seen">{{ $m['last_seen'] === null ? 'Not known' : $day($m['last_seen']) }}</td>
                                <td data-label="Where they stopped">{{ Members::STAGES[$m['stage']] }}@if ($m['stage'] === 'page')<span class="ix-mg-biz">Needs {{ str_replace(['your ', ' you'], ['their ', ' them'], \Illuminate\Support\Arr::join($m['missing'], ', ', ' and ')) }}</span>@endif</td>
                                <td data-label="What to do next">{{ $m['next'] }}@if ($m['emailed_at'] !== null)<span class="ix-mg-biz">Last email {{ $day($m['emailed_at']) }}{{ $m['back_after_email'] ? ', and they came back' : '' }}</span>@endif</td>
                                <td data-label="Status">
                                    <form method="POST" action="{{ route('admin.manage.decide', $m['id']) }}" class="ix-mg-status">
                                        @csrf
                                        <input type="hidden" name="show" value="{{ $show }}"><input type="hidden" name="page" value="{{ $people->currentPage() }}">
                                        <select class="ix-select" name="status" aria-label="Status for {{ $m['name'] }}">
                                            @foreach (MemberFollowUp::STATUSES as $value => $label)
                                                <option value="{{ $value }}" @selected($m['status'] === $value)>{{ match (true) { $value !== MemberFollowUp::TO_DO => $label, $m['reminder'] !== null => 'Email coming', $m['stage'] === 'confirm' => 'Nothing to do', default => $label } }}</option>
                                            @endforeach
                                        </select>
                                        <button class="ix-btn" aria-label="Save the status for {{ $m['name'] }}">Save</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($people->hasPages())<div class="ix-mg-more">{{ $people->links() }}</div>@endif
            @endif
        </div>
    </section>

    <section class="ix-mg-sec" aria-labelledby="journey-h">
        <div class="ix-mg-head"><h2 id="journey-h">How far people get</h2><p>Every member, where they are today</p></div>
        <div class="ix-mg-two">
            <ol class="ix-mg-box ix-mg-steps">
                @foreach ($journey as $s)
                    <li>
                        <span>{{ $s['label'] }}</span>
                        <span class="ix-mg-bar" aria-hidden="true"><svg viewBox="0 0 100 1" preserveAspectRatio="none"><rect width="{{ round($s['people'] / $top * 100, 2) }}" height="1"/></svg></span>
                        <strong>{{ number_format($s['people']) }}</strong>
                        @if ($s['stopped'] > 0)<span class="ix-mg-lost {{ $s['most'] ? 'is-most' : '' }}">{{ number_format($s['stopped']) }} stopped before this{{ $s['most'] ? ', the largest loss' : '' }}</span>@endif
                    </li>
                @endforeach
            </ol>
            <dl class="ix-mg-box ix-mg-facts">
                <div><dt>Opened another Dot platform</dt><dd>{{ $facts['platforms'] === 1 ? '1 person' : number_format($facts['platforms']).' people' }}</dd></div>
                <div><dt>Came back after their last email</dt><dd>{{ $facts['emailed'] === 0 ? 'No emails sent yet' : number_format($facts['returned']).' of '.number_format($facts['emailed']) }}</dd></div>
                <div><dt>Open questions to support</dt><dd>{{ $facts['support'] === 0 ? 'None' : number_format($facts['support']) }}</dd></div>
                <div><dt>Pages where people get stuck</dt><dd>@if ($facts['friction'])<a href="{{ route('moderation.friction') }}">See the pages</a>@else Not counted: switched off @endif</dd></div>
            </dl>
        </div>
        <p class="ix-hint ix-mg-note">The official InfoDot account and its own businesses are left out of every figure here. Visits before 25 November 2026 were not recorded, so some people show as not known.</p>
    </section>
</x-app-layout>
