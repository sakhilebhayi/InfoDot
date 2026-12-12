<section class="hs-who hs-try" aria-labelledby="try-title" data-hp-reach="try">
    <h2 id="try-title" data-reveal>Try it before you join.</h2>
    <ul class="hs-who__list" role="list">
        @if ($ideaFinder)
            <li data-reveal><a href="{{ route('earn.finder') }}"><strong>Find a business idea that fits you</strong><span class="hs-who__text">Six questions about your skills, time and budget. No account needed.</span><x-ix.arrow /></a></li>
        @endif
        <li data-reveal><a href="{{ route('solution_search_results') }}"><strong>Search the answers</strong><span class="hs-who__text">Type the thing you're stuck on and see what's already written down.</span><x-ix.arrow /></a></li>
        <li data-reveal><a href="{{ route('businesses.index') }}"><strong>Browse the Business Network</strong><span class="hs-who__text">See who's already here, and what your own business profile would look like.</span><x-ix.arrow /></a></li>
    </ul>
</section>
