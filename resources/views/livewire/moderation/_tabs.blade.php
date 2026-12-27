{{-- The moderators' desk views. `counts` is given by the queue, which has already counted what is waiting. --}}
<nav class="ix-mod__tabs" aria-label="Moderation views">
    <a href="{{ route('moderation', ['tab' => 'reports']) }}" @if ($current === 'reports') aria-current="page" @endif>Reports @isset($counts)<span class="ix-mod__n">{{ $counts['reports'] }} open</span>@endisset</a>
    <a href="{{ route('moderation', ['tab' => 'appeals']) }}" @if ($current === 'appeals') aria-current="page" @endif>Appeals @isset($counts)<span class="ix-mod__n">{{ $counts['appeals'] }} open</span>@endisset</a>
    <a href="{{ route('moderation', ['tab' => 'approvals']) }}" @if ($current === 'approvals') aria-current="page" @endif>Awaiting approval @isset($counts)<span class="ix-mod__n">{{ $counts['approvals'] }} waiting</span>@endisset</a>
    <a href="{{ route('moderation.library') }}" @if ($current === 'library') aria-current="page" @endif>Recommended</a>
    <a href="{{ route('moderation.topics') }}" @if ($current === 'topics') aria-current="page" @endif>Topics</a>
    <a href="{{ route('moderation.verifications') }}" @if (($current ?? null) === 'verifications') aria-current="page" @endif>Business verification</a>
    <a href="{{ route('moderation.trust') }}" @if (($current ?? null) === 'trust') aria-current="page" @endif>Business trust</a>
    <a href="{{ route('moderation.identity') }}" @if (($current ?? null) === 'identity') aria-current="page" @endif>Identity conflicts</a>
    <a href="{{ route('moderation.accounts') }}" @if (($current ?? null) === 'accounts') aria-current="page" @endif>Accounts</a>
    <a href="{{ route('process-templates.review') }}">Process templates</a>
    <a href="{{ route('moderation.seminars') }}" @if (($current ?? null) === 'seminars') aria-current="page" @endif>Seminars</a>
    <a href="{{ route('moderation.friction') }}" @if ($current === 'friction') aria-current="page" @endif>Where people struggle</a>
    @if (app(\App\Services\Results\DidItWorkFeature::class)->available())
        <a href="{{ route('moderation.results') }}" @if ($current === 'results') aria-current="page" @endif>Did it work?</a>
    @endif
    @if (config('reputation.enabled'))
        <a href="{{ route('moderation.rings') }}" @if (($current ?? null) === 'rings') aria-current="page" @endif>Account rings</a>
    @endif
</nav>
