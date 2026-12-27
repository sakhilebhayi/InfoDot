        <form method="POST" action="{{ route('admin.growth.targets') }}" class="ix-panel">
            @csrf
            <div class="ix-panel__head"><h2>Targets</h2></div>
            <div class="ix-panel__body">
                <p class="ix-hint">A target is a plan. It is shown beside the figure counted today and never replaces it. Leave a value empty to remove the target.</p>
                @foreach ($targets as $metric => $t)
                    <div class="ix-field">
                        <label for="t-{{ $metric }}">{{ $t['label'] }}: {{ number_format($t['actual']) }} today</label>
                        <input id="t-{{ $metric }}" class="ix-input" type="number" min="1" name="targets[{{ $metric }}][value]" value="{{ $t['target'] }}" placeholder="No target">
                        <input class="ix-input" type="date" name="targets[{{ $metric }}][date]" value="{{ $t['target_date'] ? \Illuminate\Support\Carbon::parse($t['target_date'])->toDateString() : '' }}" aria-label="Target date for {{ $t['label'] }}">
                        @if ($t['progress'] !== null)<p class="ix-hint">{{ $t['progress'] }}% of the way{{ $t['target_date'] ? ', for '.$t['target_date'] : '' }}.</p>@endif
                    </div>
                @endforeach
                <button class="ix-btn ix-btn--primary">Save targets</button>
            </div>
        </form>
