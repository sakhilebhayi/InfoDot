@php
    $icons = ['what_they_sell' => 'storefront', 'startup_costs' => 'payments', 'where_they_buy' => 'location_on', 'first_month' => 'flag', 'lessons' => 'lightbulb'];
    $parts = collect(\App\Models\BusinessModel::SECTIONS)->filter(fn ($heading, $field) => filled($model->getAttribute($field)));
    $packsOpen = app(\App\Services\Earn\EarnFeatures::class)->available(\App\Services\Earn\EarnFeatures::PACKS);
@endphp
<x-app-layout :title="$model->headline">
    <header class="ix-yard ix-yard--pack ix-yard--models">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('earn.models') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All shared businesses</a></p>
            <h1 class="ix-yard__h">{{ $model->headline }}</h1>
            <p class="ix-lede">Shared by <a href="{{ route('business.show', $model->team) }}"><b>{{ $model->team->name }}</b></a>, a verified business, so you can start the same where you live.</p>
        </div>
        <div class="ix-yard__go">
            @if ($parts->isNotEmpty())<a class="ix-btn ix-btn--primary" href="#{{ $parts->keys()->first() }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span>Read how they started</a>@endif
            @if (! $copied)<a class="ix-btn" href="#start"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Start one like this</a>@endif
        </div>
    </header>
    <dl class="ix-packfacts">
        <div><dt>Shared by</dt><dd>{{ $model->team->name }}</dd></div>
        <div class="is-free"><dt>Business</dt><dd>Verified</dd></div>
        @if ($model->reviewed_at)<div><dt>Reviewed</dt><dd>{{ $model->reviewed_at->format('j M Y') }}</dd></div>@endif
        @if ($model->copies_count > 0)<div><dt>Started one like it</dt><dd><b>{{ $model->copies_count }}</b> {{ $model->copies_count === 1 ? 'person' : 'people' }}</dd></div>@endif
    </dl>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif

    <div class="ix-story">
        @foreach ($parts as $field => $heading)
            <section class="ix-chap" id="{{ $field }}" aria-labelledby="{{ $field }}-h">
                <h2 class="ix-chap__h" id="{{ $field }}-h"><span class="material-symbols-rounded" aria-hidden="true">{{ $icons[$field] ?? 'description' }}</span>{{ $heading }}</h2>
                <p class="ix-story__text">{{ $model->getAttribute($field) }}</p>
            </section>
        @endforeach
        <p class="ix-hint">These are {{ $model->team->name }}'s own figures, as they reported them. Your costs and income will differ.</p>
    </div>

    <section class="ix-join" id="start" aria-labelledby="start-h">
        <div class="ix-join__say">
            <h2 class="ix-join__h" id="start-h">{{ $copied ? 'You are starting one like it' : 'Start one like this' }}</h2>
            <p>{{ $model->team->name }} published this so others can copy it. Credit them when you tell your story.</p>
        </div>
        @if ($copied)
            <div class="ix-join__form">
                <p>Noted on your account.@if ($packsOpen) A business pack close to this one gives you the steps, prices and scripts.@endif</p>
                @if ($packsOpen)<a class="ix-btn" href="{{ route('earn.packs') }}"><span class="material-symbols-rounded" aria-hidden="true">grid_view</span>See the business packs</a>@endif
            </div>
        @else
            @auth
                <form class="ix-join__form" method="post" action="{{ route('earn.model.copy', $model->id) }}">
                    @csrf
                    <div class="ix-field ix-join__field"><label class="ix-label" for="town">Your town (optional)</label><input class="ix-input" id="town" name="town" maxlength="80" autocomplete="address-level2"></div>
                    <button class="ix-btn ix-btn--primary" type="submit"><span class="material-symbols-rounded" aria-hidden="true">flag</span>I want to start one like this</button>
                </form>
            @else
                <div class="ix-join__form">
                    <p>Sign in to say you are starting one like it.</p>
                    <div class="ix-join__btns">
                        <a class="ix-btn ix-btn--primary" href="{{ route('login') }}">Sign in</a>
                        <a class="ix-btn" href="{{ route('register') }}">Create an account</a>
                    </div>
                </div>
            @endauth
        @endif
    </section>
</x-app-layout>
