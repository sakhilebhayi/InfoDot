<x-app-layout :title="$enquiry->subject">
    @php
        $firstReply = $enquiry->first_response_at ? $enquiry->created_at->diffInSeconds($enquiry->first_response_at) : null;
    @endphp
    <header class="ix-convhead">
        <a href="{{ $enquiry->isByHand() ? route('business.inbox.sales', $team) : route('business.inbox', $team) }}" class="ix-convhead__back"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>{{ $enquiry->isByHand() ? 'Back to sales' : 'Back to the inbox' }}</a>
        <div class="ix-convhead__title">
            <h1 class="ix-h1">{{ $enquiry->subject }}</h1>
            @if ($enquiry->isByHand())<span @class(['ix-chip', 'ix-chip--done' => $enquiry->sale_stage === 'won'])>{{ \App\Models\Enquiry::SALE_STAGES[$enquiry->sale_stage] ?? 'Sale' }}</span>
            @else<span @class(['ix-chip', 'ix-chip--open' => $enquiry->status === 'new', 'ix-chip--done' => in_array($enquiry->status, ['resolved', 'closed'], true)])>{{ \App\Models\Enquiry::STATUSES[$enquiry->status] ?? $enquiry->status }}</span>@endif
            <x-demo-mark :of="$enquiry" />
        </div>
        <dl class="ix-convhead__meta">
            <div><dt>From</dt><dd>{{ $enquiry->fromLabel() }}@if ($enquiry->customerTeam), for @if ($enquiry->customerTeam->isVisibleTo(auth()->user()))<a href="{{ route('business.show', $enquiry->customerTeam) }}">{{ $enquiry->customerTeam->name }}</a>@else{{ $enquiry->customerTeam->name }}@endif @endif</dd></div>
            <div><dt>About</dt><dd>{{ $enquiry->categoryLabel() }}</dd></div>
            @if ($enquiry->lead_phone)<div><dt>Phone</dt><dd><a href="tel:{{ preg_replace('/[^+\d]/', '', $enquiry->lead_phone) }}">{{ $enquiry->lead_phone }}</a></dd></div>@endif
            @if ($enquiry->lead_email)<div><dt>Email</dt><dd><a href="mailto:{{ $enquiry->lead_email }}">{{ $enquiry->lead_email }}</a></dd></div>@endif
            @if ($enquiry->isByHand())<div><dt>How they asked</dt><dd>{{ \App\Models\Enquiry::LEAD_SOURCES[$enquiry->lead_source] ?? 'Another way' }}</dd></div>@endif
            <div><dt>{{ $enquiry->isByHand() ? 'Added' : 'Received' }}</dt><dd>{{ $enquiry->created_at->copy()->timezone((string) config('app.display_timezone'))->format('j M Y, H:i') }}</dd></div>
            @if ($support?->answerByLabel($enquiry))<div><dt>Answer by</dt><dd>{{ $support->answerByLabel($enquiry) }}@if ($support->isLate($enquiry)) <span class="ix-chip ix-chip--open">Late</span>@endif</dd></div>@endif
            @if ($support?->isRequest($enquiry) && $enquiry->solved !== null)<div><dt>Solved, says the customer</dt><dd>{{ $enquiry->solved ? 'Yes' : 'Not yet' }}</dd></div>@elseif ($support?->asks($enquiry))<div><dt>Solved, says the customer</dt><dd>No answer yet</dd></div>@endif
            @unless ($enquiry->isByHand())<div><dt>First reply</dt><dd>{{ match (true) { $firstReply === null => 'Not yet', $firstReply < 60 => 'Within a minute', default => $enquiry->created_at->diffForHumans($enquiry->first_response_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]).' after it arrived' } }}</dd></div>@endunless
        </dl>
    </header>

    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<div class="ix-error" role="alert"><p>{{ $errors->first() }}</p></div>@endif

    <div class="ix-conv">
        <div class="ix-conv__main">
            @include('inbox._thread', ['side' => 'business'])

            @if ($enquiry->lead_cleared_at)
            <p class="ix-conv__closed" role="note"><span>The details of this person were removed on {{ $enquiry->lead_cleared_at->format('j F Y') }}. Only the stage, the value and the dates are kept.</span></p>
            @else
            <form method="post" action="{{ route('business.inbox.reply', [$team, $enquiry]) }}" enctype="multipart/form-data" class="ix-composer">
                @csrf
                <label class="ix-composer__label" for="body">Write</label>
                <textarea class="ix-textarea ix-composer__text" id="body" name="body" rows="5" maxlength="{{ config('enquiries.max_length') }}" required placeholder="{{ $enquiry->isByHand() ? 'What was said, and what happens next' : 'Reply to '.($enquiry->customer?->name ?? 'the customer').', or add a note for your colleagues' }}">{{ old('body') }}</textarea>
                <div class="ix-composer__bar">
                    <label class="ix-composer__files"><span class="ix-sr">Files, optional, up to {{ config('enquiries.max_files') }}</span><input type="file" id="files" name="files[]" multiple accept="image/jpeg,image/png,image/webp,image/gif,application/pdf,video/mp4"></label>
                    <div class="ix-composer__send">
                        @unless ($enquiry->isByHand())<button type="submit" class="ix-btn ix-btn--primary" @if(! $enquiry->customer) disabled @endif><span class="material-symbols-rounded" aria-hidden="true">send</span>Reply to {{ $enquiry->customer?->name ?? 'the customer' }}</button>@endunless
                        <button type="submit" name="internal" value="1" class="ix-btn"><span class="material-symbols-rounded" aria-hidden="true">sticky_note_2</span>{{ $enquiry->isByHand() ? 'Add note' : 'Add internal note' }}</button>
                    </div>
                </div>
            </form>
            <p class="ix-composer__hint">@if ($enquiry->isByHand())This person was added by hand, so there is nobody to reply to here. Notes stay inside {{ $team->name }}. Files are optional: up to {{ config('enquiries.max_files') }}.@else Replies go out as {{ $team->name }}; the customer does not see which of you wrote them. Internal notes stay inside the business. Files are optional: up to {{ config('enquiries.max_files') }}.@endif</p>
            @endif
        </div>

        <aside class="ix-conv__rail" aria-label="Handling">
            @include('inbox._appointment')
            @if ($enquiry->isAppointmentRequest() && $enquiry->appointment_state === \App\Models\Enquiry::APPOINTMENT_REQUESTED && $enquiry->customer)
                <section class="ix-biz__card" aria-labelledby="appt-answer-h">
                    <h2 id="appt-answer-h">Answer the request</h2>
                    <form method="post" action="{{ route('business.inbox.appointment', [$team, $enquiry]) }}" class="ix-form">
                        @csrf
                        <input type="hidden" name="decision" value="accept">
                        <div class="ix-field">
                            <label class="ix-label" for="appt_on">Date</label>
                            <input class="ix-input" type="date" id="appt_on" name="on" required min="{{ \App\Support\Processes\Rhythm::today()->toDateString() }}" value="{{ old('on', $enquiry->requested_on?->lt(\App\Support\Processes\Rhythm::today()) ? null : $enquiry->requested_on?->toDateString()) }}">
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="appt_at">Time</label>
                            <input class="ix-input" type="time" id="appt_at" name="at" required step="900" value="{{ old('at', preg_match('/^\d{2}:\d{2}$/', (string) $enquiry->requested_time) ? $enquiry->requested_time : null) }}">
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="appt_minutes">How long</label>
                            <select class="ix-select" id="appt_minutes" name="minutes" required>
                                @foreach (\App\Models\Enquiry::LENGTHS as $m)<option value="{{ $m }}" @selected((int) old('minutes', $enquiry->requested_minutes ?? 60) === $m)>{{ \App\Models\Enquiry::lengthLabel($m) }}</option>@endforeach
                            </select>
                        </div>
                        <div class="ix-field">
                            <label class="ix-label" for="appt_note">Note <span class="ix-hint">optional, for example where to meet</span></label>
                            <textarea class="ix-textarea" id="appt_note" name="note" rows="2" maxlength="1000">{{ old('note') }}</textarea>
                        </div>
                        <button type="submit" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">check_circle</span>Accept</button>
                    </form>
                    <details class="ix-vgap"><summary class="ix-btn ix-btn--sm">Decline</summary>
                        <form method="post" action="{{ route('business.inbox.appointment', [$team, $enquiry]) }}" class="ix-form ix-vgap">
                            @csrf
                            <input type="hidden" name="decision" value="decline">
                            <div class="ix-field">
                                <label class="ix-label" for="appt_reason">Reason <span class="ix-hint">{{ $enquiry->customer->name }} reads this</span></label>
                                <textarea class="ix-textarea" id="appt_reason" name="reason" rows="3" minlength="5" maxlength="1000" required>{{ old('reason') }}</textarea>
                            </div>
                            <button type="submit" class="ix-btn ix-btn--danger ix-btn--sm">Decline the request</button>
                        </form>
                    </details>
                    <p class="ix-hint">Accepting records the time here and tells {{ $enquiry->customer->name }}. It does not block time in a calendar.</p>
                </section>
            @endif
            @if ($sales)@include('inbox._sale')@endif
            @unless ($enquiry->lead_cleared_at)<section class="ix-biz__card">
                <h2>Handling</h2>
                <form method="post" action="{{ route('business.inbox.update', [$team, $enquiry]) }}" class="ix-form">
                    @csrf
                    @unless ($enquiry->isByHand())<div class="ix-field">
                        <label class="ix-label" for="status">Status</label>
                        <select class="ix-select" id="status" name="status">
                            @foreach (\App\Models\Enquiry::STATUSES as $value => $label)<option value="{{ $value }}" @selected($enquiry->status === $value)>{{ $label }}</option>@endforeach
                        </select>
                    </div>@endunless
                    @if ($support?->isRequest($enquiry))
                        <div class="ix-field">
                            <label class="ix-label" for="priority">Priority</label>
                            <select class="ix-select" id="priority" name="priority" aria-describedby="priority-h">
                                @foreach (\App\Models\Enquiry::PRIORITIES as $value => $label)<option value="{{ $value }}" @selected($enquiry->priority === $value)>{{ $label }}</option>@endforeach
                            </select>
                            <p class="ix-hint" id="priority-h">The customer does not see it. When you mark the request resolved, they are asked whether it was.</p>
                        </div>
                    @elseif ($support && ! $enquiry->isAppointmentRequest() && ! $enquiry->isByHand())
                        <label class="ix-choice__chk"><input type="checkbox" name="support_request" value="1"> Make this a support request</label>
                        <p class="ix-hint">For someone who needs help with something they bought. It gets a priority and your answer times.</p>
                    @endif
                    @if ($manager)
                        <div class="ix-field">
                            <label class="ix-label" for="assigned_to">With</label>
                            <select class="ix-select" id="assigned_to" name="assigned_to">
                                <option value="">The whole inbox</option>
                                @foreach ($members as $member)<option value="{{ $member->id }}" @selected($enquiry->assigned_to === $member->id)>{{ $member->name }}</option>@endforeach
                            </select>
                        </div>
                    @else
                        <p class="ix-hint">With you. The owner or an administrator can give it to someone else.</p>
                    @endif
                    <div class="ix-field">
                        <label class="ix-label" for="follow_up_on">Follow up on</label>
                        <input class="ix-input" type="date" id="follow_up_on" name="follow_up_on" min="{{ \App\Support\Processes\Rhythm::today()->toDateString() }}" value="{{ $enquiry->follow_up_on?->toDateString() }}">
                        @if ($enquiry->follow_up_on)<label class="ix-choice__chk"><input type="checkbox" name="clear_follow_up" value="1"> Clear the date</label>@endif
                        <p class="ix-hint">On that morning, whoever has it gets a reminder.</p>
                    </div>
                    <button type="submit" class="ix-btn ix-btn--primary">Save</button>
                </form>
            </section>

            @include('inbox._process')@endunless

            @if ($enquiry->isByHand() && ! $enquiry->lead_cleared_at)
                <section class="ix-biz__card" aria-labelledby="clear-h">
                    <h2 id="clear-h">This person's details</h2>
                    <p class="ix-trust__line">If they ask you to remove their details, or should not have been added, do it here. Otherwise InfoDot removes them {{ config('enquiries.lead_months') }} months after the last change to this lead.</p>
                    <details class="ix-vgap"><summary class="ix-btn ix-btn--danger ix-btn--sm">Remove their details</summary>
                        <form method="post" action="{{ route('business.inbox.clear', [$team, $enquiry]) }}" class="ix-vgap">@csrf
                            <p class="ix-hint">Their name, phone number, email address, what they asked for, your notes and the files go. This cannot be undone. A won or lost sale still counts in your figures; an open one leaves the list.</p>
                            <button type="submit" class="ix-btn ix-btn--danger ix-btn--sm">Yes, remove them</button>
                        </form>
                    </details>
                </section>
            @endif

            @if ($manager && $enquiry->customer)
                <section class="ix-biz__card">
                    <h2>Sender</h2>
                    @if ($blocked)
                        <p class="ix-trust__line">{{ $enquiry->customer->name }} cannot open new enquiries with {{ $team->name }}.</p>
                        <form method="post" action="{{ route('business.inbox.block', [$team, $enquiry]) }}">@csrf<input type="hidden" name="unblock" value="1"><button type="submit" class="ix-btn ix-btn--sm">Allow new enquiries again</button></form>
                    @else
                        <p class="ix-trust__line">If this person is sending spam or abuse, stop them opening new enquiries with {{ $team->name }}. They are not told who did it, and this conversation stays.</p>
                        <details><summary class="ix-btn ix-btn--danger ix-btn--sm">Block new enquiries</summary>
                            <form method="post" action="{{ route('business.inbox.block', [$team, $enquiry]) }}" class="ix-vgap">@csrf<button type="submit" class="ix-btn ix-btn--danger ix-btn--sm">Yes, block {{ $enquiry->customer->name }}</button></form>
                        </details>
                    @endif
                </section>
            @endif
        </aside>
    </div>
</x-app-layout>
