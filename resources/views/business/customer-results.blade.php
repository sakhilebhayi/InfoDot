{{-- Customer acquisition C7 (owner brief 2026-12-27, layout B chosen by the owner 2026-12-28): one question at a time over what each way of
     finding customers brought in. App\Services\Journey\CustomerResults. The questions are links, so the page works without a script. --}}
@php
    $n = fn (int|float $value): string => number_format($value, 0, '.', ' ');
@endphp
<x-app-layout :title="'What each way brought you: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">What each way of finding customers brought you</h1>
            <p class="ix-lede">The figures {{ $team->name }} wrote down, added up from every time you tried each way.</p>
        </div>
        <div class="ix-actions"><a class="ix-btn" href="{{ route('find-customers') }}">Find your customers</a></div>
    </div>

    @if ($ways->isEmpty())
        <div class="ix-empty ix-vgap">
            <h2>Nothing written down yet</h2>
            <p>Start one of the ways, then write down on its page how many people you reached and what came of it. It appears here as soon as you have.</p>
            <p class="ix-actions"><a class="ix-btn ix-btn--primary" href="{{ route('find-customers') }}">Choose a way</a></p>
        </div>
    @else
        <ul class="cr-totals" role="list" aria-label="All together">
            @if ($totals['customers'] !== null)<li><b>{{ $n($totals['customers']) }}</b> new {{ Str::plural('customer', $totals['customers']) }}</li>@endif
            @if ($totals['hours'] !== null)<li><b>{{ \App\Services\Journey\CustomerResults::hours((float) $totals['hours']) }}</b></li>@endif
            @if ($totals['spent'] !== null)<li><b>{{ \App\Services\Enquiries\SalesPipeline::rand($totals['spent']) }}</b> spent</li>@endif
            @if ($totals['revenue'] !== null)<li><b>{{ \App\Services\Enquiries\SalesPipeline::rand($totals['revenue']) }}</b> paid by those customers. Only the owner and administrators see this.</li>@endif
        </ul>

        <section class="ix-vgap" id="answer" aria-labelledby="ask-h">
            <h2 class="ix-procsec" id="ask-h">What do you want to know?</h2>
            <nav class="cr-ask" aria-label="Questions">
                @foreach (\App\Services\Journey\CustomerResults::QUESTIONS as $key => $label)
                    <a class="ix-btn{{ $key === $question ? ' ix-btn--primary' : '' }}" href="{{ route('business.customer-results', [$team, 'question' => $key]) }}#answer" @if ($key === $question) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <p class="cr-answer">{{ $answer }}</p>

            <ul class="cr-ways" role="list" aria-label="{{ \App\Services\Journey\CustomerResults::QUESTIONS[$question] }}">
                @foreach ($question === 'stopped' ? $ways : $rows as $way)
                    <li>
                        <div>
                            <a class="cr-ways__name" href="{{ route('business.processes.run', [$team, $way['run']]) }}#customer-try">{{ $way['name'] }}</a>
                            <p>{{ $way['when'] }}@if ($way['few']). Too few people to judge it.@endif</p>
                        </div>
                        @if ($question === 'stopped')
                            <dl class="cr-path">
                                @foreach (\App\Services\Journey\CustomerResults::PATH as $key => $label)
                                    <div @class(['is-stop' => $way['stop'] === $key])>
                                        <dt>{{ $label }}@if ($way['stop'] === $key)<span class="ix-sr">, people stopped here</span>@endif</dt>
                                        <dd @class(['is-none' => $way['sums'][$key] === null])>{{ $way['sums'][$key] === null ? 'Not counted' : $n($way['sums'][$key]) }}@if ($note = \App\Services\Journey\CustomerResults::note($way, $key))<small>{{ $note }}</small>@endif</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @else
                            <p class="cr-bar">
                                @if ($way['value'] > 0)<i class="cr-bar__fill" aria-hidden="true" style="width: calc((100% - 170px) * {{ $way['share'] / 100 }})"></i>@endif
                                <span @class(['cr-bar__n', 'is-none' => ! ($way['value'] > 0)])>{{ $way['text'] }}@if ($way['note'])<small>{{ $way['note'] }}</small>@endif</span>
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="ix-hint cr-note">Small numbers change quickly: one more customer can turn the order around. A figure nobody wrote down is shown as not counted.</p>
        </section>
    @endif
</x-app-layout>
