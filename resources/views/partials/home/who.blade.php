<section class="hs-who" id="for" aria-labelledby="who-title" data-hp-reach="who">
    <h2 id="who-title" data-reveal>Is this for a business like mine?</h2>
    <figure class="hs-who__photo" data-reveal>
        <picture>
            <source type="image/webp" srcset="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/houtbay-street-800.webp') }}">
            <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/pages/houtbay-street-800.jpg') }}" width="800" height="530" alt="A street of small businesses at Hout Bay harbour, with the mountain behind" loading="lazy" decoding="async">
        </picture>
    </figure>
    <ul class="hs-who__list" role="list">
        <li data-reveal><a href="{{ $ideaFinder ? route('earn.finder') : route('solution_search_results', ['topic' => 'starting-a-business']) }}"><strong>Still an idea</strong><span class="hs-who__text">Read the first steps.@if ($ideaFinder) If you haven't settled on an idea, try the idea finder.@endif</span><x-ix.arrow /></a></li>
        <li data-reveal><a href="{{ route('solution_search_results') }}"><strong>Just you</strong><span class="hs-who__text">Ask questions and use the tools on your own. A company here can be one person.</span><x-ix.arrow /></a></li>
        <li data-reveal><a href="{{ $tools }}"><strong>A small team</strong><span class="hs-who__text">Invite the people you work with and keep the work in one place.</span><x-ix.arrow /></a></li>
        <li data-reveal><a href="{{ $tools }}"><strong>Established</strong><span class="hs-who__text">Move the parts still running on spreadsheets, one at a time.</span><x-ix.arrow /></a></li>
    </ul>
</section>
