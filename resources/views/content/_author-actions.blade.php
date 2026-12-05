{{-- Edit, withdraw and bring back, for the author only. $item is a question, answer or solution; $kind names it. InfoDot (moderators) has the last say: when a rule stops the author, the reason shows instead of the button. --}}
@php
    $author = auth()->user();
    $content = app(\App\Services\Knowledge\AuthorContent::class);
    $mine = $author !== null && $item->user_id === $author->id;
    $canEdit = $mine && $content->refusal($item, $author, 'edit') === null;
    $canWithdraw = $mine && $content->refusal($item, $author, 'withdraw') === null;
    $canReinstate = $mine && $content->refusal($item, $author, 'reinstate') === null;
    $stopped = $mine && ! $item->isHidden() && ! $canEdit && ! $canWithdraw && ! $canReinstate ? ($content->refusal($item, $author, 'edit') ?? $content->refusal($item, $author, 'withdraw')) : null;
    $isStaff = $author !== null && $author->isModerator();
@endphp
@if (session('content-status') && ($statusFor ?? true))
    <p class="ix-answers__status" role="status">{{ session('content-status') }}</p>
@endif
@if (session('content-error') && ($statusFor ?? true))
    <p class="ix-error" role="alert">{{ session('content-error') }}</p>
@endif
@if ($item->isWithdrawn())
    <aside class="ix-hidden" aria-label="Withdrawn by its author">
        <p class="ix-hidden__title"><span class="material-symbols-rounded" aria-hidden="true">visibility_off</span> Withdrawn by its author</p>
        <p class="ix-hidden__meta">{{ $item->withdrawn_at->format('j M Y') }}. Only the author and moderators can see it.</p>
    </aside>
@endif
@if ($item->edited_at)
    <p class="ix-hint" data-edited>Edited {{ $item->edited_at->diffForHumans() }}.</p>
@endif
@if ($canEdit || $canWithdraw || $canReinstate)
    <p class="ix-actions" data-author-actions>
        @if ($canEdit)<a class="ix-btn ix-btn--ghost" href="{{ route('content.edit', ['kind' => $kind, 'id' => $item->id]) }}">Edit</a>@endif
        @if ($canWithdraw)
            <form method="POST" action="{{ route('content.withdraw', ['kind' => $kind, 'id' => $item->id]) }}" class="ix-inline" data-confirm="Withdraw this? Only you and moderators will see it. You can bring it back later." data-confirm-label="Withdraw">
                @csrf
                <button type="submit" class="ix-btn ix-btn--ghost">Withdraw</button>
            </form>
        @endif
        @if ($canReinstate)
            <form method="POST" action="{{ route('content.reinstate', ['kind' => $kind, 'id' => $item->id]) }}" class="ix-inline">
                @csrf
                <button type="submit" class="ix-btn">Bring it back</button>
            </form>
        @endif
    </p>
@elseif ($stopped)
    <p class="ix-hint" data-author-stopped>{{ $stopped }}</p>
@endif
@if ($isStaff)
    @php($history = app(\App\Services\Knowledge\AuthorContent::class)->history($item))
    @if ($history->isNotEmpty())
        <details class="ix-hint" data-change-history>
            <summary>Author changes ({{ $history->count() }})</summary>
            <ul>
                @foreach ($history as $change)
                    <li>{{ ucfirst($change->action) }} {{ $change->created_at->format('j M Y H:i') }}.
                        @foreach ((array) $change->before as $field => $was)
                            <br><strong>{{ $field }} was:</strong> {{ \Illuminate\Support\Str::limit((string) $was, 400) }}
                        @endforeach
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
@endif
