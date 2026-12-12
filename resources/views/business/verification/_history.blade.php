            <section id="history" class="ix-settings__sec">
                <h2>History</h2>
                @php($events = $history->flatMap->events->sortByDesc('id')->take(30))
                @if ($events->isEmpty())
                    <p class="ix-hint">Nothing yet.</p>
                @else
                    <ol class="ix-vhist">
                        @foreach ($events as $e)
                            <li>
                                <time datetime="{{ $e->created_at->toIso8601String() }}">{{ $e->created_at->format('j M Y, H:i') }}</time>
                                <span>{{ [
                                    'submitted' => 'Application sent', 'evidence_added' => 'Document added', 'info_provided' => 'Sent back with more information',
                                    'withdrawn' => 'Withdrawn', 'email_code_sent' => 'Code sent to the official email', 'email_confirmed' => 'Official email confirmed',
                                    'review_started' => 'A reviewer started', 'info_requested' => 'InfoDot asked for more information', 'approved' => 'Verified',
                                    'rejected' => 'Not approved', 'reconfirmed' => 'New details confirmed', 'suspended' => 'Suspended', 'reinstated' => 'Reinstated',
                                    'revoked' => 'Revoked', 'identity_changed' => 'Verified details changed — back for review', 'expired' => 'Lapsed',
                                    'superseded' => 'Replaced by a renewal', 'evidence_purged' => 'Documents deleted after the retention period',
                                    'protection_ended' => 'Name protection ended',
                                ][$e->event] ?? $e->event }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
