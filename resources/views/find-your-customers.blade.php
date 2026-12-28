{{-- "Find your customers" (owner brief 2026-12-27, customer acquisition C1). Each way is a published process of the library
     (App\Support\Processes\CustomerMethods). Inside a business a way opens there, ready to use; for a visitor it opens the public page. --}}
@php
    $open = fn (\App\Models\ProcessTemplate $way): string => $team ? route('business.processes.template', [$team, $way]) : route('process-library.show', $way);
@endphp
<x-public-layout title="Find your customers" band="PROCESSES" crumb="Find your customers" :trail="[['Business process templates', route('process-library')]]" description="Practical ways for a South African business to find customers and win their business, each with the steps, the words to use and what the law asks first.">
    <article class="ix-prose pl-page sk-page fc-page">
        <h1 class="ix-h1 pg-title">Find your customers</h1>
        <p class="ix-lede">Choose one way, do it properly for a few weeks and write down what it brings. Then keep it, change it or try another.</p>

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
        @else
            <p class="sk-empty">The first ways are being checked before they are published. Until then, the <a href="{{ route('topics.show', 'marketing-and-sales') }}">answers on marketing and sales</a> can help.</p>
        @endif

        <section class="pl-open" aria-labelledby="law-h">
            <h2 id="law-h">Before you write to or phone someone new</h2>
            <p>In South Africa you need a person’s permission before you market to them by email, SMS, WhatsApp or direct message, also when they are a business. You may ask once. The Information Regulator says a phone call counts too, although no court has settled that. Visits, events, introductions and being found do not need that permission, but anyone may tell you to stop.</p>
            <p>This is general information, not legal advice.</p>
        </section>
    </article>
</x-public-layout>
