@php
    // The form speaks to the owner; the published story speaks about them (BusinessModel::SECTIONS).
    $parts = [
        'what_they_sell' => ['What you sell', 'The products or services, who buys them and how often. At least a full sentence.'],
        'startup_costs' => ['What it cost to start', 'What you bought and roughly what each thing cost. Round figures are fine.'],
        'where_they_buy' => ['Where you buy', 'The kind of supplier you use and how you pay them.'],
        'first_month' => ['Your first month', 'Sales and costs as you counted them. It is shown as you reported it.'],
        'lessons' => ['What you would do differently', 'Optional. One or two things you would change if you started again.'],
    ];
    $states = ['in_review' => 'Waiting for review', 'published' => 'Published', 'withdrawn' => 'Withdrawn'];
    $status = $model?->status;
@endphp
<x-app-layout title="Share how you started">
    <header class="ix-yard ix-yard--pack ix-yard--models">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn.models') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All shared businesses</a></p>
            <h1 class="ix-yard__h">Share how {{ $team->name }} started</h1>
            <p class="ix-lede">Help someone in another town start the same business. It is your choice, a reviewer reads it before it is published, and you can withdraw it at any time.</p>
        </div>
        @if (! $why)
            <div class="ix-yard__go">
                <a class="ix-btn ix-btn--primary" href="#headline-q"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span>{{ $model ? 'Change what you shared' : 'Start with one line' }}</a>
                @if ($status === 'published')<a class="ix-btn" href="{{ route('earn.model', $model->id) }}"><span class="material-symbols-rounded" aria-hidden="true">visibility</span>See it as others do</a>@endif
            </div>
        @endif
    </header>

    @if ($why)
        <div class="ix-yardempty ix-yardempty--models" role="note"><p><b>{{ $why }}</b></p></div>
    @else
        <dl class="ix-packfacts">
            <div @class(['is-free' => $status === 'published'])><dt>Status</dt><dd>{{ $states[$status ?? ''] ?? 'Not sent yet' }}</dd></div>
            <div><dt>To fill in</dt><dd><b>6</b> short answers</dd></div>
            <div><dt>Before it shows</dt><dd>A reviewer reads it</dd></div>
            <div><dt>Withdraw</dt><dd>At any time</dd></div>
        </dl>
        @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
        @error('model')<p class="ix-error" role="alert">{{ $message }}</p>@enderror

        <form class="ix-finder ix-shareform" method="post" action="{{ route('earn.share.submit', $team) }}">
            @csrf
            <div class="ix-fq" id="headline-q">
                <label class="ix-fq__q" for="headline"><span class="ix-fq__no" aria-hidden="true">01</span>Your business in one line</label>
                <p class="ix-fq__hint" id="headline-hint">This is the title people see first.</p>
                <input class="ix-input" id="headline" name="headline" maxlength="160" value="{{ old('headline', $model?->headline) }}" placeholder="A home bakery selling to two school tuck shops" aria-describedby="headline-hint" @error('headline') aria-invalid="true" @enderror required>
                @error('headline')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
            </div>
            @foreach ($parts as $field => [$label, $hint])
                <div class="ix-fq">
                    <label class="ix-fq__q" for="{{ $field }}"><span class="ix-fq__no" aria-hidden="true">{{ str_pad((string) ($loop->iteration + 1), 2, '0', STR_PAD_LEFT) }}</span>{{ $label }}</label>
                    <p class="ix-fq__hint" id="{{ $field }}-hint">{{ $hint }}</p>
                    <textarea class="ix-textarea" id="{{ $field }}" name="{{ $field }}" rows="4" maxlength="3000" aria-describedby="{{ $field }}-hint" @error($field) aria-invalid="true" @enderror @if ($field !== 'lessons') required @endif>{{ old($field, $model?->getAttribute($field)) }}</textarea>
                    @error($field)<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach

            <div class="ix-join ix-join--send">
                <div class="ix-join__say">
                    <h2 class="ix-join__h">Send it for review</h2>
                    <p>Share only what you are happy for anyone to read. Do not name customers or staff, or include account numbers.@if ($status === 'published') Sending a change takes it off the page until a reviewer has read it again.@endif</p>
                </div>
                <div class="ix-join__form">
                    <x-form.checkbox name="consent" label="I want to publish this, and the figures are our own" />
                    @error('consent')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
                    <button class="ix-btn ix-btn--primary" type="submit"><span class="material-symbols-rounded" aria-hidden="true">send</span>Send for review</button>
                </div>
            </div>
        </form>

        @if ($model && $status !== 'withdrawn')
            <section class="ix-packnext" aria-labelledby="withdraw-h">
                <div>
                    <h2 class="ix-packnext__h" id="withdraw-h">Changed your mind?</h2>
                    <p class="ix-packnext__p">Withdrawing stops it being shown. Your answers stay here so you can send them again later.</p>
                </div>
                <form class="ix-packnext__go" method="post" action="{{ route('earn.share.withdraw', $team) }}" data-confirm="Withdraw your model? It stops being shown." data-confirm-label="Withdraw">@csrf<button class="ix-btn" type="submit">Withdraw it</button></form>
            </section>
        @endif
    @endif
</x-app-layout>
