        <div class="lp-hero__inner" data-hero-inner>
            <h1 id="hero-title" class="lp-hero__title" data-hero>{{ $first ? 'Welcome back, '.$first.'.' : 'A better, more connected way to build your business.' }}</h1>
            @if ($first)
                <p class="lp-hero__sub" data-hero>What do you want to solve today?</p>
            @else
                {{-- R-73: the promise, then the dream it is for (the owner's wording). --}}
                <p class="lp-hero__sub hd__dream" data-hero>Give the business you've been dreaming about a place to grow, and get more of it right the first time.</p>
                {{-- R-75 (owner, 2026-11-27): the first screen says plainly what InfoDot is. --}}
                <p class="lp-hero__what" data-hero>InfoDot: business answers, connected tools and the Business Network.</p>
            @endif

            <x-dot.search :page="true" id="lp-q" name="search" :action="route('solution_search_results')" label="Search practical business solutions"
                          placeholder="How do I register a business?" :data-examples="json_encode($examples)" :root-attributes="['data-hero' => '']" />

            <div class="hp-hero__actions" data-hero>
                @auth
                    <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary lp-btn">Ask a question</a>
                    <a href="{{ route('dashboard') }}" class="ix-btn lp-btn">Go to your Home</a>
                @else
                    <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn ix-btn--primary lp-btn">Join InfoDot</a>
                    <a href="#ecosystem" class="ix-btn lp-btn">Explore the ecosystem</a>
                @endauth
            </div>
        </div>
