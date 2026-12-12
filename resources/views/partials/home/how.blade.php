<section class="hs-how" id="how" aria-labelledby="how-title" data-hp-reach="how">
    <div class="hs-how__inner">
        <h2 id="how-title" class="hs-how__title" data-reveal>How InfoDot works</h2>

        <div class="hs-how__row hs-how__row--do" data-reveal>
            <div class="hs-how__head"><span class="hs-how__n" aria-hidden="true">01</span><h3>When you know what to do, InfoDot helps you do it.</h3></div>
            <div class="hs-how__body">
                <p>Choose from {{ $templateCount > 0 ? $templateCount.' ' : '' }}ready-to-use business process templates, grouped by where your business is: starting, managing or growing. Adopt one and it becomes your own process, with clear steps and someone responsible for each.</p>
                @if ($templates->isNotEmpty())
                    <div class="hs-how__ex">
                        <p class="hs-how__label">From the template library</p>
                        <ul class="hs-how__list" role="list">
                            @foreach ($templates as $title)
                                <li>{{ $title }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <a class="hp-textlink" href="{{ route('process-library') }}">See the process templates</a>
            </div>
        </div>

        <div class="hs-how__row hs-how__row--ask" data-reveal>
            <div class="hs-how__head"><span class="hs-how__n" aria-hidden="true">02</span><h3>Every business owner has questions the books don't answer.</h3></div>
            <div class="hs-how__body">
                <p>How to register, how to hire your first employee, how to get paid on time. On InfoDot you ask those questions and get answers from other business owners who have dealt with the same thing. Our library holds practical solutions, each checked against its source.</p>
                @if ($library->isNotEmpty())
                    <div class="hs-how__ex">
                        <p class="hs-how__label">From the library</p>
                        <ul class="hs-how__list" role="list">
                            @foreach ($library as $entry)
                                <li><a href="{{ route('solutions.view', $entry->id) }}">{{ \Illuminate\Support\Str::before($entry->solution_title, ': ') }}</a></li>
                            @endforeach
                        </ul>
                        @guest
                            {{-- R-72 (F-05): a visitor is told before following a link that reading asks them to sign in. --}}
                            <p class="hs-how__note">Reading one asks you to sign in first.</p>
                        @endguest
                    </div>
                @endif
                {{-- The homepage is its own search (R-52): the header search is left off this page, so the field lives here. --}}
                <form class="lp-search" action="{{ route('solution_search_results') }}" method="GET" role="search">
                    <label for="lp-q" class="ix-sr">Search practical business solutions</label>
                    <span class="material-symbols-rounded lp-search__icon" aria-hidden="true">search</span>
                    <input id="lp-q" class="lp-search__input" type="search" name="search" placeholder="How do I register a business?" autocomplete="off" data-examples="{{ json_encode($examples) }}">
                    <button type="submit" class="lp-search__go" aria-label="Search"><x-ix.arrow /></button>
                </form>
                <a class="hp-textlink" href="{{ route('solution_search_results') }}">Browse the questions</a>
            </div>
        </div>

        <div class="hs-how__row hs-how__row--work" data-reveal>
            <div class="hs-how__head"><span class="hs-how__n" aria-hidden="true">03</span><h3>The work happens where it belongs.</h3></div>
            <div class="hs-how__body">
                <p>The steps in your process connect to the Dot ecosystem platforms. A step can become a task for a colleague, an onboarding checklist in HR, or an invoice, expense claim or supplier bill in Finance. A completed online form can start a process for you. You move between the platforms without signing in again, and every step is recorded.</p>
                @if ($platforms->isNotEmpty())
                    <div class="hs-how__ex">
                        <p class="hs-how__label">Where the steps go</p>
                        <ul class="hs-how__plats" role="list">
                            @foreach ($platforms as $key => [$name, $what])
                                <li><img src="{{ $logo($key) }}" alt="" width="60" height="40" loading="lazy" decoding="async"><span><strong>{{ $name }}</strong>{{ $what }}</span></li>
                            @endforeach
                        </ul>
                        {{-- R-75: nothing implies every platform comes with every account. --}}
                        <p class="hs-how__note">Which platforms your business can open depends on how access is arranged. To ask what yours can open, <a href="{{ route('contact') }}">use the contact form</a>.</p>
                    </div>
                @endif
                <a class="hp-textlink" href="{{ route('business-tools') }}">Explore the Dot ecosystem</a>
            </div>
        </div>

        <div class="hs-how__row hs-how__row--found" data-reveal>
            <div class="hs-how__head"><span class="hs-how__n" aria-hidden="true">04</span><h3>Your business gets a profile in the InfoDot Business Network.</h3></div>
            <div class="hs-how__body">
                <p>Customers can find you and book you online.</p>
                @if ($profile)
                    <div class="hs-how__ex">
                        <p class="hs-how__label">A profile on the Business Network</p>
                        <a class="hs-how__biz" href="{{ route('business.show', $profile) }}">
                            <span class="hs-how__mono" aria-hidden="true">{{ $profile->code ?: mb_substr(trim($profile->name), 0, 1) }}</span>
                            <span><strong>{{ $profile->name }}</strong>@if ($profile->profile?->location)<span>{{ $profile->profile->location }}</span>@endif</span>
                        </a>
                    </div>
                @endif
                <a class="hp-textlink" href="{{ route('businesses.index') }}">Visit the Business Network</a>
            </div>
        </div>
    </div>
</section>
