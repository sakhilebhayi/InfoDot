        {{-- The first pilot (market brief, owner 2026-12-15): ten businesses walked through one process each. Progress is read from each
             business's own records. --}}
        <section class="ix-panel" aria-labelledby="pilot-h">
            <div class="ix-panel__head"><h2 id="pilot-h">Pilot businesses</h2></div>
            <div class="ix-panel__body">
                <p class="ix-hint">Each business works through one process. Unless you choose one, a business with an idea or just starting gets "Registering the business", and a business that trades gets "Invoicing and following up on payment". The goal is ten businesses that finish.</p>
                @if (count($pilot) === 0)
                    <p>No business is in the pilot yet. Add the first one below.</p>
                @else
                    <div class="ix-tablewrap">
                        <table class="ix-table">
                            <thead><tr><th scope="col">Business</th><th scope="col">Process</th><th scope="col">Where they are</th><th scope="col">Last activity</th><th scope="col"><span class="ix-sr">Remove</span></th></tr></thead>
                            <tbody>
                                @foreach ($pilot as $row)
                                    @php($team = $row['pilot']->team)
                                    <tr>
                                        <td data-label="Business">
                                            @if ($team)<a href="{{ route('business.show', $team) }}">{{ $team->name }}</a> <span class="muted">{{ $team->code }}</span>@endif
                                            @if ($row['pilot']->note)<br><span class="muted">{{ $row['pilot']->note }}</span>@endif
                                        </td>
                                        <td data-label="Process">
                                            @if ($row['template']){{ $row['template']->title }}@else <span class="muted">Template not found</span>@endif
                                            <br><span class="muted">{{ $row['chosen'] ? 'Chosen' : 'Suggested by stage' }}</span>
                                        </td>
                                        <td data-label="Where they are">
                                            <span class="ix-chip @if ($row['state'] === 'finished') ix-chip--done @elseif ($row['state'] === 'running') ix-chip--open @endif">{{ $row['label'] }}</span>
                                            @if ($row['total'] > 0) {{ $row['done'] }} of {{ $row['total'] }} steps @endif
                                            @if ($row['at'])<br><span class="muted">Next: {{ $row['at'] }}@if ($row['overdue']), overdue @endif</span>@endif
                                        </td>
                                        <td data-label="Last activity" class="muted">{{ $row['last'] ? $row['last']->diffForHumans() : 'None yet' }}</td>
                                        <td>
                                            <form method="POST" action="{{ route('admin.growth.pilot.remove', $row['pilot']) }}" data-confirm="Take {{ $team?->name ?? 'this business' }} out of the pilot? Its own processes stay as they are." data-confirm-label="Remove"> 
                                                @csrf
                                                <button class="ix-btn ix-btn--ghost">Remove</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="ix-hint">{{ collect($pilot)->where('state', 'finished')->count() }} of {{ count($pilot) }} finished.</p>
                @endif
            </div>
        </section>

        <form method="POST" action="{{ route('admin.growth.pilot') }}" class="ix-panel ix-vgap" aria-labelledby="pilot-add-h">
            @csrf
            <div class="ix-panel__head"><h2 id="pilot-add-h">Add a business</h2></div>
            <div class="ix-panel__body">
                <div class="ix-field">
                    <label for="pilot-code">Business code</label>
                    <input id="pilot-code" class="ix-input" name="code" type="text" required maxlength="12" autocomplete="off" value="{{ old('code') }}" aria-describedby="pilot-code-h @error('code') pilot-code-e @enderror" @error('code') aria-invalid="true" @enderror>
                    <p class="ix-hint" id="pilot-code-h">The four letters beside the business's name on its page, for example PURA.</p>
                    @error('code')<p class="ix-error" id="pilot-code-e">{{ $message }}</p>@enderror
                </div>
                <div class="ix-field">
                    <label for="pilot-template">Process</label>
                    <select id="pilot-template" name="template" class="ix-select" @error('template') aria-invalid="true" aria-describedby="pilot-template-e" @enderror>
                        <option value="">Suggested by the business's stage</option>
                        @foreach ($pilotTemplates as $slug => $title)
                            <option value="{{ $slug }}" @selected(old('template') === $slug)>{{ $title }}</option>
                        @endforeach
                    </select>
                    @error('template')<p class="ix-error" id="pilot-template-e">{{ $message }}</p>@enderror
                </div>
                <div class="ix-field">
                    <label for="pilot-note">Note</label>
                    <input id="pilot-note" class="ix-input" name="note" type="text" maxlength="500" value="{{ old('note') }}" aria-describedby="pilot-note-h">
                    <p class="ix-hint" id="pilot-note-h">Optional, for you only. For example when the call is booked.</p>
                </div>
                <button class="ix-btn ix-btn--primary">Add to the pilot</button>
            </div>
        </form>
