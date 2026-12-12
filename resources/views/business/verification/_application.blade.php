                <section id="application" class="ix-settings__sec">
                    <h2>Your application</h2>
                    <dl class="ix-biz__facts">
                        <div><dt>Registered name</dt><dd>{{ $open->registered_name }}</dd></div>
                        @if ($open->trading_name)<div><dt>Trading as</dt><dd>{{ $open->trading_name }}</dd></div>@endif
                        <div><dt>Kind</dt><dd>{{ \App\Models\BusinessVerification::CATEGORIES[$open->category] ?? $open->category }}</dd></div>
                        @if ($open->registration_number)<div><dt>Registration no.</dt><dd>{{ $open->registration_number }}</dd></div>@endif
                        <div><dt>Registered in</dt><dd>{{ $open->registration_country }}</dd></div>
                        @if ($open->website)<div><dt>Website</dt><dd>{{ $open->website }}</dd></div>@endif
                        <div><dt>Applied by</dt><dd>{{ $open->applicant?->name ?? 'Account deleted' }}, {{ $open->applicant_role }}</dd></div>
                        <div><dt>Submitted</dt><dd>{{ $open->created_at->format('j F Y') }}</dd></div>
                    </dl>

                    <h3 class="ix-vsub">Documents</h3>
                    <ul class="ix-evidence">
                        @foreach ($open->evidence as $doc)
                            <li>
                                <span class="material-symbols-rounded" aria-hidden="true">{{ $doc->kind === 'pdf' ? 'description' : 'image' }}</span>
                                <span class="ix-evidence__name">{{ $doc->name }}<small>{{ $doc->caption }}</small></span>
                                <a href="{{ route('attachments.show', $doc) }}" class="ix-btn ix-btn--ghost ix-btn--sm" target="_blank" rel="noopener">Open</a>
                            </li>
                        @endforeach
                    </ul>

                    @if ($open->evidence->count() < config('verification.max_evidence_files'))
                        <form method="post" action="{{ route('business.verification.evidence', $team) }}" enctype="multipart/form-data" class="ix-form ix-vgap">
                            @csrf
                            <div class="ix-evrow">
                                <div class="ix-field">
                                    <label class="ix-label" for="add-label">What it is</label>
                                    <select id="add-label" name="evidence[0][label]" class="ix-select">
                                        @foreach ($labels as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="ix-field">
                                    <label class="ix-label" for="add-file">Document (PDF or image)</label>
                                    <input id="add-file" type="file" name="evidence[0][file]" accept="application/pdf,image/jpeg,image/png,image/webp" required class="ix-input">
                                </div>
                            </div>
                            <div><button type="submit" class="ix-btn">Add the document</button></div>
                        </form>
                    @endif

                    <div class="ix-vbtns">
                        @if ($open->status === \App\Models\BusinessVerification::INFO_REQUIRED)
                            <form method="post" action="{{ route('business.verification.resubmit', $team) }}">@csrf<button type="submit" class="ix-btn ix-btn--primary">Send it back to InfoDot</button></form>
                        @endif
                        <form method="post" action="{{ route('business.verification.withdraw', $team) }}" data-confirm="Withdraw this application? You can apply again later.">@csrf<button type="submit" class="ix-btn ix-btn--ghost">Withdraw the application</button></form>
                    </div>
                </section>
