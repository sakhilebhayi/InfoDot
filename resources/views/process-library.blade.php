{{-- The public list of process templates (owner, 2026-12-11): titles only, by stage. A template's steps and sources open inside a business. --}}
<x-public-layout title="Business process templates" reveal band="PROCESSES" crumb="Business process templates" description="The ready-made business processes on InfoDot, from registering a business to hiring and getting paid. Create an account to open one and make it your own.">
    <article class="ix-prose ix-prose--ledger pg-prose pl-page">
        <span class="pg-plate" data-pg-plate>Process templates</span>
        <h1 class="ix-h1 pg-title" data-pg-in>Business process templates</h1>
        @if ($total > 0)
            <p class="ix-lede" data-pg-in>{{ $total }} ready-made processes, grouped by where your business is. Adopt one and it becomes your own process, with clear steps and someone responsible for each.</p>
        @else
            <p class="ix-lede" data-pg-in>Ready-made processes, grouped by where your business is. The first ones are being checked before they are published.</p>
        @endif

        @foreach ($stages as $stage)
            <section class="pl-stage" aria-labelledby="stage-{{ $stage['key'] }}">
                <h2 id="stage-{{ $stage['key'] }}">{{ $stage['name'] }} <span class="pl-stage__count">{{ $stage['templates']->count() }}</span></h2>
                <p class="pl-stage__about">{{ $stage['about'] }}</p>
                <ol class="pl-list" role="list">
                    @foreach ($stage['templates'] as $template)
                        <li><span class="pl-list__title">{{ $template->title }}</span><span class="pl-list__area">{{ $template->functionName() }}</span></li>
                    @endforeach
                </ol>
            </section>
        @endforeach

        <section class="pl-open" aria-labelledby="open-title">
            <h2 id="open-title">Open a template</h2>
            @auth
                @if ($team)
                    <p>Each template's steps, who does them and the sources behind them open inside your business.</p>
                    <p><a class="ix-btn ix-btn--primary" href="{{ route('business.processes.templates', $team) }}">Open the templates for {{ $team->name }}</a></p>
                @else
                    <p>Templates open inside a business. Add your business to see each one's steps and make it your own.</p>
                    <p><a class="ix-btn ix-btn--primary" href="{{ route('teams.create') }}">Add your business</a></p>
                @endif
            @else
                <p>To see a template's steps, who does them and the sources behind them, create an account and add your business.</p>
                <p><a class="ix-btn ix-btn--primary" href="{{ route('register', ['from' => 'processes']) }}">Create an account</a> <a class="ix-btn" href="{{ route('login') }}">Sign in</a></p>
            @endauth
        </section>
    </article>
</x-public-layout>
