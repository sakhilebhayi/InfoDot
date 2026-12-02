<x-app-layout title="Share how you started">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Share how {{ $team->name }} started</h1>
            <p class="ix-lede">Help someone in another town start the same business. It is your choice, a reviewer reads it before it is published, and you can withdraw it at any time.</p>
        </div>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    @if ($why)
        <p class="ix-alert" role="note">{{ $why }}</p>
    @else
        @if ($model)<p><span class="ix-chip">{{ ['in_review' => 'Waiting for review', 'published' => 'Published', 'withdrawn' => 'Withdrawn'][$model->status] }}</span>@if ($model->status === 'published') <a href="{{ route('earn.model', $model->id) }}">See it</a>@endif</p>@endif
        <form class="ix-form ix-settings__body" method="post" action="{{ route('earn.share.submit', $team) }}">
            @csrf
            <section class="ix-settings__sec">
                <div class="ix-field"><label class="ix-label" for="headline">In one line</label><input class="ix-input" id="headline" name="headline" maxlength="160" value="{{ old('headline', $model?->headline) }}" placeholder="A home bakery selling to two school tuck shops" required></div>
                @foreach (\App\Models\BusinessModel::SECTIONS as $field => $label)
                    <div class="ix-field"><label class="ix-label" for="{{ $field }}">{{ $label }}{{ $field === 'lessons' ? ' (optional)' : '' }}</label><textarea class="ix-textarea" id="{{ $field }}" name="{{ $field }}" rows="4" maxlength="3000" @if ($field !== 'lessons') required @endif>{{ old($field, $model?->getAttribute($field)) }}</textarea></div>
                @endforeach
                <p class="ix-hint">Share only what you are happy for anyone to read. Do not name customers or staff, or include account numbers.</p>
                <x-form.checkbox name="consent" label="I want to publish this, and the figures are our own" />
                <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Send for review</button></div>
            </section>
        </form>
        @if ($model && $model->status !== 'withdrawn')
            <form method="post" action="{{ route('earn.share.withdraw', $team) }}" data-confirm="Withdraw your model? It stops being shown." data-confirm-label="Withdraw">@csrf<button class="ix-btn ix-btn--ghost ix-btn--sm" type="submit">Withdraw it</button></form>
        @endif
    @endif
</x-app-layout>
