<x-app-layout :title="$enquiry->reference">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $enquiry->title() }}</h1>
            <p class="ix-lede">{{ $enquiry->reference }} · {{ $enquiry->departmentLabel() }} · <strong>{{ $enquiry->statusLabel() }}</strong></p>
        </div>
        <a class="ix-btn" href="{{ route('support.index') }}">All your enquiries</a>
    </div>

    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    <section class="ix-thread" aria-label="Conversation">
        <article class="ix-thread__msg ix-thread__msg--you">
            <header><strong>You</strong> <time datetime="{{ $enquiry->created_at->toIso8601String() }}">{{ $enquiry->created_at->timezone(config('app.display_timezone'))->format('j M Y, H:i') }}</time></header>
            <p>{!! nl2br(e($enquiry->message)) !!}</p>
            @foreach ($enquiry->attachments->whereNull('support_message_id') as $f)
                <p><a href="{{ route('support.attachment', [$enquiry, $f]) }}">{{ $f->original_name }}</a> <span class="ix-hint">{{ number_format($f->size / 1024, 0) }} KB</span></p>
            @endforeach
        </article>
        @foreach ($thread as $m)
            <article class="ix-thread__msg {{ $m->author_kind === 'staff' ? 'ix-thread__msg--staff' : 'ix-thread__msg--you' }}">
                <header><strong>{{ $m->author_kind === 'staff' ? 'InfoDot' : 'You' }}</strong> <time datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->timezone(config('app.display_timezone'))->format('j M Y, H:i') }}</time></header>
                <p>{!! nl2br(e($m->body)) !!}</p>
                @foreach ($m->attachments as $f)
                    <p><a href="{{ route('support.attachment', [$enquiry, $f]) }}">{{ $f->original_name }}</a> <span class="ix-hint">{{ number_format($f->size / 1024, 0) }} KB</span></p>
                @endforeach
            </article>
        @endforeach
    </section>

    @if ($enquiry->isOpenForReplies())
        <form class="ix-form ix-thread__reply" method="post" action="{{ route('support.reply', $enquiry) }}" enctype="multipart/form-data">
            @csrf
            <div class="ix-field">
                <label class="ix-label" for="reply-body">Your reply</label>
                <textarea class="ix-textarea" id="reply-body" name="body" rows="5" required maxlength="5000">{{ old('body') }}</textarea>
                <p class="ix-hint">Please do not write passwords or other secrets.</p>
            </div>
            <div class="ix-field">
                <label class="ix-label" for="reply-files">Attach a file <span class="ix-hint">optional</span></label>
                <input class="ix-input" id="reply-files" name="attachments[]" type="file" multiple accept=".png,.jpg,.jpeg,.webp,.pdf,.txt">
                <p class="ix-hint">Up to {{ $maxFiles }} files of 5 MB: PNG, JPG, WebP, PDF or plain text.</p>
            </div>
            <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Send reply</button></div>
        </form>
    @else
        <p class="ix-hint">This enquiry is closed. To carry on, <a href="{{ route('contact') }}">send a new message</a> and mention {{ $enquiry->reference }}.</p>
    @endif
</x-app-layout>
