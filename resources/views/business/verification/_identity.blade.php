                <section id="identity" class="ix-settings__sec">
                    <h2>Identity alerts</h2>
                    <p class="ix-hint">Because {{ $team->name }} is verified, InfoDot compares every new or changed business account with it — names, registration number, website and branding. When an account matches closely, a reviewer looks at it, and you hear about it here. A match is not proof of anything: it is often a branch or a business with a similar name.</p>
                    @forelse ($alerts as $alert)
                        <div class="ix-vstate ix-vgap">
                            <span class="ix-vstate__mark {{ in_array($alert->level, ['high', 'critical'], true) ? 'ix-vstate__mark--stop' : 'ix-vstate__mark--wait' }}" aria-hidden="true">{{ $alert->level }}</span>
                            <div>
                                <h3 class="ix-vstate__h">“{{ $alert->subject->name }}” shares details with {{ $team->name }}</h3>
                                <p>Matching: {{ collect($alert->signals)->pluck('type')->map(fn ($t) => ['registration_number' => 'registration number', 'name_exact' => 'name', 'name_lookalike' => 'a look-alike name', 'name_similar' => 'a similar name', 'website' => 'website', 'contact_domain' => 'email domain', 'logo' => 'logo', 'cover' => 'cover photograph', 'same_country' => 'country'][$t] ?? $t)->implode(', ') }}. Found {{ $alert->created_at->format('j M Y') }}. {{ $alert->status === 'escalated' ? 'InfoDot is investigating.' : 'A reviewer is looking at it.' }}</p>
                                <p class="ix-hint">If it is your branch, franchise or staff account, ask it to send you a link request and confirm it above.</p>
                            </div>
                        </div>
                    @empty
                        <p class="ix-hint">No account matches {{ $team->name }} closely right now.</p>
                    @endforelse
                </section>
