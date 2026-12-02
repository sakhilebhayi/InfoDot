<x-app-layout title="Business models review">
    <div class="ix-pagehead"><div><h1 class="ix-h1">Business models review</h1><p class="ix-lede">Check that nothing names customers or staff, figures are labelled as the business's own, and nothing promises income.</p></div></div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @forelse ($waiting as $m)
        <article class="ix-gig__applicant">
            <h3>{{ $m->headline }}</h3>
            <p class="ix-hint">{{ $m->team?->name }}</p>
            @foreach (\App\Models\BusinessModel::SECTIONS as $field => $label)
                @if (filled($m->getAttribute($field)))<p><b>{{ $label }}:</b> {{ $m->getAttribute($field) }}</p>@endif
            @endforeach
            <form method="post" action="{{ route('earn.models.publish', $m->id) }}">@csrf<button class="ix-btn ix-btn--primary ix-btn--sm" type="submit">Publish</button></form>
        </article>
    @empty
        <p>Nothing waiting.</p>
    @endforelse
</x-app-layout>
