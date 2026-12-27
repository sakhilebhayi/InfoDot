{{-- The hook, what InfoDot is, the reason to join, then the proof: the visitor picks where they are and reads the real first steps for it.
     The choice is a set of radio buttons, so it works without a script; every sheet shares one cell, so nothing moves when it changes.
     A signed-in person gets the same greeting as on the office page. --}}
@if ($first)
    @include('partials.home-hero')
@else
    @php
        $situations = \App\Support\NextSteps::get();
        $name = fn (string $key): string => (string) config('ecosystem.platforms.'.$key.'.name', $key);
    @endphp
    <section class="nx" id="next" data-hq data-nx data-hp-track="{{ url('/home/track') }}" aria-labelledby="hero-title">
        <div class="nx__in">
            <div class="nx__head">
                {{-- One heading: each situation has its own title in the same place, and only the chosen one is shown or read out. --}}
                <h1 id="hero-title" class="nx__title">
                    @forelse ($situations as $s)
                        <span data-nx-for="{{ $s['key'] }}">{{ $s['headline'] }}</span>
                    @empty
                        Every business has a next step. Find yours.
                    @endforelse
                </h1>
                <div class="nx__pitch">
                    @if ($situations !== [])
                        <p class="nx__answer">
                            @foreach ($situations as $s)
                                <span data-nx-for="{{ $s['key'] }}">{{ $s['answer'] }}</span>
                            @endforeach
                        </p>
                    @endif
                    <p class="nx__lead">InfoDot gives you step-by-step business processes, researched answers and connected tools, so you can start, run and grow without working it all out alone.</p>
                    <div class="nx__actions">
                        @auth
                            <a href="{{ route('dashboard') }}" class="ix-btn nx-btn nx-btn--ink">Go to your Home</a>
                            <a href="{{ route('process-library') }}" class="ix-btn nx-btn nx-btn--line">Browse the processes</a>
                        @else
                            <a href="{{ route('register', ['from' => 'hero']) }}" class="ix-btn nx-btn nx-btn--ink" data-nx-join>Create your account</a>
                            <a href="{{ route('login') }}" class="ix-btn nx-btn nx-btn--line">Sign in</a>
                        @endauth
                    </div>
                    @guest
                        <p class="nx__calm">It can be just you, and your business doesn't need to be registered.</p>
                    @endguest
                </div>
            </div>

            @if ($situations !== [])
                <div class="nx-board">
                    <fieldset class="nx-where">
                        <legend>Which one sounds like you?</legend>
                        @foreach ($situations as $s)
                            <label class="nx-where__one">
                                <input type="radio" name="nx-where" value="{{ $s['key'] }}" data-stage="{{ $s['stage'] }}" aria-controls="nx-{{ $s['key'] }}" @checked($loop->first)>
                                <span>{{ $s['says'] }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                    <div class="nx-sheets">
                        @foreach ($situations as $s)
                            <article class="nx-sheet" id="nx-{{ $s['key'] }}" data-nx-for="{{ $s['key'] }}" data-nx-sheet aria-labelledby="nx-{{ $s['key'] }}-h">
                                <div class="nx-sheet__plan">
                                    <h2 id="nx-{{ $s['key'] }}-h" class="nx-sheet__title">{{ $s['title'] }}</h2>
                                    <ol class="nx-steps" role="list">
                                        @foreach ($s['steps'] as $i => $step)
                                            <li @class(['nx-step', 'is-next' => $i === 0, 'is-later' => $i > 0 && $step['number'] > $s['steps'][$i - 1]['number'] + 1])>
                                                <span class="nx-step__n"><span class="ix-sr">Step </span>{{ $step['number'] }}</span>
                                                <span class="nx-step__t">
                                                    @if ($i === 0)<span class="nx-step__flag">Your next step</span>@endif
                                                    <strong>{{ $step['title'] }}</strong>
                                                </span>
                                                @if ($step['opens'] !== null)
                                                    <span class="nx-step__who">Opens {{ $name($step['opens']) }}</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ol>
                                    <a class="nx-link" href="{{ route('process-library.show', $s['slug']) }}">Read all {{ $s['total'] }} steps</a>
                                </div>
                                <div class="nx-sheet__side">
                                    @if ($s['tools'] !== [])
                                        <h3>Do the work in</h3>
                                        <ul class="nx-tools" role="list">
                                            @foreach ($s['tools'] as $tool)
                                                <li><span class="nx-tools__mark"><img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/landing/platforms/'.$tool.'.png') }}" alt="" width="76" height="51" decoding="async" @if (! $loop->parent->first) loading="lazy" @endif></span><span>{{ $name($tool) }}</span></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($s['question'] !== null)
                                        <h3>Asked and answered</h3>
                                        <a class="nx-ask" href="{{ route('questions.view', $s['question']['id']) }}">{{ $s['question']['title'] }}</a>
                                    @endif
                                    <p class="nx-sheet__join">With an account, this becomes your own process, with someone responsible for each step.</p>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </section>
@endif
