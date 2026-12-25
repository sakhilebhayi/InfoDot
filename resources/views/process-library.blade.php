{{-- The public list of process templates (owner, 2026-12-11), by stage, and the creative ones by industry (owner, 2026-12-25). Each title opens the template's own public page (owner, 2026-12-15). --}}
<x-public-layout title="Business process templates" reveal band="PROCESSES" crumb="Business process templates" description="The ready-made business processes on InfoDot, from registering a business to hiring and getting paid. Read any one step by step, then make it your own.">
    <article class="ix-prose ix-prose--ledger pg-prose pl-page">
        <span class="pg-plate" data-pg-plate>Process templates</span>
        <h1 class="ix-h1 pg-title" data-pg-in>Business process templates</h1>
        @if ($total > 0)
            <p class="ix-lede" data-pg-in>{{ $total }} ready-made processes, grouped by where your business is. Adopt one and it becomes your own process, with clear steps and someone responsible for each.</p>
            @if ($industries->isNotEmpty())
                <p data-pg-in>Building a business in film, music, events, design or games? <a href="#creative">Go to the entertainment and creative industries</a>.</p>
            @endif
        @else
            <p class="ix-lede" data-pg-in>Ready-made processes, grouped by where your business is. The first ones are being checked before they are published.</p>
        @endif

        @foreach ($stages as $stage)
            <section class="pl-stage" aria-labelledby="stage-{{ $stage['key'] }}">
                <h2 id="stage-{{ $stage['key'] }}">{{ $stage['name'] }} <span class="pl-stage__count">{{ $stage['templates']->count() }}</span></h2>
                <p class="pl-stage__about">{{ $stage['about'] }}</p>
                <ol class="pl-list" role="list">
                    @foreach ($stage['templates'] as $template)
                        <li><a class="pl-list__title" href="{{ route('process-library.show', $template) }}">{{ $template->title }}</a><span class="pl-list__area">{{ $template->functionName() }}</span></li>
                    @endforeach
                </ol>
            </section>
        @endforeach

        @if ($industries->isNotEmpty())
            <section class="pl-stage" id="creative" aria-labelledby="creative-title">
                <h2 id="creative-title">Entertainment and creative industries <span class="pl-stage__count">{{ $industries->flatten(1)->count() }}</span></h2>
                <p class="pl-stage__about">How to build one kind of creative business, from the idea to paying clients.</p>
                @foreach ($industries as $industry => $templates)
                    <h3 class="pl-industry">{{ $industry }}</h3>
                    <ol class="pl-list" role="list">
                        @foreach ($templates as $template)
                            <li><a class="pl-list__title" href="{{ route('process-library.show', $template) }}">{{ $template->title }}</a></li>
                        @endforeach
                    </ol>
                @endforeach
            </section>
        @endif

        <section class="pl-open" aria-labelledby="open-title">
            <h2 id="open-title">Make one your own</h2>
            @auth
                @if ($team)
                    <p>Using a template makes it a process of your business, with someone responsible for each step.</p>
                    <p><a class="ix-btn ix-btn--primary" href="{{ route('business.processes.templates', $team) }}">Open the templates for {{ $team->name }}</a></p>
                @else
                    <p>Templates become processes inside a business. Add your business to make one your own.</p>
                    <p><a class="ix-btn ix-btn--primary" href="{{ route('teams.create') }}">Add your business</a></p>
                @endif
            @else
                <p>Anyone can read a template. To make one a process of your business, with someone responsible for each step, create an account and add your business.</p>
                <p><a class="ix-btn ix-btn--primary" href="{{ route('register', ['from' => 'processes']) }}">Create an account</a> <a class="ix-btn" href="{{ route('login') }}">Sign in</a></p>
            @endauth
        </section>
    </article>
</x-public-layout>
