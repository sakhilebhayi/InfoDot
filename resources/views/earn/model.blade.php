<x-app-layout :title="$model->headline">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $model->headline }}</h1>
            <div class="ix-meta"><span>Shared by <a href="{{ route('business.show', $model->team) }}"><b>{{ $model->team->name }}</b></a>, a verified business</span><span>Reviewed {{ $model->reviewed_at?->format('j M Y') }}</span></div>
        </div>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    <div class="ix-prose--ledger ix-earn__pack">
        @foreach (\App\Models\BusinessModel::SECTIONS as $field => $heading)
            @continue(blank($model->getAttribute($field)))
            <h2>{{ $heading }}</h2>
            <div><p style="white-space: pre-line">{{ $model->getAttribute($field) }}</p></div>
        @endforeach
    </div>
    <p class="ix-hint">These are {{ $model->team->name }}'s own figures, as they reported them. Your costs and income will differ.</p>
    @auth
        @if ($copied)
            <p><span class="ix-chip ix-chip--done">You are starting one like it</span></p>
        @else
            <form class="ix-form ix-gigs__filter" method="post" action="{{ route('earn.model.copy', $model->id) }}">
                @csrf
                <label class="ix-label" for="town">Your town (optional)</label>
                <input class="ix-input" id="town" name="town" maxlength="80">
                <button class="ix-btn ix-btn--primary" type="submit">I want to start one like this</button>
            </form>
            <p class="ix-hint">{{ $model->team->name }} published this so others can copy it. Credit them when you tell your story.</p>
        @endif
    @endauth
</x-app-layout>
