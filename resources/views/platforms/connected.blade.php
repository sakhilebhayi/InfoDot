<x-app-layout title="Connected platforms">
    <div class="ix-plat ix-plat--connected">
        @if (session('status'))
            <p class="ix-alert" role="status">{{ session('status') }}</p>
        @endif

        <h1 class="ix-h1">Connected platforms</h1>
        <p class="ix-lede">
            @if ($isCompany)
                How the platforms {{ $team->name }} uses work together: what each pair shares, and when it last did. Nothing here needs setting up.
            @else
                Platforms work together for a company. Your personal workspace has nothing to share.
            @endif
        </p>

        @if ($connections->isEmpty())
            <p class="ix-hint" data-connected-empty>
                @if ($isCompany)
                    None of the platforms {{ $team->name }} holds share anything with each other yet. When two that work together are both switched on, they appear here.
                    <a href="{{ route('ecosystem.widget') }}">See all platforms</a>
                @else
                    <a href="{{ route('ecosystem.widget') }}">See all platforms</a>
                @endif
            </p>
        @else
            <ul class="ix-conn" data-connected>
                @foreach ($connections as $row)
                    @php $stopped = $row['stopped_at'] !== null; @endphp
                    <li class="ix-conn__row" data-pair="{{ $row['caller'] }}:{{ $row['receiver'] }}" data-state="{{ $stopped ? 'stopped' : 'on' }}">
                        <div class="ix-conn__what">
                            <h2 class="ix-conn__pair">{{ $row['caller_name'] }} <span class="ix-conn__with">with</span> {{ $row['receiver_name'] }}</h2>
                            <p class="ix-conn__shares">{{ $row['caller_name'] }} {{ implode('; ', $row['shares']) }}.</p>
                        </div>
                        <p class="ix-conn__when">
                            @if ($stopped)
                                <span class="ix-state ix-state--open">Stopped</span>
                                {{ $row['stopped_at']->format('j M Y') }}{{ $row['stopped_by'] ? ' by '.$row['stopped_by'] : '' }}
                            @elseif ($row['last_used_at'])
                                <span class="ix-state ix-state--done">Sharing</span>
                                Last used {{ $row['last_used_at']->diffForHumans() }}
                            @else
                                <span class="ix-state ix-state--solution">Ready</span>
                                Not used yet
                            @endif
                        </p>
                        @if ($canManage)
                            <form method="POST" action="{{ route($stopped ? 'connected-platforms.resume' : 'connected-platforms.stop') }}" class="ix-conn__act"
                                @unless ($stopped) data-confirm="Stop {{ $row['caller_name'] }} and {{ $row['receiver_name'] }} sharing for {{ $team->name }}? Nothing is deleted, and you can start it again here." data-confirm-label="Stop sharing" @endunless>
                                @csrf
                                <input type="hidden" name="company" value="{{ $team->uuid }}">
                                <input type="hidden" name="caller" value="{{ $row['caller'] }}">
                                <input type="hidden" name="receiver" value="{{ $row['receiver'] }}">
                                <button type="submit" class="ix-btn {{ $stopped ? 'ix-btn--primary' : 'ix-btn--ghost' }}">{{ $stopped ? 'Share again' : 'Stop sharing' }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>

            <p class="ix-hint">
                Stopping takes effect within five minutes and deletes nothing on either platform.
                @unless ($canManage) Only the owner and administrators of {{ $team->name }} can stop or start sharing. @endunless
                Which platforms the company uses is managed on <a href="{{ route('ecosystem.widget') }}">All platforms</a>.
            </p>
        @endif
    </div>
</x-app-layout>
