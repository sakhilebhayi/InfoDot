{{-- "Find your customers" (owner brief 2026-12-27, customer acquisition C1 and C2). Each way is a published process of the library
     (App\Support\Processes\CustomerMethods). Inside a business a way opens there, ready to use; for a visitor it opens the public page.
     With answers, the ways are in the order that suits them (App\Services\Journey\CustomerFit): a view of the same page, so it is not indexed. --}}
@php
    $open = fn (\App\Models\ProcessTemplate $way): string => $team ? route('business.processes.template', [$team, $way]) : route('process-library.show', $way);
@endphp
<x-public-layout title="Find your customers" band="PROCESSES" crumb="Find your customers" :trail="[['Business process templates', route('process-library')]]" description="Practical ways for a South African business to find customers and win their business, each with the steps, the words to use and what the law asks first.">
    @if ($asked || $order !== null)
        @push('meta')<meta name="robots" content="noindex">@endpush
    @endif
    <article class="ix-prose pl-page sk-page fc-page">
        <h1 class="ix-h1 pg-title">Find your customers</h1>
        <p class="ix-lede">Choose one way, do it properly for a few weeks and write down what it brings. Then keep it, change it or try another.</p>

        @if (session('status'))
            <p class="ix-alert" role="status">{{ session('status') }}</p>
        @endif

        @if ($running->isNotEmpty())
            <section class="fc-now" aria-labelledby="now-h">
                <h2 id="now-h">You are trying</h2>
                <ul role="list">
                    @foreach ($running as $run)
                        <li><a href="{{ route('business.processes.run', [$team, $run]) }}#customer-try">{{ $run->process->name }}</a>@if ($run->customerTry?->until) <span>until {{ $run->customerTry->until->format('j F') }}</span>@endif</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($results)
            <p class="fc-note"><a href="{{ route('business.customer-results', $team) }}">See what each way brought you</a></p>
        @endif

        @if ($total > 0)
            <form class="fc-ask" method="GET" action="{{ route('find-customers') }}" aria-label="What suits your business">
                <div class="ix-field">
                    <label class="ix-label" for="fc-kind">What kind of business?</label>
                    <select class="ix-select" id="fc-kind" name="kind">
                        <option value="">Choose one</option>
                        @foreach ($kinds as $key => $kind)<option value="{{ $key }}" @selected($answers['kind'] === $key)>{{ $kind['name'] }}</option>@endforeach
                    </select>
                </div>
                <div class="ix-field">
                    <label class="ix-label" for="fc-have">Do you have customers yet?</label>
                    <select class="ix-select" id="fc-have" name="have">
                        <option value="">Choose one</option>
                        @foreach (\App\Services\Journey\CustomerFit::HAVE as $key => $label)<option value="{{ $key }}" @selected($answers['have'] === $key)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="ix-field">
                    <label class="ix-label" for="fc-spend">Can you spend money on it now?</label>
                    <select class="ix-select" id="fc-spend" name="spend">
                        <option value="yes" @selected($answers['spend'])>Yes, or not sure</option>
                        <option value="no" @selected(! $answers['spend'])>No</option>
                    </select>
                </div>
                <button type="submit" class="ix-btn ix-btn--primary">Show what suits me</button>
            </form>
            @if ($team && ! $asked && $answers['kind'] === null && Route::has('business.journey.kind') && app(\App\Services\Journey\JourneyFitFeature::class)->available())
                <p class="fc-note">InfoDot does not know what kind of business {{ $team->name }} is. <a href="{{ route('business.journey.kind', $team) }}">Say it once</a> and this page fills in by itself.</p>
            @elseif ($asked && $order === null)
                <p class="fc-note" role="status">Choose the kind of business, or say whether you have customers, to see what suits you.</p>
            @elseif ($order !== null)
                <p class="fc-note">@if ($team && ! $asked)Filled in from what {{ $team->name }} told InfoDot. @endif<a href="{{ route('find-customers', ['all' => 1]) }}">See all the ways by group</a></p>
            @endif
        @endif

        @include('partials.join-here', ['from' => 'customers', 'say' => 'With an account you can put a way to work in your business and write down what it brings.'])

        @if ($order !== null)
            @include('_find-customers-order')
        @endif

        @if ($groups->isNotEmpty())
            @if ($starts->isNotEmpty())
            <section class="pl-stage" aria-labelledby="starts-h">
                <h2 id="starts-h">Where are you now?</h2>
                <ul class="fc-starts" role="list">
                    @foreach ($starts as $start)
                        <li>
                            <div>
                                <h3>{{ $start['name'] }}</h3>
                                <p>{{ $start['about'] }}</p>
                            </div>
                            <ul role="list">
                                @foreach ($start['methods'] as $way)
                                    <li><a class="pl-list__title" href="{{ $open($way) }}">{{ $way->title }}</a></li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
            </section>
            @endif

            <section class="pl-stage" aria-labelledby="ways-h">
                <h2 id="ways-h">All the ways <span class="pl-stage__count">{{ $total }}</span></h2>
                <p>None of them suits every business, and none promises customers. Each one says who it suits, what to do step by step and what to change when it is not working.</p>
                @foreach ($groups as $key => $group)
                    <div class="sk-industry fc-group">
                        <div>
                            <h3 class="pl-industry" id="ways-{{ $key }}">{{ $group['name'] }}</h3>
                            <p>{{ $group['about'] }}</p>
                        </div>
                        <ul class="pl-list" role="list" aria-labelledby="ways-{{ $key }}">
                            @foreach ($group['methods'] as $method)
                                <li>
                                    <div>
                                        <a class="pl-list__title" href="{{ $open($method['template']) }}">{{ $method['template']->title }}</a>
                                        <p>{{ $method['line'] }}</p>
                                    </div>
                                    <p class="fc-takes">{{ $method['cost'] }}@if ($method['first'])<strong>{{ $method['first'] }}</strong>@endif</p>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </section>
        @elseif ($order === null)
            <p class="sk-empty">The first ways are being checked before they are published. Until then, the <a href="{{ route('topics.show', 'marketing-and-sales') }}">answers on marketing and sales</a> can help.</p>
        @endif

        <section class="pl-open" aria-labelledby="law-h">
            <h2 id="law-h">Before you write to or phone someone new</h2>
            <p>In South Africa you need a person’s permission before you market to them by email, SMS, WhatsApp or direct message, also when they are a business. You may ask once. The Information Regulator says a phone call counts too, although no court has settled that. Visits, events, introductions and being found do not need that permission, but anyone may tell you to stop.</p>
            <p>This is general information, not legal advice.</p>
        </section>
    </article>
</x-public-layout>
