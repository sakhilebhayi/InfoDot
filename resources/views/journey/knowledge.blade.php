<x-app-layout title="Business knowledge">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Business knowledge</h1>
            <p class="ix-lede">Practical guides from InfoDot and from other businesses, in the order that suits where you are. This is general information, not professional advice.</p>
        </div>
    </div>

    @if ($saved->isNotEmpty())
        <section class="ix-panel ix-vgap" aria-labelledby="saved-h" data-saved>
            <div class="ix-panel__body">
                <h2 class="ix-h2" id="saved-h">Your saved solutions</h2>
                <p class="ix-hint">Only you can see this list.</p>
                <ul class="ix-list">
                    @foreach ($saved as $row)
                        <li @class(['is-done' => $row->status === 'done'])>
                            <a href="{{ route('solutions.view', $row->solution->id) }}">{{ $row->solution->solution_title }}</a>
                            <form method="POST" action="{{ route('solutions.save.done', $row->solution->id) }}" class="ix-inline">
                                @csrf
                                <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">{{ $row->status === 'done' ? 'Done: move back' : 'Mark as done' }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    <section aria-labelledby="cats-h" data-categories>
        <h2 class="ix-h2" id="cats-h">Where to read</h2>
        <ul class="ix-list">
            @foreach ($categories as $c)
                <li data-category="{{ $c['slug'] }}">
                    <a href="{{ route('topics.show', $c['topic']) }}"><strong>{{ $c['name'] }}</strong></a>
                    <span class="ix-hint">{{ $c['about'] }}
                        @if ($c['solutions'] > 0) {{ $c['solutions'] }} {{ \Illuminate\Support\Str::plural('solution', $c['solutions']) }}. @else No solutions here yet. <a href="{{ route('seek') }}">Ask a question</a> and the community can answer. @endif
                        @if ($c['why']) <em>{{ $c['why'] }}.</em> @endif
                    </span>
                </li>
            @endforeach
        </ul>
        <p class="ix-hint">Not seeing what fits? <a href="{{ route('journey.discovery') }}">Update your answers</a>.</p>
    </section>
</x-app-layout>
