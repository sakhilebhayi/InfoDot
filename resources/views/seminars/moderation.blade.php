<x-app-layout>
    @php($flash = session('seminar_notice'))
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Seminar reports</h1>
            <p class="ix-lede">Reports from signed-in people about seminars. Removing a seminar cancels it, tells everyone who registered, refunds anyone who paid in full, and tells the host why. The host is never told who reported.</p>
        </div>
    </div>
    @if ($flash)<p class="ix-pts__muted" role="status">{{ $flash }}</p>@endif
    @error('reason')<p class="ix-error" role="alert">{{ $message }}</p>@enderror
    @error('appeal')<p class="ix-error" role="alert">{{ $message }}</p>@enderror

    @if ($appeals->isNotEmpty())
        <h2 class="ix-label">Appeals against a removal</h2>
        @foreach ($appeals as $a)
            <section class="ix-u-mb-20">
                <p><a class="ix-u-underline" href="{{ route('seminars.show', $a->seminar) }}">{{ $a->seminar->title }}</a> <span class="ix-hint">starts {{ $a->seminar->starts_at->diffForHumans() }}</span></p>
                <p class="ix-hint">Removed for: {{ $a->seminar->removed_reason }}</p>
                <p class="ix-u-measure">{{ $a->message }}</p>
                <form method="POST" action="{{ route('moderation.seminars.appeal', $a) }}" class="ix-form ix-u-maxw-520">@csrf
                    <label class="ix-label" for="ap-{{ $a->id }}">Your decision and why (the host sees it)</label>
                    <input class="ix-input" id="ap-{{ $a->id }}" name="note" type="text" minlength="5" maxlength="500" required>
                    <div class="ix-u-flex ix-u-gap-8">
                        @if ($a->seminar->starts_at->isFuture())<button class="ix-btn" type="submit" name="decision" value="reinstate">Put it back on</button>@endif
                        <button class="ix-btn ix-btn--danger" type="submit" name="decision" value="deny">Deny the appeal</button>
                    </div>
                    @if (! $a->seminar->starts_at->isFuture())<p class="ix-hint">It has started, so it can only be denied.</p>@endif
                </form>
            </section>
        @endforeach
    @endif

    @forelse ($reports as $seminarId => $rows)
        @php($seminar = $rows->first()->seminar)
        <section class="ix-u-mb-24">
            <h2 class="ix-label"><a class="ix-u-underline" href="{{ route('seminars.show', $seminar) }}">{{ $seminar->title }}</a> <span class="ix-hint">{{ $rows->count() }} {{ $rows->count() === 1 ? 'report' : 'reports' }} · {{ $seminar->status }}</span></h2>
            <ul class="ix-list">
                @foreach ($rows as $r)
                    <li class="ix-u-p-10-14">
                        @if ($r->about_name)<span class="ix-chip">About a person: {{ $r->about_name }}</span> @endif
                        <b>{{ \App\Models\SeminarReport::REASONS[$r->reason] ?? $r->reason }}</b>, reported by {{ $r->reporter->name }}@if ($r->detail): {{ $r->detail }}@endif
                        @if ($r->about_name)
                            @forelse ($registrants($seminar, $r->about_name) as $who)
                                <form class="ix-u-flex ix-u-gap-6 ix-u-mt-6" method="POST" action="{{ route('moderation.seminars.bar', [$seminar, $who->id]) }}">@csrf
                                    <input class="ix-input" name="note" type="text" minlength="5" maxlength="500" placeholder="Why {{ $who->name }} is barred from the room" aria-label="Reason for barring {{ $who->name }}" required>
                                    <button class="ix-btn ix-btn--sm ix-btn--danger" type="submit">Bar {{ $who->name }}</button>
                                </form>
                            @empty
                                <span class="ix-hint">No registered person matches that name.</span>
                            @endforelse
                        @endif
                        <form class="ix-u-flex ix-u-gap-6 ix-u-mt-6" method="POST" action="{{ route('moderation.seminars.dismiss', $r) }}">@csrf
                            <input class="ix-input" name="note" type="text" minlength="5" maxlength="500" placeholder="Why this report is dismissed" aria-label="Reason for dismissing this report" required>
                            <button class="ix-btn ix-btn--sm" type="submit">Dismiss</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            @if ($seminar->removed_at === null && $seminar->status !== 'cancelled')
                @include('seminars._remove-form', ['seminar' => $seminar, 'idPrefix' => 'mod'])
            @endif
        </section>
    @empty
        <section class="ix-empty"><h2>No open reports</h2><p>Nobody has reported a seminar.</p></section>
    @endforelse

    @if ($recent->isNotEmpty())
        <h2 class="ix-label">Recently decided</h2>
        <ul class="ix-list">
            @foreach ($recent as $r)
                <li class="ix-u-p-10-14">{{ $r->seminar->title }}, {{ $r->status }}@if ($r->resolution_note): {{ $r->resolution_note }}@endif <span class="ix-ref">{{ $r->resolved_at?->diffForHumans() }}</span></li>
            @endforeach
        </ul>
    @endif
</x-app-layout>
