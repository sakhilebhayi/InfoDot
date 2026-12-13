<x-app-layout :title="$enquiry->reference">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $enquiry->title() }}</h1>
            <p class="ix-lede">{{ $enquiry->reference }} · {{ $enquiry->departmentLabel() }} · <strong>{{ $enquiry->statusLabel() }}</strong></p>
        </div>
        <a class="ix-btn" href="{{ route('admin.support') }}">All enquiries</a>
    </div>
    @include('admin.platforms._tabs', ['current' => 'support'])

    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    <div class="ix-deskgrid">
        <div>
            <section class="ix-thread" aria-label="Conversation and notes">
                <article class="ix-thread__msg ix-thread__msg--you">
                    <header><strong>{{ $enquiry->name }}</strong> <span class="ix-hint">{{ $enquiry->email }}</span> <time datetime="{{ $enquiry->created_at->toIso8601String() }}">{{ $enquiry->created_at->timezone(config('app.display_timezone'))->format('j M Y, H:i') }}</time></header>
                    <p>{!! nl2br(e($enquiry->message)) !!}</p>
                    @foreach ($enquiry->attachments->whereNull('support_message_id') as $f)
                        <p><a href="{{ route('admin.support.attachment', [$enquiry, $f]) }}">{{ $f->original_name }}</a> <span class="ix-hint">{{ number_format($f->size / 1024, 0) }} KB</span></p>
                    @endforeach
                </article>
                @foreach ($thread as $m)
                    <article class="ix-thread__msg {{ $m->internal ? 'ix-thread__msg--note' : ($m->author_kind === 'staff' ? 'ix-thread__msg--staff' : 'ix-thread__msg--you') }}">
                        <header>
                            <strong>{{ $m->author?->name ?? 'Someone' }}</strong>
                            @if ($m->internal)<span class="ix-hint">Internal note: only staff see this</span>@endif
                            <time datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->timezone(config('app.display_timezone'))->format('j M Y, H:i') }}</time>
                        </header>
                        <p>{!! nl2br(e($m->body)) !!}</p>
                        @foreach ($m->attachments as $f)
                            <p><a href="{{ route('admin.support.attachment', [$enquiry, $f]) }}">{{ $f->original_name }}</a></p>
                        @endforeach
                    </article>
                @endforeach
            </section>

            <form class="ix-form" method="post" action="{{ route('admin.support.reply', $enquiry) }}" enctype="multipart/form-data">
                @csrf
                <div class="ix-field"><label class="ix-label" for="r-body">Reply to {{ $enquiry->name }}</label><textarea class="ix-textarea" id="r-body" name="body" rows="5" required maxlength="5000"></textarea><p class="ix-hint">This is emailed to {{ $enquiry->email }} and shown on their enquiries page.</p></div>
                <div class="ix-field"><label class="ix-label" for="r-files">Attach a file <span class="ix-hint">optional</span></label><input class="ix-input" id="r-files" name="attachments[]" type="file" multiple accept=".png,.jpg,.jpeg,.webp,.pdf,.txt"></div>
                <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit" @disabled(! $enquiry->isOpenForReplies())>Send reply</button></div>
            </form>

            <form class="ix-form" method="post" action="{{ route('admin.support.note', $enquiry) }}">
                @csrf
                <div class="ix-field"><label class="ix-label" for="n-body">Internal note</label><textarea class="ix-textarea" id="n-body" name="body" rows="3" required maxlength="5000"></textarea><p class="ix-hint">Never sent, never shown to the person.</p></div>
                <div class="ix-actions"><button class="ix-btn" type="submit">Save note</button></div>
            </form>
        </div>

        <aside class="ix-deskside" aria-label="Enquiry details">
            <dl class="ix-cs__facts">
                <div><dt>From</dt><dd>{{ $enquiry->name }}<br>{{ $enquiry->email }}@if ($enquiry->user_id) <span class="ix-hint">(signed in)</span>@endif</dd></div>
                @if ($enquiry->business_name)<div><dt>Business</dt><dd>{{ $enquiry->business_name }}</dd></div>@endif
                @if ($enquiry->account_email)<div><dt>Account email</dt><dd>{{ $enquiry->account_email }}</dd></div>@endif
                <div><dt>Department</dt><dd>{{ $enquiry->teamLabel() }} → {{ $recipient ?? 'no mailbox set' }}</dd></div>
                <div><dt>Platform</dt><dd>{{ $enquiry->platformLabel() ?? 'None' }}</dd></div>
                <div><dt>Emails</dt><dd>Department: {{ $enquiry->department_mail }} · Person: {{ $enquiry->confirmation_mail }} · tried {{ $enquiry->mail_attempts }}×</dd></div>
                <div><dt>First answer</dt><dd>{{ $enquiry->minutesToFirstResponse() !== null ? $enquiry->minutesToFirstResponse().' minutes after it arrived' : 'Not answered yet' }}</dd></div>
                <div><dt>Resolved</dt><dd>{{ $enquiry->minutesToResolution() !== null ? $enquiry->minutesToResolution().' minutes after it arrived' : 'Not yet' }}</dd></div>
            </dl>

            <form class="ix-form" method="post" action="{{ route('admin.support.status', $enquiry) }}">@csrf
                <div class="ix-field"><label class="ix-label" for="st">Status</label>
                    <select class="ix-select" id="st" name="status">@foreach ($statuses as $k => $n)<option value="{{ $k }}" @selected($enquiry->status === $k)>{{ $n }}</option>@endforeach</select></div>
                <button class="ix-btn ix-btn--sm" type="submit">Update status</button>
            </form>
            <form class="ix-form" method="post" action="{{ route('admin.support.assign', $enquiry) }}">@csrf
                <div class="ix-field"><label class="ix-label" for="as">Assigned to</label>
                    <select class="ix-select" id="as" name="assignee"><option value="">Nobody</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected($enquiry->assigned_to === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                <button class="ix-btn ix-btn--sm" type="submit">Assign</button>
            </form>
            @if (in_array($enquiry->department_mail, ['failed', 'pending', 'unrouted'], true) || $enquiry->confirmation_mail !== 'sent')
                <form method="post" action="{{ route('admin.support.resend', $enquiry) }}">@csrf<button class="ix-btn ix-btn--sm" type="submit">Send the emails again</button></form>
            @endif

            <h2 class="ix-h3">History</h2>
            <ol class="ix-deskevents">
                @foreach ($events as $ev)
                    <li><time datetime="{{ $ev->created_at->toIso8601String() }}">{{ $ev->created_at->timezone(config('app.display_timezone'))->format('j M, H:i') }}</time> {{ \Illuminate\Support\Str::headline($ev->type) }}@if ($ev->actor) by {{ $ev->actor->name }}@endif</li>
                @endforeach
            </ol>
        </aside>
    </div>
</x-app-layout>
