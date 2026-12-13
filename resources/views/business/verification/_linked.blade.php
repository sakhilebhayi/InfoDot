            <section id="linked" class="ix-settings__sec">
                <h2>Linked businesses</h2>
                <p class="ix-hint">Branches, subsidiaries, franchises, distributors and staff accounts of a verified business share its name or branding legitimately. A link is confirmed by the verified business, and then sharing is expected, not suspicious.</p>
                @if ($outgoing->isEmpty() && $incoming->isEmpty())
                    <p class="ix-hint">No links yet.</p>
                @else
                    <ul class="ix-evidence">
                        @foreach ($outgoing as $link)
                            <li>
                                <span class="material-symbols-rounded" aria-hidden="true">north_east</span>
                                <span class="ix-evidence__name">{{ $team->name }} is a {{ strtolower($kinds[$link->kind] ?? $link->kind) }} of <a href="{{ route('business.show', $link->parent) }}">{{ $link->parent->name }}</a><small>{{ $link->status === 'confirmed' ? 'Confirmed by '.$link->parent->name.' on '.$link->decided_at?->format('j M Y') : 'Waiting for '.$link->parent->name.' to confirm' }}</small></span>
                                <form method="post" action="{{ route('business.relationships.end', [$team, $link]) }}" data-confirm="{{ $link->status === 'pending' ? 'Withdraw this request? The other business is told.' : 'End this link? The other business is told.' }}" data-confirm-label="{{ $link->status === 'pending' ? 'Withdraw' : 'End link' }}">@csrf @method('DELETE')<button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">{{ $link->status === 'pending' ? 'Withdraw' : 'End link' }}</button></form>
                            </li>
                        @endforeach
                        @foreach ($incoming as $link)
                            <li>
                                <span class="material-symbols-rounded" aria-hidden="true">south_west</span>
                                <span class="ix-evidence__name"><a href="{{ route('business.show', $link->team) }}">{{ $link->team->name }}</a> says it is a {{ strtolower($kinds[$link->kind] ?? $link->kind) }} of {{ $team->name }}<small>{{ $link->status === 'confirmed' ? 'You confirmed this on '.$link->decided_at?->format('j M Y') : 'Asks you to confirm'.($link->note ? ': “'.$link->note.'”' : '') }}</small></span>
                                @if ($link->status === 'pending')
                                    <span class="ix-vbtns ix-vbtns--flush">
                                        <form method="post" action="{{ route('business.relationships.decide', [$team, $link, 'confirm']) }}">@csrf<button type="submit" class="ix-btn ix-btn--primary ix-btn--sm">Confirm</button></form>
                                        <form method="post" action="{{ route('business.relationships.decide', [$team, $link, 'decline']) }}">@csrf<button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Decline</button></form>
                                    </span>
                                @else
                                    <form method="post" action="{{ route('business.relationships.end', [$team, $link]) }}" data-confirm="{{ $link->status === 'pending' ? 'Withdraw this request? The other business is told.' : 'End this link? The other business is told.' }}" data-confirm-label="{{ $link->status === 'pending' ? 'Withdraw' : 'End link' }}">@csrf @method('DELETE')<button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">End link</button></form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                <h3 class="ix-vsub">Link this business to a verified one</h3>
                <form method="post" action="{{ route('business.relationships.claim', $team) }}" class="ix-form ix-vgap">
                    @csrf
                    <div class="ix-form__row">
                        <div class="ix-field">
                            <label class="ix-label" for="link-code">Its owner code</label>
                            <input id="link-code" name="code" class="ix-input ix-vcode__digits" maxlength="4" required value="{{ old('code') }}" placeholder="ACME" autocapitalize="characters">
                            <p class="ix-hint">The four letters on its business page.</p>
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="link-kind">{{ $team->name }} is its…</label>
                            <select id="link-kind" name="kind" class="ix-select">
                                @foreach ($kinds as $key => $label)<option value="{{ $key }}" @selected(old('kind') === $key)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="ix-field">
                        <label class="ix-label" for="link-note">A note for them (optional)</label>
                        <input id="link-note" name="note" class="ix-input" maxlength="500" value="{{ old('note') }}" placeholder="e.g. Our Rustenburg branch, opened 2024">
                    </div>
                    <div><button type="submit" class="ix-btn">Ask them to confirm</button></div>
                </form>
            </section>
