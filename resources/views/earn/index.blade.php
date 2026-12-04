<x-app-layout title="Earn">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Earn without a business idea</h1>
            <p class="ix-lede">Ways to make a first income with what you already have. Taking part is free; what you earn depends on the work you do.</p>
        </div>
    </div>
    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif

    <ol class="ix-earn__paths" role="list">
        @if (in_array('idea_finder', $open, true))
            <li><a href="{{ route('earn.finder') }}"><strong>Find an idea that fits you</strong><span>Two minutes of questions about your skills, time and budget, and three to five small businesses that fit.</span></a></li>
        @endif
        @if (in_array('business_packs', $open, true))
            <li><a href="{{ route('earn.packs') }}"><strong>Pick a ready-made business</strong><span>Reviewed guides with what to charge, a first-customer script, templates, and the legal and tax basics.</span></a></li>
        @endif
        @if (in_array('gigs', $open, true))
            <li><a href="{{ route('gigs.index') }}"><strong>Do a paid gig</strong><span>Small tasks from verified businesses. The business pays first; the money is held until it accepts your work.</span></a></li>
        @endif
        @if (app(\App\Services\Earn\EarnFeatures::class)->available('sell_what_you_know'))
            <li><a href="{{ route('earn.sell') }}"><strong>Sell what you know</strong><span>Turn helpful answers into seminars and lessons, one step at a time.</span></a></li>
        @endif
        @if (app(\App\Services\Earn\EarnFeatures::class)->available('partners'))
            <li><a href="{{ route('earn.partners') }}"><strong>Become a Dot partner</strong><span>Help local businesses get set up on InfoDot and earn a share of their paid licences.</span></a></li>
        @endif
        @if (app(\App\Services\Earn\EarnFeatures::class)->available('copy_a_business'))
            <li><a href="{{ route('earn.models') }}"><strong>Copy a business that works</strong><span>How verified businesses started, shared by choice, so you can start the same where you live.</span></a></li>
        @endif
        @if (app(\App\Services\Earn\EarnFeatures::class)->available('first_income_challenge'))
            <li><a href="{{ route('earn.challenge') }}"><strong>Take the 30-day challenge</strong><span>One small task a day, from choosing an idea to your first paid job.</span></a></li>
        @endif
    </ol>

    @if ($saved->isNotEmpty())
        <section class="ix-panel ix-panel--clip" aria-labelledby="saved-h">
            <div class="ix-panel__body"><h2 class="ix-h2" id="saved-h">Your saved ideas</h2><p class="ix-hint">Only you can see these.</p></div>
            <div class="ix-tablewrap">
                <table class="ix-table">
                    <thead><tr><th scope="col">Saved</th><th scope="col">Ideas</th><th scope="col"></th></tr></thead>
                    <tbody>
                        @foreach ($saved as $result)
                            <tr>
                                <td data-label="Saved"><time datetime="{{ $result->created_at->toIso8601String() }}">{{ $result->created_at->format('j M Y') }}</time></td>
                                <td data-label="Ideas">
                                    @foreach ($result->pack_slugs as $slug)
                                        @php($p = $packs->firstWhere('slug', $slug))
                                        @if ($p)<a href="{{ route('earn.pack', $p) }}">{{ $p->title }}</a>@if (! $loop->last), @endif @endif
                                    @endforeach
                                </td>
                                <td><form method="post" action="{{ route('earn.forget', $result->id) }}">@csrf<button class="ix-btn ix-btn--ghost ix-btn--sm" type="submit">Delete</button></form></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <p class="ix-hint">Nothing here promises income, work or customers. Never pay anyone to "start" a business or join a scheme found through InfoDot; report it instead.@auth <a href="{{ route('earn.export') }}">Download your Earn data</a>.@endauth</p>
</x-app-layout>
