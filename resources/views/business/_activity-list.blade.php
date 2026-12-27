{{-- Business workspace, W3: one line per thing that changed (several updates to it are folded into the line), newest first. What needs
     someone carries the danger rule and says so in words. --}}
<ol class="ix-ws-list ix-act" data-activity-list>
    @foreach ($entries as $entry)
        <li data-activity-key="{{ $entry['key'] }}" data-priority="{{ $entry['priority'] }}" @class(['is-urgent' => in_array($entry['priority'], ['critical', 'high'], true)])>
            @if ($entry['url'])
                <a class="ix-ws-list__name" href="{{ $entry['url'] }}">{{ $entry['title'] }}</a>
            @else
                <span class="ix-ws-list__name">{{ $entry['title'] }}</span>
            @endif
            <span class="ix-ws-list__why">
                @if (in_array($entry['priority'], ['critical', 'high'], true))<strong>{{ \App\Models\UserNotice::PRIORITIES[$entry['priority']] }}.</strong> @endif
                {{ $entry['what'] }}@if ($entry['who']), by {{ $entry['who'] }}@endif,
                <time datetime="{{ $entry['at']->toIso8601String() }}">{{ $entry['at']->diffForHumans() }}</time>@if ($entry['more'] > 0), and {{ $entry['more'] }} earlier {{ \Illuminate\Support\Str::plural('update', $entry['more']) }}@endif.
            </span>
        </li>
    @endforeach
</ol>
