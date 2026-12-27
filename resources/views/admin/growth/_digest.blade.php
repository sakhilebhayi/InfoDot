        {{-- The Business Growth Digest (owner brief 2026-12-15): editions are written and approved here. Only an approved edition is
             published, at its send time; a draft whose time passes is skipped. --}}
        @php($tz = config('app.display_timezone'))
        @php($stateWords = ['draft' => 'Draft', 'approved' => 'Approved, waiting', 'published' => 'Published', 'skipped' => 'Skipped, not approved in time'])
        <section class="ix-panel" aria-labelledby="digest-h">
            <div class="ix-panel__head"><h2 id="digest-h">Editions</h2></div>
            <div class="ix-panel__body">
                <p class="ix-hint">Four a week: @foreach ($digestThemes as $theme){{ $theme['name'] }} on {{ $theme['day'] }}@if (! $loop->last), @endif @endforeach. Published editions appear on <a href="{{ route('digest.index') }}">the public archive</a> and in its feed. Email to readers starts once they can opt in.</p>
                @if ($digest->isEmpty())
                    <p>No edition yet. Start the first one below.</p>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table">
                            <thead><tr><th scope="col">Edition</th><th scope="col">Theme</th><th scope="col">Send time</th><th scope="col">State</th></tr></thead>
                            <tbody>
                                @foreach ($digest as $edition)
                                    @php($state = $edition->state())
                                    <tr>
                                        <td data-label="Edition"><a href="{{ $state === 'published' ? route('digest.show', $edition) : route('admin.growth.digest.edit', $edition) }}">{{ $edition->title }}</a></td>
                                        <td data-label="Theme">{{ $edition->themeName() }}</td>
                                        <td data-label="Send time">{{ $edition->send_at->timezone($tz)->format('D j M, H:i') }}</td>
                                        <td data-label="State"><span class="ix-chip @if ($state === 'published') ix-chip--done @elseif ($state === 'approved') ix-chip--open @endif">{{ $stateWords[$state] }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        <form method="POST" action="{{ route('admin.growth.digest.store') }}" class="ix-panel ix-vgap" aria-labelledby="digest-new-h">
            @csrf
            <div class="ix-panel__head"><h2 id="digest-new-h">Start an edition</h2></div>
            <div class="ix-panel__body">
                <div class="ix-field">
                    <label for="digest-theme">Theme</label>
                    <select id="digest-theme" name="theme" class="ix-select" required>
                        @foreach ($digestThemes as $key => $theme)
                            <option value="{{ $key }}" @selected(old('theme') === $key)>{{ $theme['name'] }}, {{ $theme['day'] }} {{ $theme['time'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ix-field">
                    <label for="digest-date">Send date</label>
                    <input id="digest-date" class="ix-input" name="date" type="date" required min="{{ now($tz)->toDateString() }}" value="{{ old('date') }}" @error('date') aria-invalid="true" aria-describedby="digest-date-e" @enderror>
                    @error('date')<p class="ix-error" id="digest-date-e">{{ $message }}</p>@enderror
                </div>
                <div class="ix-field">
                    <label for="digest-title">Title</label>
                    <input id="digest-title" class="ix-input" name="title" type="text" required maxlength="160" value="{{ old('title') }}" aria-describedby="digest-title-h">
                    <p class="ix-hint" id="digest-title-h">The email subject and the page heading. Say what the reader gets, for example "Three ways to get paid on time".</p>
                </div>
                <button class="ix-btn ix-btn--primary">Start the edition</button>
            </div>
        </form>
