<x-app-layout :title="'Activity: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">What has been happening at {{ $team->name }}</h1>
            <p class="ix-lede">The last {{ \App\Services\Workspace\CompanyActivity::DAYS }} days of the company's processes, appointments and the notices sent to you about it. Several updates to the same thing are folded into one line. You only see what you may open.</p>
        </div>
    </div>

    <nav class="ix-act__filter" aria-label="Show by priority">
        <a href="{{ route('business.activity', $team) }}" @if ($priority === null) aria-current="page" @endif>Everything</a>
        @foreach (\App\Models\UserNotice::PRIORITIES as $key => $label)
            <a href="{{ route('business.activity', [$team, 'priority' => $key]) }}" @if ($priority === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <section class="ix-act__page" aria-label="Activity" data-company-activity>
        @if ($entries === [])
            <p class="ix-ws-block__none">{{ $priority ? 'Nothing at this priority in the last '.\App\Services\Workspace\CompanyActivity::DAYS.' days.' : 'Nothing has happened in the last '.\App\Services\Workspace\CompanyActivity::DAYS.' days that you can see. Processes, appointments and notices about the company show here as they happen.' }}</p>
        @else
            @include('business._activity-list', ['entries' => $entries])
        @endif
    </section>
</x-app-layout>
