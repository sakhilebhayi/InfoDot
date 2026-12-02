<x-app-layout :title="'Review: '.$pack->title">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $pack->title }}</h1>
            <div class="ix-meta"><span>Version {{ $pack->version }}</span><span>{{ ['in_review' => 'Waiting for review', 'published' => 'Published', 'withdrawn' => 'Withdrawn'][$pack->status] ?? $pack->status }}</span></div>
        </div>
        <a class="ix-btn ix-btn--ghost" href="{{ route('earn.review') }}">Back to the queue</a>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    <form class="ix-form ix-settings__body" method="post" action="{{ route('earn.review.update', $pack) }}">
        @csrf
        <section class="ix-settings__sec">
            <div class="ix-field"><label class="ix-label" for="title">Title</label><input class="ix-input" id="title" name="title" maxlength="120" value="{{ old('title', $pack->title) }}" required></div>
            <div class="ix-field"><label class="ix-label" for="offer">The offer in one sentence</label><textarea class="ix-textarea" id="offer" name="offer" rows="2" maxlength="400" required>{{ old('offer', $pack->offer) }}</textarea></div>
            @foreach (\App\Models\BusinessPack::SECTIONS as $field => $heading)
                <div class="ix-field"><label class="ix-label" for="{{ $field }}">{{ $heading }}</label><textarea class="ix-textarea" id="{{ $field }}" name="{{ $field }}" rows="5" maxlength="5000" @required(! in_array($field, ['steps', 'sources'], true))>{{ old($field, $pack->getAttribute($field)) }}</textarea><p class="ix-hint">One point per line.</p></div>
            @endforeach
            <div class="ix-actions"><button class="ix-btn" type="submit">Save changes</button></div>
            <p class="ix-hint">Saving a change to a published pack takes it back to review until it is published again.</p>
        </section>
    </form>

    <div class="ix-settings__body">
        <section class="ix-settings__sec" aria-labelledby="decide-h">
            <h2 id="decide-h">Decide</h2>
            @if ($pack->status !== 'published')
                <form class="ix-form" method="post" action="{{ route('earn.review.publish', $pack) }}">@csrf
                    <div class="ix-field"><label class="ix-label" for="note">Review note (optional)</label><input class="ix-input" id="note" name="note" maxlength="1000"></div>
                    <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Publish this pack</button></div>
                </form>
            @endif
            @if ($pack->status !== 'withdrawn')
                <form class="ix-form" method="post" action="{{ route('earn.review.withdraw', $pack) }}">@csrf
                    <div class="ix-field"><label class="ix-label" for="wnote">Why withdraw it</label><input class="ix-input" id="wnote" name="note" maxlength="1000" required></div>
                    <div class="ix-actions"><button class="ix-btn ix-btn--danger ix-btn--sm" type="submit">Withdraw</button></div>
                </form>
            @endif
        </section>
    </div>
</x-app-layout>
