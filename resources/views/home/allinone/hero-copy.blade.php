        <div class="lp-hero__inner" data-hero-inner>
            <h1 id="hero-title" class="lp-hero__title" data-hero>{{ $first ? 'Welcome back, '.$first.'.' : 'Your business, all in one place.' }}</h1>
            <p class="lp-hero__sub" data-hero>{{ $first ? 'What do you want to solve today?' : 'Knowledge, people and tools to start, manage and grow your business.' }}</p>

            <x-dot.search :page="true" id="lp-q" name="search" :action="route('solution_search_results')" label="Search practical business solutions"
                          placeholder="How do I register a business?" :data-examples="json_encode($examples)" :root-attributes="['data-hero' => '']" />

            <div class="hp-hero__actions" data-hero>
                @auth
                    <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary lp-btn">Ask a question</a>
                    <a href="{{ route('dashboard') }}" class="ix-btn lp-btn">Go to your Home</a>
                @else
                    <a href="{{ route('register') }}" class="ix-btn ix-btn--primary lp-btn">Join InfoDot</a>
                    <a href="#how-it-works" class="ix-btn lp-btn">See how it works</a>
                @endauth
            </div>
        </div>
