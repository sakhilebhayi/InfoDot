<x-app-layout title="My gigs">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">My gigs</h1>
            <p class="ix-lede">Gigs you are doing, gigs you applied for and gigs your businesses posted. Only you can see this page.</p>
        </div>
        <a class="ix-btn" href="{{ route('gigs.index') }}">Find a gig</a>
    </div>

    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if (! $profile)
        <p class="ix-alert" role="note">To apply for gigs, <a href="{{ route('gigs.earner') }}">confirm your age and accept the gig terms</a>.</p>
    @elseif (! $profile->canBePaid())
        <p class="ix-alert" role="note">Add <a href="{{ route('gigs.payout') }}">the bank account you are paid into</a> before you hand in any work.</p>
    @endif

    @foreach ([['Doing', $doing, 'You are not doing any gigs yet.'], ['Posted by your businesses', $posted, null]] as [$heading, $rows, $empty])
        @continue($empty === null && $rows->isEmpty() && $postable->isEmpty())
        <section class="ix-panel ix-panel--clip" aria-labelledby="mine-{{ $loop->index }}">
            <div class="ix-panel__body ix-gig__sechead">
                <h2 class="ix-h2" id="mine-{{ $loop->index }}">{{ $heading }}</h2>
                @if ($empty === null)
                    @foreach ($postable as $team)<a class="ix-btn ix-btn--sm" href="{{ route('gigs.create', $team) }}">Post a gig for {{ $team->name }}</a>@endforeach
                @endif
            </div>
            @if ($rows->isEmpty())
                <div class="ix-panel__body"><p>{{ $empty ?? 'Nothing posted yet.' }}</p></div>
            @else
                <div class="ix-tablewrap">
                    <table class="ix-table">
                        <thead><tr><th scope="col">Gig</th><th scope="col">Business</th><th scope="col" class="num">Price</th><th scope="col">Status</th>@if ($empty === null)<th scope="col" class="num">New applications</th>@endif</tr></thead>
                        <tbody>
                            @foreach ($rows as $gig)
                                <tr>
                                    <td class="title" data-label="Gig"><a class="title" href="{{ route('gigs.show', $gig) }}">{{ $gig->title }}</a></td>
                                    <td data-label="Business">{{ $gig->team?->name }}</td>
                                    <td class="num" data-label="Price">{{ \App\Models\Gig::money($gig->price_cents) }}</td>
                                    <td data-label="Status">@include('gigs._status')</td>
                                    @if ($empty === null)<td class="num" data-label="New applications">{{ $gig->applications_count }}</td>@endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endforeach

    @if ($applied->isNotEmpty())
        <section class="ix-panel ix-panel--clip" aria-labelledby="applied-h">
            <div class="ix-panel__body"><h2 class="ix-h2" id="applied-h">Applied for</h2></div>
            <div class="ix-tablewrap">
                <table class="ix-table">
                    <thead><tr><th scope="col">Gig</th><th scope="col">Business</th><th scope="col">Your application</th></tr></thead>
                    <tbody>
                        @foreach ($applied as $a)
                            <tr>
                                <td class="title" data-label="Gig">@if ($a->gig?->status === 'open')<a class="title" href="{{ route('gigs.show', $a->gig) }}">{{ $a->gig->title }}</a>@else{{ $a->gig?->title }}@endif</td>
                                <td data-label="Business">{{ $a->gig?->team?->name }}</td>
                                <td data-label="Your application">{{ $a->status === 'pending' ? 'Waiting for the business' : 'Someone else was chosen' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <p class="ix-hint"><a href="{{ route('gigs.export') }}">Download everything the gig board holds about you</a>.</p>
</x-app-layout>
