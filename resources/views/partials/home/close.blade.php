<section class="ix-pubcta hp-cta hs-close" id="join" aria-labelledby="cta-title" data-hp-reach="close">
    <div class="ix-pubcta__inner hs-close__inner">
        <h2 id="cta-title" data-cta-title>There's a place for your business here.</h2>
        <p class="hs-close__line" data-reveal>Bring your questions, set up your first process, and run your business with clearer steps.</p>
        <div class="ix-pubhero__actions" data-reveal>
            @auth
                <a href="{{ route('seek') }}" class="ix-btn ix-btn--primary">Ask a question</a>
                <a href="#how" class="ix-btn">See how it works</a>
            @else
                <a href="{{ route('register', ['from' => 'close']) }}" class="ix-btn ix-btn--primary" data-hp-event="close_cta">Join InfoDot</a>
                <a href="#how" class="ix-btn" data-hp-event="close_explore">See how it works</a>
            @endauth
        </div>
        @guest
            <p class="hp-cta__support" data-reveal>Everything is free for now, and paid plans are on the way. <a href="{{ route('register', ['from' => 'close']) }}">Set your business up while it costs nothing</a>. Already have an account? <a href="{{ route('login') }}">Sign in</a>.</p>
        @endguest
            <dl class="hs-doubts">
                @guest
                    <div data-reveal><dt>Will it cost me anything?</dt><dd>Not right now. Paid plans are on the way, so this is the time to get your business set up.</dd></div>
                @endguest
                <div data-reveal><dt>Do I need a registered company?</dt><dd>No. A company here can be just you.</dd></div>
                <div data-reveal><dt>Who sees what I ask?</dt><dd>Only your company, unless you choose to make it public.</dd></div>
                <div data-reveal><dt>What if I only want answers?</dt><dd>Then only use the answers. The tools are there when you need them.</dd></div>
            </dl>
    </div>
</section>
