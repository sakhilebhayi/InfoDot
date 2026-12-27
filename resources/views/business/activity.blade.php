<x-app-layout :title="'Activity: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">What has been happening at {{ $team->name }}</h1>
            <p class="ix-lede">@if ($page > 0){{ $from->format('j F Y') }} to {{ $to->format('j F Y') }}: @else The last {{ \App\Services\Workspace\CompanyActivity::DAYS }} days of @endif the company's processes, @if ($whole)goals, questions, results, milestones, @endif appointments, its work on the Dot platforms and the notices sent to you about it. Several updates to the same thing are folded into one line. You only see what you may open.</p>
        </div>
    </div>

    <nav class="ix-act__filter" aria-label="Show by priority">
        <a href="{{ route('business.activity', [$team, ...($page > 0 ? ['page' => $page] : [])]) }}" @if ($priority === null) aria-current="page" @endif>Everything</a>
        @foreach (\App\Models\UserNotice::PRIORITIES as $key => $label)
            <a href="{{ route('business.activity', [$team, 'priority' => $key, ...($page > 0 ? ['page' => $page] : [])]) }}" @if ($priority === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($feeds !== [] && $page === 0)
        <ul class="ix-act__feeds" aria-label="When each Dot platform last reported" data-platform-feeds>
            @foreach ($feeds as $feed)
                <li data-feed="{{ $feed['platform'] }}" @class(['is-quiet' => $feed['quiet']])>
                    @if ($feed['quiet'])
                        <strong>{{ $feed['name'] }} has not reported since {{ $feed['reported_at']->format('j M, H:i') }},</strong> so what it shows here may be out of date.
                    @else
                        {{ $feed['name'] }} last reported <time datetime="{{ $feed['reported_at']->toIso8601String() }}">{{ $feed['reported_at']->diffForHumans() }}</time>.
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    <section class="ix-act__page" aria-label="Activity" data-company-activity>
        @if ($entries === [])
            <p class="ix-ws-block__none">{{ $page > 0 ? 'Nothing in this time that you can see.' : ($priority ? 'Nothing at this priority in the last '.\App\Services\Workspace\CompanyActivity::DAYS.' days.' : 'Nothing has happened in the last '.\App\Services\Workspace\CompanyActivity::DAYS.' days that you can see. Processes, appointments and notices about the company show here as they happen.') }}</p>
        @else
            @include('business._activity-list', ['entries' => $entries])
        @endif
    </section>

    @if ($older || $page > 0)
        <nav class="ix-actions ix-act__pages" aria-label="Other times" data-activity-pages>
            @if ($older)<a class="ix-btn ix-btn--ghost" href="{{ route('business.activity', [$team, 'page' => $page + 1, ...($priority ? ['priority' => $priority] : [])]) }}">The {{ \App\Services\Workspace\CompanyActivity::DAYS }} days before</a>@endif
            @if ($page > 0)<a class="ix-btn ix-btn--ghost" href="{{ route('business.activity', [$team, ...($page > 1 ? ['page' => $page - 1] : []), ...($priority ? ['priority' => $priority] : [])]) }}">{{ $page > 1 ? 'The days after' : 'Back to the last days' }}</a>@endif
        </nav>
    @endif
</x-app-layout>
